<?php

namespace App\Services\Ingesta;

use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Puerto de enriquecerCostosMeta (pipeline.js, proyecto Node, referencia).
 * Trae costo/impresiones/clicks de TODOS los ads con actividad en el rango
 * (activos o no -- filosofía A, 2026-07-31), más status y la imagen del
 * creativo en un segundo paso best-effort. Incluye los 3 fixes reales
 * encontrados con datos reales durante la migración:
 *   1. filtering=[{field:"ad.id",operator:"IN",...}] en vez de paginar toda
 *      la cuenta -- ~3 llamadas para 111 ads en vez de 34 para 1695.
 *   2. Resolución de imagen vía asset_customization_rules por prioridad
 *      (Story/Feed reales), nunca images[0] a ciegas -- un creative
 *      Advantage+ puede traer varias imágenes candidatas que NO son
 *      recortes del mismo arte.
 *   3. limit=50 explícito en /adimages -- pagina con default de 25 sin
 *      avisar (sin este limit, hashes más allá del puesto 25 del chunk
 *      quedaban sin resolver por error, no por decisión).
 */
class EnriquecedorCostosMeta
{
    private const TAMANIO_TANDA = 25;

    private const TANDAS_EN_PARALELO = 4;

    private const TODOS_LOS_ESTADOS = ['ACTIVE', 'PAUSED', 'DELETED', 'ARCHIVED', 'PENDING_REVIEW', 'DISAPPROVED', 'PREAPPROVED', 'PENDING_BILLING_INFO', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED', 'IN_PROCESS', 'WITH_ISSUES'];

    public function __construct(
        private readonly MetaApiClient $meta,
        private readonly ImagenCacheService $imagenes,
    ) {}

    /**
     * imageUrl es la URL REMOTA del CDN de Meta (firmada, expira en horas)
     * -- desde 2026-10-06 la importación ya no descarga imágenes acá: las
     * guarda en el bucket el Job CachearImagenesCreativos en background,
     * solo las que todavía no están (ver ImportadorDatos::procesarPlataforma).
     *
     * @param  ?Closure  $avance  fn (float $fraccion 0..1, string $etapa)
     * @return list<array{adId: string, adName: string, campaignName: string, cost: float, impressions: int, clicks: int, status: string, imageUrl: string}>
     */
    public function enriquecer(string $adAccountId, string $desde, string $hasta, ?Closure $avance = null): array
    {
        $avance?->__invoke(0.0, 'Trayendo costos de Meta');
        $filas = $this->traerCostos($adAccountId, $desde, $hasta);
        [$statusPorAdId, $imagenRemotaPorAdId, $copyPorAdId] = $this->traerStatusEImagen($adAccountId, $filas, $avance);

        foreach ($filas as &$fila) {
            $fila['status'] = $statusPorAdId[$fila['adId']] ?? '';
            $fila['imageUrl'] = $imagenRemotaPorAdId[$fila['adId']] ?? '';
            $fila['copy'] = $copyPorAdId[$fila['adId']] ?? null;
        }
        unset($fila);

        return $filas;
    }

    /** Moneda de la cuenta publicitaria (ej. "USD"), o null si Meta no la da. */
    public function moneda(string $adAccountId): ?string
    {
        try {
            return strtoupper((string) ($this->meta->get("act_{$adAccountId}", ['fields' => 'currency'])['currency'] ?? '')) ?: null;
        } catch (Throwable $e) {
            Log::warning("No se pudo leer la moneda de la cuenta de Meta {$adAccountId}: {$e->getMessage()}");

            return null;
        }
    }

    /**
     * @return list<array{adId: string, adName: string, campaignName: string, cost: float, impressions: int, clicks: int, dias: array<string, array{cost: float, impressions: int, clicks: int}>}>
     */
    private function traerCostos(string $adAccountId, string $desde, string $hasta): array
    {
        $filas = [];
        $after = null;

        for (; ;) {
            $params = [
                'level' => 'ad',
                // ad_name/campaign_name -- hay ads con gasto real en el
                // rango que NUNCA tienen fila en el CSV de AppsFlyer (gasto
                // sin ninguna conversión atribuida todavía) -- sin el
                // nombre acá, esos ads no tienen nada de qué sacar
                // nombre común/funnel/tipo de cuenta del lado del import.
                // adset_name/objective: los usan las reglas de clasificación
                // de cada cuenta (ReglasNomenclatura) -- conjunto y funnel de
                // respaldo cuando el nombre no lo dice.
                'fields' => 'ad_id,ad_name,campaign_name,adset_name,objective,spend,impressions,inline_link_clicks',
                'time_range' => json_encode(['since' => $desde, 'until' => $hasta]),
                // Un renglón por ad y por DÍA (2026-11-11): se suman abajo para
                // el total del rango y el detalle queda en `dias`.
                'time_increment' => '1',
                'limit' => '500',
            ];
            if ($after) {
                $params['after'] = $after;
            }

            $data = $this->meta->get("act_{$adAccountId}/insights", $params);
            foreach ($data['data'] ?? [] as $row) {
                $adId = $row['ad_id'];
                $filas[$adId] ??= [
                    'adId' => $adId,
                    'adName' => $row['ad_name'] ?? '',
                    'campaignName' => $row['campaign_name'] ?? '',
                    'conjuntoName' => ($row['adset_name'] ?? '') ?: null,
                    'objetivo' => ($row['objective'] ?? '') ?: null,
                    'cost' => 0.0,
                    'impressions' => 0,
                    'clicks' => 0,
                    'dias' => [],
                ];
                $dia = [
                    'cost' => (float) ($row['spend'] ?? 0),
                    'impressions' => (int) ($row['impressions'] ?? 0),
                    'clicks' => (int) ($row['inline_link_clicks'] ?? 0),
                ];
                $filas[$adId]['cost'] += $dia['cost'];
                $filas[$adId]['impressions'] += $dia['impressions'];
                $filas[$adId]['clicks'] += $dia['clicks'];
                $fecha = $row['date_start'] ?? null;
                if ($fecha) {
                    $filas[$adId]['dias'][$fecha] = $dia;
                }
            }

            $after = ! empty($data['paging']['next']) ? ($data['paging']['cursors']['after'] ?? null) : null;
            if (! $after) {
                break;
            }
        }

        return array_values(array_map(fn (array $f) => [...$f, 'cost' => round($f['cost'], 2)], $filas));
    }

    /**
     * Segunda pasada, liviana y best-effort. filtering ad.id IN en tandas de
     * 50, cada una en su propio try/catch -- una tanda que pegue rate limit
     * no tira las demás, y el costo (que ya se guardó) nunca se pierde.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{titulo: ?string, texto: ?string}>} [statusPorAdId, imagenRemotaPorAdId, copyPorAdId]
     */
    private function traerStatusEImagen(string $adAccountId, array $filas, ?Closure $avance = null): array
    {
        $adIdsEnRango = array_values(array_unique(array_column($filas, 'adId')));

        return $this->traerStatusEImagenParaIds($adAccountId, $adIdsEnRango, $avance);
    }

    /**
     * URL remota (CDN de Meta, expira en horas) de la imagen de cada ad --
     * SIN guardarla en el bucket ni tocar nada. Para el reporte de
     * creativos (ReporteCreativosService) cuando un creativo no tiene la
     * imagen guardada.
     *
     * @param  list<string>  $adIds
     * @return array<string, string> ad_id => URL remota
     */
    public function imagenesRemotas(string $adAccountId, array $adIds): array
    {
        return $this->traerStatusEImagenParaIds($adAccountId, array_values(array_unique($adIds)))[1];
    }

    /**
     * Wrapper público sobre traerStatusEImagen para el comando de reparación
     * (2026-08-12) -- acepta una lista de ad_id directa (no derivada de
     * filas de costo), para poder re-consultar solo los creativos que ya
     * están en la base con imagen_url/copy faltante, sin tener que volver a
     * traer costos. A diferencia de traerStatusEImagenParaIds (uso interno,
     * devuelve la URL REMOTA sin cachear -- enriquecer() hace el cacheo
     * aparte), este método SÍ cachea localmente antes de devolver, para que
     * el comando de reparación reciba directo la ruta local final.
     *
     * @param  list<string>  $adIds
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{titulo: ?string, texto: ?string}>} [statusPorAdId, imagenLocalPorAdId, copyPorAdId]
     */
    public function reintentarImagenYCopy(string $adAccountId, array $adIds, string $prefijoArchivo = 'meta-costo'): array
    {
        [$statusPorAdId, $imagenRemotaPorAdId, $copyPorAdId] = $this->traerStatusEImagenParaIds($adAccountId, array_values(array_unique($adIds)));

        $imagenLocalPorAdId = $this->imagenes->cachearVarias(
            $imagenRemotaPorAdId,
            fn (string $adId) => "{$prefijoArchivo}-{$adId}"
        );

        return [$statusPorAdId, $imagenLocalPorAdId, $copyPorAdId];
    }

    /**
     * @param  list<string>  $adIds
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array<string, array{titulo: ?string, texto: ?string}>}
     */
    private function traerStatusEImagenParaIds(string $adAccountId, array $adIds, ?Closure $avance = null): array
    {
        $statusPorAdId = [];
        $imagenRemotaPorAdId = [];
        $copyPorAdId = [];
        $hashPorAdId = [];
        $thumbnailPorAdId = [];
        $productSetPorAdId = [];
        $hashesUnicos = [];

        // Tandas de 25 (antes 50: Meta rechazaba seguido las de 50 con
        // "reduce the amount of data") pedidas de a TANDAS_EN_PARALELO a la
        // vez (2026-10-06, antes una por una). Una tanda que falla en
        // paralelo se reintenta secuencial con el split de procesarTandaAds.
        $tandas = array_chunk($adIds, self::TAMANIO_TANDA);
        $grupos = array_chunk($tandas, self::TANDAS_EN_PARALELO, preserve_keys: true);
        foreach ($grupos as $g => $grupo) {
            $revisados = min($g * self::TANDAS_EN_PARALELO * self::TAMANIO_TANDA, count($adIds));
            $avance?->__invoke(0.3 + 0.7 * ($g / count($grupos)), 'Trayendo estado e imágenes de Meta: '.number_format($revisados).' de '.number_format(count($adIds)));

            $respuestas = $this->meta->getVarios(array_map(
                fn (array $tanda) => ["act_{$adAccountId}/ads", self::paramsTandaAds($tanda)],
                $grupo,
            ));
            foreach ($grupo as $k => $tanda) {
                $r = $respuestas[$k] instanceof Throwable
                    ? $this->procesarTandaAds($adAccountId, $tanda)
                    : self::parsearTandaAds($respuestas[$k]);
                $statusPorAdId += $r['status'];
                $imagenRemotaPorAdId += $r['imagenRemota'];
                $copyPorAdId += $r['copy'];
                $hashPorAdId += $r['hashPorAdId'];
                $thumbnailPorAdId += $r['thumbnailPorAdId'];
                $productSetPorAdId += $r['productSetPorAdId'];
                foreach ($r['hashPorAdId'] as $hash) {
                    $hashesUnicos[$hash] = true;
                }
            }
        }

        $urlPorHash = $this->resolverHashesAImagenes($adAccountId, array_keys($hashesUnicos));

        foreach ($hashPorAdId as $adId => $hash) {
            $url = $urlPorHash[$hash] ?? ($thumbnailPorAdId[$adId] ?? null);
            if ($url) {
                $imagenRemotaPorAdId[$adId] = $url;
            }
        }

        $urlPorProductSet = $this->primerProductoDe(array_values(array_unique($productSetPorAdId)));
        foreach ($productSetPorAdId as $adId => $set) {
            $url = $urlPorProductSet[$set] ?? ($thumbnailPorAdId[$adId] ?? null);
            if ($url) {
                $imagenRemotaPorAdId[$adId] = $url;
            }
        }

        return [$statusPorAdId, $imagenRemotaPorAdId, $copyPorAdId];
    }

    /**
     * Petición de status/imagen/copy para una tanda de ads (ver
     * procesarTandaAds / traerStatusEImagenParaIds).
     *
     * body/title del creative viajan GRATIS en esta misma llamada -- ya se
     * pedía status/imagen por acá, no hace falta una segunda pasada solo
     * para el copy (confirmado 2026-08-04: creative{body,title} funciona en
     * el mismo campo singular, no el edge adcreatives{}). Para ads
     * Advantage+ (asset_feed_spec.ad_formats=AUTOMATIC_FORMAT, ~70% de esta
     * cuenta) creative.body/title vienen null -- el texto real vive en
     * asset_feed_spec.bodies[0].text/titles[0].text, mismo objeto que ya se
     * pedía para la imagen (verificado 2026-08-04 contra la API real).
     *
     * effective_status explícito (2026-10-06): /act_X/ads EXCLUYE por
     * default los ads ARCHIVED/DELETED aunque se los pida por ad.id --
     * verificado contra México mayo 2026: 0 de 5 ads sin foto devueltos sin
     * el filtro, 5 de 5 con él. Por eso las campañas ya archivadas (ej.
     * Conversión de meses pasados) quedaban sin imagen ni copy.
     *
     * @param  list<string>  $tanda
     * @return array<string, string>
     */
    private static function paramsTandaAds(array $tanda): array
    {
        return [
            'fields' => 'id,effective_status,creative{body,title,image_url,thumbnail_url,product_set_id,object_story_spec{template_data{child_attachments{image_hash,static_card}}},asset_feed_spec{bodies,titles,images{hash,adlabels},asset_customization_rules{priority,image_label,customization_spec}}}',
            'filtering' => json_encode([
                ['field' => 'ad.id', 'operator' => 'IN', 'value' => array_values($tanda)],
                ['field' => 'effective_status', 'operator' => 'IN', 'value' => self::TODOS_LOS_ESTADOS],
            ]),
            'limit' => (string) self::TAMANIO_TANDA,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  respuesta de /act_X/ads
     * @return array{status: array<string, string>, imagenRemota: array<string, string>, copy: array<string, array{titulo: ?string, texto: ?string}>, hashPorAdId: array<string, string>, thumbnailPorAdId: array<string, string>}
     */
    private static function parsearTandaAds(array $data): array
    {
        $statusPorAdId = [];
        $imagenRemotaPorAdId = [];
        $copyPorAdId = [];
        $hashPorAdId = [];
        $thumbnailPorAdId = [];
        $productSetPorAdId = [];

        foreach ($data['data'] ?? [] as $ad) {
            $statusPorAdId[$ad['id']] = $ad['effective_status'] ?? '';
            $titulo = $ad['creative']['title'] ?? ($ad['creative']['asset_feed_spec']['titles'][0]['text'] ?? null);
            $texto = $ad['creative']['body'] ?? ($ad['creative']['asset_feed_spec']['bodies'][0]['text'] ?? null);
            if ($titulo || $texto) {
                $copyPorAdId[$ad['id']] = ['titulo' => $titulo, 'texto' => $texto];
            }
            $imagenRemota = $ad['creative']['image_url'] ?? null;
            if ($imagenRemota) {
                $imagenRemotaPorAdId[$ad['id']] = $imagenRemota;

                continue;
            }
            // Catálogo (2026-12-08, pedido explícito): no trae image_url y su
            // thumbnail es de 64x64. Primero la tarjeta fija del carrusel
            // (la que sube el equipo), si no, un producto del catálogo; la
            // miniatura queda de último recurso.
            $plantilla = $ad['creative']['object_story_spec']['template_data'] ?? null;
            $productSet = $ad['creative']['product_set_id'] ?? null;
            if ($plantilla !== null || $productSet !== null) {
                $tarjeta = collect($plantilla['child_attachments'] ?? [])->first(fn ($c) => ! empty($c['image_hash']));
                if ($tarjeta) {
                    $hashPorAdId[$ad['id']] = $tarjeta['image_hash'];
                } elseif ($productSet) {
                    $productSetPorAdId[$ad['id']] = (string) $productSet;
                }
                if (! empty($ad['creative']['thumbnail_url'])) {
                    $thumbnailPorAdId[$ad['id']] = $ad['creative']['thumbnail_url'];
                }

                continue;
            }
            $hash = self::elegirHashAssetFeedSpec($ad['creative']['asset_feed_spec'] ?? null);
            if ($hash) {
                $hashPorAdId[$ad['id']] = $hash;
                if (! empty($ad['creative']['thumbnail_url'])) {
                    $thumbnailPorAdId[$ad['id']] = $ad['creative']['thumbnail_url'];
                }
            } elseif (! empty($ad['creative']['thumbnail_url'])) {
                $imagenRemotaPorAdId[$ad['id']] = $ad['creative']['thumbnail_url'];
            }
        }

        return [
            'status' => $statusPorAdId,
            'imagenRemota' => $imagenRemotaPorAdId,
            'copy' => $copyPorAdId,
            'hashPorAdId' => $hashPorAdId,
            'thumbnailPorAdId' => $thumbnailPorAdId,
            'productSetPorAdId' => $productSetPorAdId,
        ];
    }

    /**
     * Trae status/imagen/copy de UNA tanda -- si falla, la PARTE A LA MITAD
     * y reintenta cada mitad por separado (recursivo, piso de 5) en vez de
     * perder la tanda de 50 completa (2026-08-12, fix real: confirmado en
     * logs que Meta a veces rechaza una tanda de 50 con
     * "500: Please reduce the amount of data you're asking for" -- el
     * `fields` anidado, asset_feed_spec completo, es pesado para ciertas
     * combinaciones de 50 ads; partiendo la tanda, la mitad "liviana" se
     * recupera aunque la otra siga fallando).
     *
     * @param  list<string>  $chunk
     * @return array{status: array<string, string>, imagenRemota: array<string, string>, copy: array<string, array{titulo: ?string, texto: ?string}>, hashPorAdId: array<string, string>, thumbnailPorAdId: array<string, string>}
     */
    private function procesarTandaAds(string $adAccountId, array $chunk, int $tamanioMinimo = 5): array
    {
        try {
            $data = $this->meta->get("act_{$adAccountId}/ads", self::paramsTandaAds($chunk));

            return self::parsearTandaAds($data);
        } catch (Throwable $e) {
            if (count($chunk) > $tamanioMinimo) {
                $mitad = (int) ceil(count($chunk) / 2);
                $a = $this->procesarTandaAds($adAccountId, array_slice($chunk, 0, $mitad), $tamanioMinimo);
                $b = $this->procesarTandaAds($adAccountId, array_slice($chunk, $mitad), $tamanioMinimo);

                return [
                    'status' => $a['status'] + $b['status'],
                    'imagenRemota' => $a['imagenRemota'] + $b['imagenRemota'],
                    'copy' => $a['copy'] + $b['copy'],
                    'hashPorAdId' => $a['hashPorAdId'] + $b['hashPorAdId'],
                    'thumbnailPorAdId' => $a['thumbnailPorAdId'] + $b['thumbnailPorAdId'],
                    'productSetPorAdId' => $a['productSetPorAdId'] + $b['productSetPorAdId'],
                ];
            }

            Log::warning('No se pudo traer status/imagen para una tanda de '.count($chunk)." ad(s) tras partir al mínimo (rate limit u otro error de la API): {$e->getMessage()}");

            return ['status' => [], 'imagenRemota' => [], 'copy' => [], 'hashPorAdId' => [], 'thumbnailPorAdId' => [], 'productSetPorAdId' => []];
        }
    }

    /**
     * Detecta ads SIN actividad real (impressions=0 y spend=0) en una
     * ventana larga hacia atrás (4 meses por defecto) -- pedido explícito
     * del negocio (2026-08-04): Meta nunca confirma "eliminado" como sí
     * hace TikTok (/ad/get/ vacío, ver EnriquecedorCostosTiktok), pero un
     * ad pausado hace 4+ meses sin ningún gasto/impresión ya no debe
     * mostrarse clasificado como DTC/BRD solo porque el nombre trae ese
     * segmento -- el negocio ya no puede confiar en esa clasificación si
     * el ad lleva tanto tiempo muerto. Solo se llama para ads que YA
     * vinieron sin costo en el rango recién importado (tieneMeta=false) --
     * no es una segunda pasada sobre todos los ads.
     *
     * Best-effort igual que traerStatusEImagen: una tanda que falle NO se
     * marca como inactiva (mejor mantener la clasificación del nombre que
     * reclasificar mal por un error transitorio de la API).
     *
     * @param  list<string>  $adIds
     * @return list<string> subconjunto de $adIds SIN actividad en la ventana
     */
    /**
     * De estos ads (sin gasto en el rango), cuáles reporta Meta en el rango:
     * Meta devuelve fila para un ad sin gasto cuando tuvo conversiones en
     * esas fechas -- lo mismo que lista Supermetrics (2026-12-03). Pedir
     * `actions` es lo que hace aparecer esas filas.
     *
     * Si una tanda falla (rate limit...), sus ads se dan por reportados:
     * mejor repartir de más que perder venta real en silencio.
     *
     * @param  list<string>  $adIds
     * @return list<string>
     */
    public function reportadosEnRango(string $adAccountId, array $adIds, string $desde, string $hasta): array
    {
        $vistos = [];
        foreach (array_chunk($adIds, 50) as $chunk) {
            try {
                $after = null;
                do {
                    $params = [
                        'level' => 'ad',
                        'fields' => 'ad_id,spend,actions',
                        'time_range' => json_encode(['since' => $desde, 'until' => $hasta]),
                        'filtering' => json_encode([['field' => 'ad.id', 'operator' => 'IN', 'value' => $chunk]]),
                        'limit' => '100',
                    ];
                    if ($after) {
                        $params['after'] = $after;
                    }
                    $data = $this->meta->get("act_{$adAccountId}/insights", $params);
                    foreach ($data['data'] ?? [] as $row) {
                        $vistos[(string) $row['ad_id']] = true;
                    }
                    $after = ! empty($data['paging']['next']) ? ($data['paging']['cursors']['after'] ?? null) : null;
                } while ($after);
            } catch (Throwable $e) {
                Log::warning('No se pudo revisar en Meta una tanda de '.count($chunk)." ad(s) sin gasto. Se dan por reportados: {$e->getMessage()}");
                foreach ($chunk as $id) {
                    $vistos[(string) $id] = true;
                }
            }
        }

        return array_keys($vistos);
    }

    public function detectarSinActividadReciente(string $adAccountId, array $adIds, string $hasta, int $meses = 4): array
    {
        if ($adIds === []) {
            return [];
        }

        $desdeLargo = date('Y-m-d', strtotime("{$hasta} -{$meses} months"));
        $conActividad = [];

        foreach (array_chunk($adIds, 50) as $chunk) {
            try {
                $data = $this->meta->get("act_{$adAccountId}/insights", [
                    'level' => 'ad',
                    'fields' => 'ad_id,impressions,spend',
                    'time_range' => json_encode(['since' => $desdeLargo, 'until' => $hasta]),
                    'filtering' => json_encode([['field' => 'ad.id', 'operator' => 'IN', 'value' => $chunk]]),
                    'limit' => '50',
                ]);
                foreach ($data['data'] ?? [] as $row) {
                    if (((float) ($row['spend'] ?? 0)) > 0 || ((int) ($row['impressions'] ?? 0)) > 0) {
                        $conActividad[$row['ad_id']] = true;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('No se pudo revisar actividad histórica de una tanda de '.count($chunk)." ad(s) (rate limit u otro error de la API). No se reclasifica ninguno de esta tanda: {$e->getMessage()}");
                foreach ($chunk as $id) {
                    $conActividad[$id] = true;
                }
            }
        }

        return array_values(array_diff($adIds, array_keys($conActividad)));
    }

    /**
     * Imagen del primer producto de cada product set (anuncios de catálogo
     * sin tarjeta fija). Un set de catálogo se comparte entre muchos
     * anuncios: una petición por set, en paralelo; si falla, ese set se
     * queda con la miniatura.
     *
     * @param  list<string>  $sets
     * @return array<string, string> product_set_id => url
     */
    private function primerProductoDe(array $sets): array
    {
        $urlPorSet = [];
        foreach (array_chunk($sets, 10) as $grupo) {
            $respuestas = $this->meta->getVarios(array_map(fn (string $set) => ["{$set}/products", ['fields' => 'image_url', 'limit' => '5']], $grupo));
            foreach ($grupo as $k => $set) {
                $r = $respuestas[$k] ?? null;
                if ($r instanceof Throwable || ! is_array($r)) {
                    Log::warning("No se pudo traer un producto del set de catálogo {$set}".($r instanceof Throwable ? ": {$r->getMessage()}" : ''));

                    continue;
                }
                $url = collect($r['data'] ?? [])->pluck('image_url')->filter()->first();
                if ($url) {
                    $urlPorSet[$set] = $url;
                }
            }
        }

        return $urlPorSet;
    }

    /**
     * Resuelve en lote (no por ad) los hashes de asset_feed_spec contra
     * adimages.url -- la imagen original tal como se subió, sin recortar.
     * limit=50 explícito -- /adimages pagina con default de 25 SIN avisar
     * (no rechaza, solo devuelve menos de lo pedido); sin este limit, los
     * hashes más allá del puesto 25 del chunk quedaban sin resolver por
     * error, no por decisión. Cada trozo en su propio try/catch.
     *
     * @param  list<string>  $hashes
     * @return array<string, string> hash => url
     */
    private function resolverHashesAImagenes(string $adAccountId, array $hashes): array
    {
        $urlPorHash = [];
        foreach (array_chunk($hashes, 50) as $chunk) {
            try {
                $data = $this->meta->get("act_{$adAccountId}/adimages", [
                    'hashes' => json_encode($chunk),
                    'fields' => 'hash,url',
                    'limit' => '50',
                ]);
                foreach ($data['data'] ?? [] as $img) {
                    if (! empty($img['hash']) && ! empty($img['url'])) {
                        $urlPorHash[$img['hash']] = $img['url'];
                    }
                }
            } catch (Throwable $e) {
                Log::warning('No se pudo resolver un lote de '.count($chunk)." hash(es) de imagen contra adimages: {$e->getMessage()}");
            }
        }

        return $urlPorHash;
    }

    /**
     * Un creative Advantage+ puede traer VARIAS imágenes candidatas en
     * asset_feed_spec.images -- NO son recortes del mismo arte, a veces son
     * creativos totalmente distintos. asset_customization_rules mapea cada
     * imagen a una ubicación.
     *
     * Se elige por UBICACIÓN y solo después por `priority` (2026-11-13):
     *   1. Feed de Facebook / Instagram (lo que más se ve),
     *   2. Stories / Reels de Facebook / Instagram,
     *   3. cualquier otra ubicación (Messenger, Audience Network, Threads…),
     *   4. la regla sin restricción de ubicación (catch-all).
     * Caso real (Ecuador, ad 120251883716490661): un anuncio duplicado dejó
     * con priority 1 una regla de SOLO Stories de Messenger con el arte viejo
     * (six-pack de septiembre); la prioridad sola la elegía y el PDF salía
     * con la imagen equivocada en vez de la verde del feed. Antes (caso de
     * octubre) el catch-all traía un asset viejo de otra promo: por eso va
     * al final. Sin reglas (no es Advantage+), images[0].
     *
     * @param  ?array<string, mixed>  $assetFeedSpec
     */
    private static function elegirHashAssetFeedSpec(?array $assetFeedSpec): ?string
    {
        $images = $assetFeedSpec['images'] ?? [];
        if ($images === []) {
            return null;
        }

        $reglas = $assetFeedSpec['asset_customization_rules'] ?? [];
        usort($reglas, fn ($a, $b) => [self::rangoUbicacion($a['customization_spec'] ?? []), $a['priority'] ?? PHP_INT_MAX]
            <=> [self::rangoUbicacion($b['customization_spec'] ?? []), $b['priority'] ?? PHP_INT_MAX]);

        foreach ($reglas as $regla) {
            $labelId = $regla['image_label']['id'] ?? null;
            foreach ($images as $img) {
                foreach ($img['adlabels'] ?? [] as $label) {
                    if ($labelId !== null && ($label['id'] ?? null) === $labelId && ! empty($img['hash'])) {
                        return $img['hash'];
                    }
                }
            }
        }

        return $images[0]['hash'] ?? null;
    }

    /**
     * 0 = feed de FB/IG, 1 = stories/reels de FB/IG, 2 = otra ubicación,
     * 3 = sin restricción (ver elegirHashAssetFeedSpec).
     *
     * @param  array<string, mixed>  $spec  customization_spec de la regla
     */
    private static function rangoUbicacion(array $spec): int
    {
        $facebook = $spec['facebook_positions'] ?? [];
        $instagram = $spec['instagram_positions'] ?? [];
        $hayRestriccion = ($spec['publisher_platforms'] ?? []) !== [] || $facebook !== [] || $instagram !== [];

        return match (true) {
            in_array('feed', $facebook, true) || in_array('stream', $instagram, true) => 0,
            array_intersect(['story', 'facebook_reels'], $facebook) !== [] || array_intersect(['story', 'reels'], $instagram) !== [] => 1,
            $hayRestriccion => 2,
            default => 3,
        };
    }
}
