<?php

namespace App\Services\Asistente;

use App\Http\Controllers\EnVivoController;
use App\Models\Creativo;
use App\Models\Importacion;
use App\Models\Resultado;
use App\Models\VentaReal;
use App\Services\CardsCreativos;
use App\Services\Fuentes\ControlGasto;
use App\Services\Fuentes\HistorialCambios;
use App\Services\Ingesta\VentaRealYAgrupacion;
use App\Support\ErrorImportacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Las consultas que la IA del Asistente puede usar (2026-12-04). Cada una
 * corre en el servidor con los permisos de quien pregunta:
 *
 * - Cliente: solo creativos (ranking, búsqueda, resumen del mes) de sus
 *   países y la cuenta actual, sin anuncios "Sin clasificar" (igual que la
 *   pestaña de Creativos).
 * - EPA: lo mismo más cargas, venta real, control de gasto e historial.
 *
 * La IA nunca ve consultas que no le tocan al rol (no se le declaran) y,
 * aunque pidiera una por nombre, ejecutar() la rechaza.
 *
 * Los números de creativos salen de CardsCreativos + agruparPorArteYFunnel,
 * lo mismo que Análisis creativo: el chat y la pestaña siempre coinciden.
 */
final class HerramientasAsistente
{
    private const SOLO_EPA = ['estado_cargas', 'venta_real', 'control_gasto', 'gasto_hoy', 'historial_cambios'];

    private const FUNNEL = ['AWA' => 'Awareness', 'CON' => 'Consideration', 'CONS' => 'Consideration', 'CNV' => 'Conversion', 'LOY' => 'Loyalty'];

    /** Métricas de costo: "mejor" es la más baja. */
    private const METRICAS_COSTO = ['cac', 'cpo', 'cpi', 'cpm'];

    private const METRICAS = ['cac', 'nc', 'ordenes', 'gasto', 'cpo', 'cpi', 'ctr', 'cpm', 'installs', 'impresiones', 'clicks'];

    private const LIMITE_MAXIMO = 25;

    /**
     * "Mejor creativo" de cada etapa (2026-12-04): cada etapa se juzga por lo
     * que busca -- Awareness alcance barato, Consideration installs baratos,
     * Conversion NC baratos, Loyalty órdenes baratas.
     */
    public const CRITERIO_FUNNEL = ['Awareness' => 'cpm', 'Consideration' => 'cpi', 'Conversion' => 'cac', 'Loyalty' => 'cpo'];

    /**
     * Volumen mínimo para que una métrica de costo cuente: la base de la
     * métrica tiene que llegar al mínimo absoluto Y al 2% de la base del
     * grupo (un CAC de $0.80 con 4 NC y $3 de gasto no es "el mejor").
     */
    private const BASE_METRICA = ['cac' => ['nc', 10], 'cpo' => ['ordenes', 20], 'cpi' => ['installs', 10], 'cpm' => ['impresiones', 5000], 'ctr' => ['impresiones', 5000]];

    public function __construct(private readonly ContextoAsistente $contexto) {}

    /**
     * Definiciones para la API (solo las que el rol puede usar).
     *
     * @return list<array<string, mixed>>
     */
    public function definiciones(): array
    {
        $pais = ['type' => 'string', 'description' => 'País (slug, código o nombre, ej. "mexico", "MX"). Si se omite, el país que la persona tiene abierto.'];
        $mes = ['type' => 'string', 'description' => 'Mes en formato YYYY-MM. Si se omite, el último mes con datos.'];

        $todas = [
            [
                'name' => 'meses_disponibles',
                'description' => 'Lista los meses con datos de creativos de un país. Úsala cuando no sepas qué meses existen o la persona pregunte por "el mes pasado".',
                'input_schema' => ['type' => 'object', 'properties' => ['pais' => $pais], 'additionalProperties' => false],
            ],
            [
                'name' => 'resumen_mes',
                'description' => 'Totales de un mes en un país: gasto, NC (new customers), órdenes, CAC y CPO, por plataforma y por etapa del funnel, comparados con el mes anterior o con el mes que se indique.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pais' => $pais,
                        'mes' => $mes,
                        'comparar_con' => ['type' => 'string', 'description' => 'Opcional: mes YYYY-MM contra el que comparar (por omisión, el mes anterior con datos).'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'ranking_creativos',
                'description' => 'Mejores o peores creativos (agrupados por arte y etapa, igual que la pestaña Creativos) de un mes según una métrica. Para métricas de costo (cac, cpo, cpi, cpm) "mejor" es el valor más bajo.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pais' => $pais,
                        'mes' => $mes,
                        'metrica' => ['type' => 'string', 'enum' => self::METRICAS],
                        'orden' => ['type' => 'string', 'enum' => ['mejores', 'peores']],
                        'plataforma' => ['type' => 'string', 'description' => 'Opcional: meta, tiktok, google...'],
                        'funnel' => ['type' => 'string', 'enum' => ['AWA', 'CONS', 'CNV', 'LOY'], 'description' => 'Opcional: etapa del funnel.'],
                        'minimo_nc' => ['type' => 'integer', 'description' => 'Opcional: solo creativos con al menos estos NC. Si se omite, las métricas de costo exigen volumen mínimo (ej. CAC: 10 NC o el 2% de los NC, lo que sea mayor).'],
                        'limite' => ['type' => 'integer', 'description' => 'Cuántos devolver (máx. 25, por omisión 10).'],
                    ],
                    'required' => ['metrica', 'orden'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'comparar_meses',
                'description' => 'Compara el mejor creativo (o el de una posición, ej. el #2) entre dos meses, por etapa del funnel o en general, con sus métricas y el promedio de su grupo. Criterio por etapa: Awareness menor CPM, Consideration menor CPI, Conversion menor CAC, Loyalty menor CPO; solo cuentan creativos con volumen suficiente.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pais' => $pais,
                        'mes_a' => ['type' => 'string', 'description' => 'Primer mes YYYY-MM (por omisión, el penúltimo con datos).'],
                        'mes_b' => ['type' => 'string', 'description' => 'Segundo mes YYYY-MM (por omisión, el último con datos).'],
                        'por_funnel' => ['type' => 'boolean', 'description' => 'true: el mejor de cada etapa (por omisión). false: el mejor en general.'],
                        'metrica' => ['type' => 'string', 'enum' => self::METRICAS, 'description' => 'Opcional: usar esta métrica en vez del criterio de cada etapa (en general, por omisión CAC).'],
                        'posicion' => ['type' => 'integer', 'description' => 'Qué lugar comparar (1 = el mejor).'],
                        'plataforma' => ['type' => 'string', 'description' => 'Opcional: meta, tiktok, google...'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'buscar_creativos',
                'description' => 'Busca creativos por nombre de arte, anuncio o campaña y devuelve sus métricas mes a mes (tendencia). Úsala para preguntas sobre un creativo concreto o para comparar creativos.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'texto' => ['type' => 'string', 'description' => 'Parte del nombre, ej. "CHIELERA".'],
                        'pais' => $pais,
                        'meses' => ['type' => 'integer', 'description' => 'Cuántos meses hacia atrás (máx. 6, por omisión 3).'],
                    ],
                    'required' => ['texto'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'estado_cargas',
                'description' => 'Últimas cargas de datos (CSV o API) de un país: estado, rango, quién/cuándo, errores explicados y conciliación con la venta real.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => ['pais' => $pais, 'limite' => ['type' => 'integer', 'description' => 'Máx. 15, por omisión 5.']],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'venta_real',
                'description' => 'Venta real capturada (NC y órdenes totales por plataforma) de un mes, comparada con lo que suman los creativos en el dashboard.',
                'input_schema' => ['type' => 'object', 'properties' => ['pais' => $pais, 'mes' => $mes], 'additionalProperties' => false],
            ],
            [
                'name' => 'control_gasto',
                'description' => 'Control de gasto por campaña: alertas abiertas, gasto del último día con datos completos y día por día de la última semana (para ver qué campañas se apagaron o encendieron), instalaciones/NC/órdenes de los últimos 7 días y del mes al corte, budget planeado y responsable. El gasto de hoy todavía no está cargado: el dato más reciente es el del corte.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pais' => $pais,
                        'al' => ['type' => 'string', 'description' => 'Fecha de corte YYYY-MM-DD. Por omisión, el último día con datos completos.'],
                        'campania' => ['type' => 'string', 'description' => 'Opcional: parte del nombre de una campaña (nombre corto o completo) para ver solo esa y sus alertas.'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'gasto_hoy',
                'description' => 'Gasto del día que va (o de ayer) por campaña en Meta, TikTok y Google, directo de las plataformas y actualizado cada hora; en USD, con impresiones y clicks. Úsala para "el gasto de hoy" o de una campaña hoy. El día es el de la hora de CDMX.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pais' => $pais,
                        'dia' => ['type' => 'string', 'enum' => ['hoy', 'ayer']],
                        'campania' => ['type' => 'string', 'description' => 'Opcional: parte del nombre de la campaña para filtrar.'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'historial_cambios',
                'description' => 'Quién cambió qué y cuándo en el país (Daily, Control de gasto, cargas de datos, venta real, optimizaciones, Weekly).',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'pais' => $pais,
                        'area' => ['type' => 'string', 'enum' => array_keys(HistorialCambios::AREAS)],
                        'limite' => ['type' => 'integer', 'description' => 'Máx. 40, por omisión 15.'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];

        return array_values(array_filter($todas, fn (array $t) => $this->permitida($t['name'])));
    }

    /**
     * Corre una consulta. Lo que devuelve va a la IA como JSON.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ConsultaNoPermitida
     */
    public function ejecutar(string $nombre, array $input): array
    {
        if (! $this->permitida($nombre)) {
            throw new ConsultaNoPermitida('Esa información no está disponible para tu usuario. Puedo ayudarte con preguntas sobre los creativos.');
        }

        return match ($nombre) {
            'meses_disponibles' => $this->mesesDisponibles($input),
            'resumen_mes' => $this->resumenMes($input),
            'ranking_creativos' => $this->rankingCreativos($input),
            'buscar_creativos' => $this->buscarCreativos($input),
            'comparar_meses' => $this->compararMeses($input),
            'estado_cargas' => $this->estadoCargas($input),
            'venta_real' => $this->ventaReal($input),
            'control_gasto' => $this->controlGasto($input),
            'gasto_hoy' => $this->gastoHoy($input),
            'historial_cambios' => $this->historialCambios($input),
            default => throw new ConsultaNoPermitida("No existe la consulta \"{$nombre}\"."),
        };
    }

    public function permitida(string $nombre): bool
    {
        return $this->contexto->esEpa() || ! in_array($nombre, self::SOLO_EPA, true);
    }

    // ---------------------------------------------------------------- creativos

    private function mesesDisponibles(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);

        return ['pais' => $pais['nombre'], 'meses' => $this->meses($pais['id'])];
    }

    private function resumenMes(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $mes = $this->mes($pais['id'], $input['mes'] ?? null);
        $meses = $this->meses($pais['id']);
        $anterior = isset($input['comparar_con']) && $input['comparar_con'] !== ''
            ? $this->mes($pais['id'], $input['comparar_con'])
            : ($meses[array_search($mes, $meses, true) - 1] ?? null);

        $totales = function (array $cards): array {
            $suma = fn (string $k) => array_sum(array_map(fn ($c) => (float) ($c[$k] ?? 0), $cards));
            $gasto = $suma('cost');
            $nc = $suma('ncReal');
            $ordenes = $suma('ordersReal');

            return [
                'creativos' => count($cards),
                'gasto' => round($gasto, 2),
                'nc' => (int) round($nc),
                'ordenes' => (int) round($ordenes),
                'installs' => (int) $suma('installs'),
                'cac' => $nc > 0 ? round($gasto / $nc, 2) : null,
                'cpo' => $ordenes > 0 ? round($gasto / $ordenes, 2) : null,
            ];
        };
        $resumen = function (string $mes) use ($pais, $totales): array {
            $cards = $this->cardsDelMes($pais['id'], $mes);
            $por = fn (string $campo, callable $etiqueta) => collect($cards)->groupBy(fn ($c) => $etiqueta($c[$campo] ?? null))->map(fn ($g) => $totales($g->all()))->all();

            return [
                'mes' => $mes,
                'total' => $totales($cards),
                'por_plataforma' => $por('plataforma', fn ($v) => $v ?: 'sin plataforma'),
                'por_funnel' => $por('etapaFunnel', fn ($v) => self::FUNNEL[$v] ?? 'Sin clasificar'),
            ];
        };

        return [
            'pais' => $pais['nombre'],
            'moneda' => 'USD',
            'actual' => $resumen($mes),
            'mes_anterior' => $anterior ? $resumen($anterior) : null,
        ];
    }

    private function rankingCreativos(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $mes = $this->mes($pais['id'], $input['mes'] ?? null);
        $metrica = $input['metrica'] ?? 'cac';
        if (! in_array($metrica, self::METRICAS, true)) {
            throw new ConsultaNoPermitida("Métrica \"{$metrica}\" no válida. Usa una de: ".implode(', ', self::METRICAS).'.');
        }
        $limite = $this->limite($input['limite'] ?? null, 10, self::LIMITE_MAXIMO);
        $minimoNc = max(0, (int) ($input['minimo_nc'] ?? 0));

        $filas = collect($this->cardsDelMes($pais['id'], $mes))
            ->when($input['plataforma'] ?? null, fn ($c, $p) => $c->filter(fn ($card) => mb_strtolower((string) $card['plataforma']) === mb_strtolower($p)))
            ->when($input['funnel'] ?? null, fn ($c, $f) => $c->filter(fn ($card) => (self::FUNNEL[$card['etapaFunnel'] ?? ''] ?? null) === (self::FUNNEL[$f] ?? null)))
            ->filter(fn ($card) => (float) ($card['ncReal'] ?? 0) >= $minimoNc)
            ->map(fn ($card) => $this->creativoCompacto($card))
            ->filter(fn ($c) => $c[$metrica] !== null && (! in_array($metrica, self::METRICAS_COSTO, true) || $c[$metrica] > 0));

        // Métricas de costo: volumen mínimo (ver BASE_METRICA), salvo que se
        // pida un mínimo de NC explícito.
        $volumen = null;
        if ($minimoNc === 0 && isset(self::BASE_METRICA[$metrica])) {
            [$base, $absoluto] = self::BASE_METRICA[$metrica];
            $volumen = ['base' => $base, 'valor' => (int) max($absoluto, ceil($filas->sum($base) * 0.02))];
            $filas = $filas->filter(fn ($c) => (float) ($c[$base] ?? 0) >= $volumen['valor']);
        }

        $deMenorAMayor = in_array($metrica, self::METRICAS_COSTO, true) === (($input['orden'] ?? 'mejores') === 'mejores');
        $ordenadas = $deMenorAMayor ? $filas->sortBy($metrica) : $filas->sortByDesc($metrica);

        return [
            'pais' => $pais['nombre'],
            'mes' => $mes,
            'moneda' => 'USD',
            'metrica' => $metrica,
            'orden' => $input['orden'] ?? 'mejores',
            'creativos_considerados' => $filas->count(),
            'volumen_minimo' => $volumen,
            'creativos' => $ordenadas->take($limite)->values()->all(),
        ];
    }

    private function buscarCreativos(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $texto = trim((string) ($input['texto'] ?? ''));
        if (mb_strlen($texto) < 2) {
            throw new ConsultaNoPermitida('Escribe al menos 2 letras del nombre del creativo.');
        }
        $meses = array_slice($this->meses($pais['id']), -$this->limite($input['meses'] ?? null, 3, 6));

        $porArte = [];
        foreach ($meses as $mes) {
            foreach ($this->cardsDelMes($pais['id'], $mes) as $card) {
                $buscable = mb_strtolower(implode(' ', [$card['arte'] ?? '', $card['adNameShort'] ?? '', $card['nombreAmigable'] ?? '', $card['campaignName'] ?? '']));
                if (! str_contains($buscable, mb_strtolower($texto))) {
                    continue;
                }
                $c = $this->creativoCompacto($card);
                $clave = $c['plataforma'].'|'.$c['funnel'].'|'.$c['arte'];
                $porArte[$clave] ??= array_intersect_key($c, array_flip(['id', 'arte', 'nombre', 'plataforma', 'funnel', 'funnel_propio', 'formato']));
                $porArte[$clave]['por_mes'][$mes] = array_diff_key($c, array_flip(['id', 'arte', 'nombre', 'plataforma', 'funnel', 'funnel_propio', 'formato']));
            }
        }

        // Los de más gasto primero: suelen ser los que importan.
        $encontrados = collect($porArte)->sortByDesc(fn ($c) => array_sum(array_column($c['por_mes'], 'gasto')))->values()->all();

        return [
            'pais' => $pais['nombre'],
            'moneda' => 'USD',
            'meses_revisados' => $meses,
            'encontrados' => count($encontrados),
            'creativos' => array_slice($encontrados, 0, 15),
            'nota' => count($encontrados) > 15 ? 'Hay más coincidencias; pide a la persona un nombre más específico.' : null,
        ];
    }

    private function compararMeses(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $meses = $this->meses($pais['id']);
        $mesB = $this->mes($pais['id'], $input['mes_b'] ?? null);
        $mesA = isset($input['mes_a']) && $input['mes_a'] !== ''
            ? $this->mes($pais['id'], $input['mes_a'])
            : ($meses[array_search($mesB, $meses, true) - 1] ?? null);
        if ($mesA === null) {
            throw new ConsultaNoPermitida("No hay un mes anterior a {$mesB} para comparar.");
        }
        if ($mesA > $mesB) {
            [$mesA, $mesB] = [$mesB, $mesA];
        }
        $metricaFija = in_array($input['metrica'] ?? null, self::METRICAS, true) ? $input['metrica'] : null;
        $porFunnel = (bool) ($input['por_funnel'] ?? true);
        $posicion = max(1, min(25, (int) ($input['posicion'] ?? 1)));

        $porMes = [];
        foreach ([$mesA, $mesB] as $mes) {
            $porMes[$mes] = collect($this->cardsDelMes($pais['id'], $mes))
                ->when($input['plataforma'] ?? null, fn ($c, $p) => $c->filter(fn ($card) => mb_strtolower((string) $card['plataforma']) === mb_strtolower($p)))
                ->map(fn ($card) => $this->creativoCompacto($card))
                ->groupBy(fn ($c) => $porFunnel ? $c['funnel'] : 'General');
        }

        $grupos = $porFunnel ? array_keys(self::CRITERIO_FUNNEL) : ['General'];
        $salida = [];
        foreach ($grupos as $grupo) {
            $metrica = $metricaFija ?? (self::CRITERIO_FUNNEL[$grupo] ?? 'cac');
            $fila = ['grupo' => $grupo, 'metrica' => $metrica, 'meses' => []];
            foreach ([$mesA, $mesB] as $mes) {
                $fila['meses'][$mes] = $this->lugar(($porMes[$mes][$grupo] ?? collect())->values()->all(), $metrica, $posicion);
            }
            if ($fila['meses'][$mesA]['total']['creativos'] + $fila['meses'][$mesB]['total']['creativos'] > 0) {
                $salida[] = $fila;
            }
        }

        return [
            'pais' => $pais['nombre'],
            'moneda' => 'USD',
            'mes_a' => $mesA,
            'mes_b' => $mesB,
            'posicion' => $posicion,
            'por_funnel' => $porFunnel,
            'plataforma' => $input['plataforma'] ?? null,
            'grupos' => $salida,
        ];
    }

    /**
     * El creativo en la posición pedida de un grupo según la métrica, entre
     * los que tienen volumen suficiente, más los totales del grupo.
     *
     * @param  list<array<string, mixed>>  $creativos  compactos
     */
    private function lugar(array $creativos, string $metrica, int $posicion): array
    {
        $suma = fn (string $k) => array_sum(array_map(fn ($c) => (float) ($c[$k] ?? 0), $creativos));
        [$gasto, $nc, $ordenes, $installs, $impresiones, $clicks] = [$suma('gasto'), $suma('nc'), $suma('ordenes'), $suma('installs'), $suma('impresiones'), $suma('clicks')];
        $total = [
            'creativos' => count($creativos),
            'gasto' => round($gasto, 2), 'nc' => (int) $nc, 'ordenes' => (int) $ordenes,
            'cac' => $nc > 0 ? round($gasto / $nc, 2) : null,
            'cpo' => $ordenes > 0 ? round($gasto / $ordenes, 2) : null,
            'cpi' => $installs > 0 ? round($gasto / $installs, 2) : null,
            'cpm' => $impresiones > 0 ? round($gasto / $impresiones * 1000, 2) : null,
            'ctr' => $impresiones > 0 ? round($clicks / $impresiones * 100, 2) : null,
        ];

        $minimo = null;
        if (isset(self::BASE_METRICA[$metrica])) {
            [$base, $absoluto] = self::BASE_METRICA[$metrica];
            $minimo = ['base' => $base, 'valor' => (int) max($absoluto, ceil($suma($base) * 0.02))];
        }
        $candidatos = collect($creativos)
            ->filter(fn ($c) => $c[$metrica] !== null && (! in_array($metrica, self::METRICAS_COSTO, true) || $c[$metrica] > 0))
            ->filter(fn ($c) => $minimo === null || (float) ($c[$minimo['base']] ?? 0) >= $minimo['valor']);
        $ordenados = in_array($metrica, self::METRICAS_COSTO, true) ? $candidatos->sortBy($metrica) : $candidatos->sortByDesc($metrica);

        return [
            'creativo' => $ordenados->values()->get($posicion - 1),
            'considerados' => $candidatos->count(),
            'minimo' => $minimo,
            'total' => $total,
        ];
    }

    // ---------------------------------------------------------------- EPA

    private function estadoCargas(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);

        $cargas = Importacion::where('pais_id', $pais['id'])->latest('creado_en')->latest('id')
            ->limit($this->limite($input['limite'] ?? null, 5, 15))
            ->get()
            ->map(function (Importacion $i) {
                $error = $i->estado === 'error' ? ErrorImportacion::explicar($i->error_mensaje) : null;
                $conciliacion = is_array($i->conciliacion) ? $i->conciliacion : null;

                return [
                    'id' => $i->id,
                    'origen' => $i->origen,
                    'archivo' => $i->nombre_archivo,
                    'desde' => $i->desde?->toDateString(),
                    'hasta' => $i->hasta?->toDateString(),
                    'estado' => $i->estado,
                    'cargada_en' => $i->creado_en?->toIso8601String(),
                    'creativos_tocados' => $i->creativos_tocados,
                    'resultados_tocados' => $i->resultados_tocados,
                    'venta_real_meta' => ['nc' => $this->numero($i->nc_total_real_meta), 'ordenes' => $this->numero($i->orders_total_real_meta)],
                    'venta_real_tiktok' => ['nc' => $this->numero($i->nc_total_real_tiktok), 'ordenes' => $this->numero($i->orders_total_real_tiktok)],
                    'error' => $error ? ['titulo' => $error['titulo'], 'mensaje' => $error['mensaje'], 'que_hacer' => $error['accion']] : null,
                    'conciliacion' => $conciliacion ? array_intersect_key($conciliacion, array_flip(['totales', 'resultados_sin_gasto', 'sin_cuenta'])) : null,
                ];
            });

        return ['pais' => $pais['nombre'], 'cargas' => $cargas->all()];
    }

    private function ventaReal(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $mes = $this->mes($pais['id'], $input['mes'] ?? null);

        $capturada = VentaReal::where('pais_id', $pais['id'])->where('mes', $mes)->get()
            ->map(fn (VentaReal $v) => [
                'plataforma' => $v->plataforma,
                'desde' => $v->fecha_inicio?->toDateString(),
                'hasta' => $v->fecha_fin?->toDateString(),
                'nc' => $v->nc_total_real,
                'ordenes' => $v->orders_total_real,
            ])->all();

        $enDashboard = Resultado::query()
            ->join('creativos', 'creativos.id', '=', 'resultados.creativo_id')
            ->where('creativos.cuenta_id', $this->contexto->cuenta->id)
            ->where('creativos.pais_id', $pais['id'])
            ->where('resultados.mes', $mes)
            ->groupBy('creativos.plataforma')
            ->selectRaw('creativos.plataforma, SUM(resultados.nc) as nc, SUM(resultados.orders) as ordenes, SUM(resultados.cost) as gasto, SUM(CASE WHEN resultados.cost > 0 THEN resultados.nc ELSE 0 END) as nc_con_gasto')
            ->get()
            ->map(fn ($f) => [
                'plataforma' => $f->plataforma,
                'nc' => (int) $f->nc,
                'ordenes' => (int) $f->ordenes,
                'gasto' => round((float) $f->gasto, 2),
                'cac_general' => $f->nc > 0 ? round($f->gasto / $f->nc, 2) : null,
                'nc_en_anuncios_con_gasto' => (int) $f->nc_con_gasto,
            ])->all();

        return ['pais' => $pais['nombre'], 'mes' => $mes, 'moneda' => 'USD', 'venta_real_capturada' => $capturada, 'suma_en_dashboard' => $enDashboard];
    }

    private function controlGasto(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $al = is_string($input['al'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input['al']) ? $input['al'] : null;
        $datos = app(ControlGasto::class)->armar($pais['id'], $pais['slug'], $al);

        $corte = CarbonImmutable::parse($datos['corte']);
        $fechas = $datos['fechas'];
        $indices = fn (callable $incluir) => array_keys(array_filter($fechas, $incluir));
        $semana = $indices(fn ($f) => $f > $corte->subDays(7)->toDateString());
        $mes = $indices(fn ($f) => str_starts_with($f, $corte->format('Y-m')));
        $sumar = function (array $serie, array $idx): array {
            $t = [0, 0, 0, 0, 0];
            foreach ($idx as $i) {
                foreach ($t as $k => $_) {
                    $t[$k] += (float) ($serie[$i][$k] ?? 0);
                }
            }

            return ['gasto' => round($t[0], 2), 'installs' => (int) $t[1], 'nc' => (int) $t[2], 'recompras' => (int) $t[3], 'ordenes' => (int) $t[4], 'cac' => $t[2] > 0 ? round($t[0] / $t[2], 2) : null];
        };

        $campanias = collect($datos['campanias'])
            ->map(fn ($c) => [
                'campania' => $c['campania'],
                'nombre' => $c['nombre'],
                'medio' => $c['medio'],
                'funnel' => $c['funnel'],
                'status' => $c['status'],
                'responsable' => $c['responsable'],
                // Sin budget en el Daily = null (no $0).
                'budget' => $c['budget'] ?: null,
                'daily' => $c['daily'] ?? null,
                'ultimos_7_dias' => $sumar($c['serie'], $semana),
                'mes_al_corte' => $sumar($c['serie'], $mes),
                // Gasto día por día de la última semana (el más viejo primero):
                // deja ver qué campaña dejó de gastar o empezó a gastar.
                'gasto_por_dia' => array_values(array_map(fn ($i) => round((float) ($c['serie'][$i][0] ?? 0), 2), $semana)),
            ])
            ->sortByDesc(fn ($c) => $c['mes_al_corte']['gasto'])
            ->values();

        // Una campaña en particular: solo ella y sus alertas.
        $texto = mb_strtolower(trim((string) ($input['campania'] ?? '')));
        $coincide = fn (?string ...$nombres) => $texto === '' || collect($nombres)->filter()->contains(fn ($n) => str_contains(mb_strtolower($n), $texto));
        $campanias = $campanias->filter(fn ($c) => $coincide($c['campania'], $c['nombre']))->values();
        $alertas = collect($datos['alertasCuenta'])->filter(fn ($a) => $coincide($a['campania'] ?? null, $a['nombre'] ?? null));

        $revisadas = (array) $datos['revisadas'];

        return [
            'pais' => $pais['nombre'],
            'moneda' => 'USD',
            'corte' => $datos['corte'],
            'dias_de_gasto_por_dia' => array_values(array_map(fn ($i) => $fechas[$i], $semana)),
            'ultimo_dia_con_costos' => $datos['ultimoCosto'],
            'ultimo_dia_con_appsflyer' => $datos['ultimoAf'],
            'plan' => $datos['plan'],
            'campania_buscada' => $texto !== '' ? $input['campania'] : null,
            'alertas' => $alertas->map(fn ($a) => [
                ...array_diff_key($a, array_flip(['clave'])),
                'revisada_por' => $revisadas[$a['clave'] ?? ''] ?? null,
            ])->values()->all(),
            'campanias' => $campanias->take(40)->all(),
            'campanias_omitidas' => max(0, $campanias->count() - 40),
        ];
    }

    private function gastoHoy(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $dia = ($input['dia'] ?? 'hoy') === 'ayer' ? 'ayer' : 'hoy';
        [$fecha] = EnVivoController::fechas($dia);
        $texto = trim((string) ($input['campania'] ?? ''));

        $base = DB::table('plataforma_anuncios_diario')
            ->where('cuenta_id', $this->contexto->cuenta->id)->where('pais_id', $pais['id'])->where('fecha', $fecha);
        $filas = (clone $base)
            ->groupBy('plataforma', 'campania_id')
            ->selectRaw('plataforma, campania_id, MAX(campania) campania, SUM(costo) costo, SUM(impresiones) impresiones, SUM(clicks) clicks')
            ->get()
            ->map(fn ($f) => [
                'campania' => $f->campania,
                'plataforma' => $f->plataforma,
                'gasto' => round((float) $f->costo, 2),
                'impresiones' => (int) $f->impresiones,
                'clicks' => (int) $f->clicks,
                'ctr' => $f->impresiones > 0 ? round($f->clicks / $f->impresiones * 100, 2) : null,
                'cpm' => $f->impresiones > 0 ? round($f->costo / $f->impresiones * 1000, 2) : null,
            ])
            ->sortByDesc('gasto')->values();

        $elegidas = $texto === '' ? $filas : $filas->filter(fn ($c) => str_contains(mb_strtolower($c['campania']), mb_strtolower($texto)))->values();
        $actualizado = (clone $base)->max('actualizado_en');
        $suma = fn ($c, string $k) => round($c->sum($k), 2);

        // Hoy contra ayer a la misma hora (gasto por hora; hora de la cuenta
        // en cada plataforma), con el mismo filtro de campaña.
        $comparacion = null;
        if ($dia === 'hoy') {
            $porHora = fn () => DB::table('plataforma_campanias_hora')
                ->where('cuenta_id', $this->contexto->cuenta->id)->where('pais_id', $pais['id'])
                ->when($texto !== '', fn ($q) => $q->where('campania', 'like', '%'.$texto.'%'));
            $hasta = $porHora()->where('fecha', $fecha)->max('hora');
            if ($hasta !== null) {
                [$ayer] = EnVivoController::fechas('ayer');
                $comparacion = [
                    'hasta_hora' => (int) $hasta,
                    'hoy' => round((float) $porHora()->where('fecha', $fecha)->where('hora', '<=', $hasta)->sum('costo'), 2),
                    'ayer' => round((float) $porHora()->where('fecha', $ayer)->where('hora', '<=', $hasta)->sum('costo'), 2),
                    'ayer_completo' => round((float) $porHora()->where('fecha', $ayer)->sum('costo'), 2),
                ];
            }
        }

        return [
            'pais' => $pais['nombre'],
            'moneda' => 'USD',
            'dia' => $dia,
            'fecha' => $fecha,
            'actualizado' => $actualizado ? CarbonImmutable::parse($actualizado, 'UTC')->setTimezone('America/Mexico_City')->toIso8601String() : null,
            'campania_buscada' => $texto ?: null,
            'total' => ['gasto' => $suma($elegidas, 'gasto'), 'impresiones' => (int) $elegidas->sum('impresiones'), 'clicks' => (int) $elegidas->sum('clicks')],
            'por_plataforma' => $elegidas->groupBy('plataforma')->map(fn ($g) => $suma($g, 'gasto'))->all(),
            'campanias' => $elegidas->take(25)->all(),
            'contra_ayer_misma_hora' => $comparacion,
            'campanias_con_gasto' => $filas->where('gasto', '>', 0)->count(),
            // Si la búsqueda no encontró nada: las de más gasto, para sugerir.
            'sugerencias' => $texto !== '' && $elegidas->isEmpty() ? $filas->take(5)->pluck('campania')->all() : [],
        ];
    }

    private function historialCambios(array $input): array
    {
        $pais = $this->contexto->pais($input['pais'] ?? null);
        $area = isset(HistorialCambios::AREAS[$input['area'] ?? '']) ? $input['area'] : null;
        $datos = app(HistorialCambios::class)->listar($pais['slug'], $pais['codigo'], ['area' => $area], $this->limite($input['limite'] ?? null, 15, 40));

        return [
            'pais' => $pais['nombre'],
            'eventos' => array_map(fn ($e) => array_intersect_key($e, array_flip(['en', 'quien', 'area', 'texto'])), $datos['eventos']),
            'hay_mas' => $datos['hayMas'],
        ];
    }

    // ---------------------------------------------------------------- apoyo

    /** @return list<string> */
    private function meses(int $paisId): array
    {
        return Resultado::whereHas('creativo', fn ($q) => $q->where('pais_id', $paisId))
            ->distinct()->orderBy('mes')->pluck('mes')->all();
    }

    private function mes(int $paisId, ?string $pedido): string
    {
        $meses = $this->meses($paisId);
        if ($meses === []) {
            throw new ConsultaNoPermitida('Este país todavía no tiene datos de creativos cargados.');
        }
        if ($pedido === null || $pedido === '') {
            return end($meses);
        }
        if (! in_array($pedido, $meses, true)) {
            throw new ConsultaNoPermitida("No hay datos de {$pedido}. Meses disponibles: ".implode(', ', $meses).'.');
        }

        return $pedido;
    }

    /** @return list<array<string, mixed>> */
    private function cardsDelMes(int $paisId, string $mes): array
    {
        $creativos = Creativo::where('pais_id', $paisId)
            ->whereHas('resultados', fn ($q) => $q->where('mes', $mes))
            ->with(['resultados' => fn ($q) => $q->where('mes', $mes), 'correccionNombre'])
            ->get();
        $cards = VentaRealYAgrupacion::agruparPorArteYFunnel(CardsCreativos::desdeMes($creativos))['cards'];

        // Un cliente no ve anuncios sin clasificar (igual que la pestaña).
        if (! $this->contexto->esEpa()) {
            $cards = array_values(array_filter($cards, fn ($c) => ($c['etapaFunnel'] ?? 'Sin clasificar') !== 'Sin clasificar'));
        }

        return $cards;
    }

    /** @return array<string, mixed> */
    private function creativoCompacto(array $card): array
    {
        $num = fn ($v, int $decimales = 2) => $v === null ? null : round((float) $v, $decimales);

        return [
            // Creativo representante del arte: el chat muestra su imagen.
            'id' => $card['id'] ?? null,
            'arte' => $card['arte'] ?? null,
            'nombre' => $card['nombreAmigable'] ?? $card['adNameShort'] ?? null,
            'plataforma' => $card['plataforma'] ?? null,
            'funnel' => self::FUNNEL[$card['etapaFunnel'] ?? ''] ?? 'Sin clasificar',
            'funnel_propio' => $card['funnelPropio'] ?? null,
            'formato' => $card['formato'] ?? null,
            'anuncios' => ($card['esGrupoArte'] ?? false) ? count($card['miembros'] ?? []) : 1,
            'gasto' => $num($card['cost'] ?? null),
            'impresiones' => isset($card['impressions']) ? (int) $card['impressions'] : null,
            'clicks' => isset($card['clicks']) ? (int) $card['clicks'] : null,
            'installs' => isset($card['installs']) ? (int) $card['installs'] : null,
            'nc' => isset($card['ncReal']) ? (int) round((float) $card['ncReal']) : null,
            'ordenes' => isset($card['ordersReal']) ? (int) round((float) $card['ordersReal']) : null,
            'cac' => $num($card['cac'] ?? null),
            'cpo' => $num($card['cpo'] ?? null),
            'cpi' => $num($card['cpi'] ?? null),
            'ctr' => $num($card['ctr'] ?? null),
            'cpm' => $num($card['cpm'] ?? null),
        ];
    }

    private function numero(mixed $v): ?float
    {
        return $v === null ? null : (float) $v;
    }

    private function limite(mixed $pedido, int $porOmision, int $maximo): int
    {
        $n = (int) ($pedido ?? $porOmision);

        return max(1, min($maximo, $n ?: $porOmision));
    }
}
