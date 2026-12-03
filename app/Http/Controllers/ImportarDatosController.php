<?php

namespace App\Http\Controllers;

use App\Jobs\ProcesarImportacionApi;
use App\Jobs\ProcesarImportacionCsv;
use App\Models\AppsflyerApp;
use App\Models\Cuenta;
use App\Models\Importacion;
use App\Models\Pais;
use App\Models\TareaMedios;
use App\Services\Ingesta\ImportadorDatos;
use App\Support\CuentaActual;
use App\Support\ErrorImportacion;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Puerto del panel "Cargar datos" (import-panel) de meta.html/tiktok.html --
 * los 3 endpoints (previsualizar/importar del tab CSV, importarApi del tab
 * API) llaman a ImportadorDatos, la MISMA clase que usan los comandos de
 * consola `importar:csv`/`importar:appsflyer-api`, para que nunca puedan
 * desincronizarse.
 */
class ImportarDatosController extends Controller
{
    /**
     * Cuántos meses hacia atrás (además del mes en curso) puede importar
     * cualquier EPA -- pedido explícito 2026-10-01. Más atrás es
     * exclusivo de superadmin (Gate 'importar-mes-historico'): TikTok deja
     * de devolver métricas de los creativos eliminados, y re-importar ese
     * mes "Por API" pisaría su costo con 0.
     */
    private const MESES_ATRAS_PERMITIDOS = 2;

    /**
     * Una importación "procesando" con más de esto ya la cortó el worker
     * (Cloud Run Job con task-timeout de 60 min, ver deploy.yml) -- se
     * marca como error en estadoImportacion().
     */
    private const MINUTOS_MAXIMOS_IMPORTACION = 70;

    /**
     * Los totales reales son conteos enteros -- un decimal casi siempre es
     * un separador de miles mal escrito ("1.039" en vez de 1039), que
     * reparte casi nada y deja NC en 0 (caso real Ecuador sept 2026).
     */
    private const MENSAJES_TOTALES = [
        'integer' => 'Los totales de venta real deben ser números enteros, sin separador de miles (ej. 1039).',
        'min' => 'Los totales de venta real no pueden ser negativos.',
    ];

    public function show(Request $request, string $pais): Response
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");

        return Inertia::render('ImportarDatos', [
            'pais' => $pais,
            // null = sin límite (superadmin). Solo UX -- la guardia real
            // es rechazarMesHistorico() en importar()/importarApi().
            'mesMinimoImportable' => $request->user()->can('importar-mes-historico') ? null : self::mesMinimoImportable(),
            'puedeEliminarMes' => $request->user()->can('eliminar-mes-importado'),
            // Pausa pedida por Meta/TikTok/AppsFlyer (límite de llamadas):
            // el panel bloquea los botones hasta esa hora aunque recarguen.
            'pausaApis' => ErrorImportacion::pausaActiva(),
        ]);
    }

    /**
     * YYYY-MM del mes más viejo que puede importar un EPA que no es
     * superadmin (hoy octubre -> agosto).
     */
    private static function mesMinimoImportable(): string
    {
        return now(config('app.zona_horaria_negocio'))->startOfMonth()->subMonths(self::MESES_ATRAS_PERMITIDOS)->format('Y-m');
    }

    private function rechazarMesHistorico(Request $request, string $desde): ?JsonResponse
    {
        if ($request->user()->can('importar-mes-historico')) {
            return null;
        }

        $minimo = self::mesMinimoImportable();
        if (substr($desde, 0, 7) >= $minimo) {
            return null;
        }

        return response()->json([
            'error' => 'Solo superadmin puede importar meses anteriores a '.Carbon::createFromFormat('Y-m', $minimo)->locale('es')->translatedFormat('F Y')
                .'. Esos meses pueden tener creativos ya eliminados en TikTok, y re-importarlos por API pondría su costo en 0.',
        ], 403);
    }

    /**
     * Sube el CSV a un archivo temporal y lo parsea para autocompletar
     * Desde/Hasta + mostrar conteos reales -- no persiste nada todavía.
     */
    public function previsualizar(Request $request, string $pais): JsonResponse
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");

        // 30 MB, alineado con docker/php.ini (upload_max_filesize) y
        // client_max_body_size de docker/nginx.conf.
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:csv,txt', 'max:30720'],
        ], [
            'archivo.required' => 'Selecciona el CSV de AppsFlyer.',
            'archivo.uploaded' => 'No se pudo subir el archivo. Si pesa más de 30 MB, exporta el CSV por un rango más corto o filtrado por país.',
            'archivo.file' => 'No se pudo subir el archivo. Vuelve a seleccionarlo.',
            'archivo.mimes' => 'El archivo tiene que ser un CSV (.csv). Si lo abriste en Excel, guárdalo como "CSV UTF-8".',
            'archivo.max' => 'El archivo pesa más de 30 MB. Exporta el CSV por un rango más corto o filtrado por país.',
        ]);

        $token = (string) Str::uuid();
        $rutaRelativa = "imports/{$token}.csv";
        $request->file('archivo')->storeAs('imports', "{$token}.csv");

        $resumen = ImportadorDatos::previsualizar(Storage::path($rutaRelativa), $pais);

        return response()->json([
            ...$resumen,
            'token' => $token,
            'nombreArchivo' => $request->file('archivo')->getClientOriginalName(),
        ]);
    }

    /**
     * Despacha el pipeline completo (mismo ImportadorDatos::importar() que
     * consola/"Por API") a un Job en cola en vez de correrlo síncrono --
     * un CSV real (~250 creativos entre Meta+TikTok) tarda más que el
     * timeout de Cloud Run (300s). El controller responde al instante
     * (202) con el id para que el frontend haga polling de
     * estadoImportacion() -- ver ProcesarImportacionCsv para el resto del
     * flujo y por qué el CSV viaja como contenido en BD, no como ruta.
     */
    public function importar(Request $request, string $pais): JsonResponse
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");
        $paisModelo = Pais::where('codigo', $config['codigo'])->firstOrFail();

        $data = $request->validate([
            'token' => ['required', 'string'],
            'nombre_archivo' => ['required', 'string'],
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date'],
            'nc_total_real_meta' => ['nullable', 'integer', 'min:0'],
            'orders_total_real_meta' => ['nullable', 'integer', 'min:0'],
            'nc_total_real_tiktok' => ['nullable', 'integer', 'min:0'],
            'orders_total_real_tiktok' => ['nullable', 'integer', 'min:0'],
        ], self::MENSAJES_TOTALES);

        if ($rechazo = $this->rechazarMesHistorico($request, $data['desde'])) {
            return $rechazo;
        }

        // Antes de tocar el archivo: si hay pausa, el archivo sigue listo
        // para cuando termine.
        if ($pausa = ErrorImportacion::pausaActiva()) {
            return response()->json(ErrorImportacion::respuestaPausa($pausa), 429);
        }

        $rutaRelativa = "imports/{$data['token']}.csv";
        abort_unless(Storage::exists($rutaRelativa), 404, 'El archivo ya no está disponible. Vuelve a seleccionarlo.');

        $contenidoCsv = Storage::get($rutaRelativa);
        Storage::delete($rutaRelativa);

        $importacion = Importacion::create([
            'pais_id' => $paisModelo->id,
            'origen' => 'csv',
            'nombre_archivo' => $data['nombre_archivo'],
            'desde' => $data['desde'],
            'hasta' => $data['hasta'],
            'nc_total_real_meta' => $data['nc_total_real_meta'] ?? null,
            'orders_total_real_meta' => $data['orders_total_real_meta'] ?? null,
            'nc_total_real_tiktok' => $data['nc_total_real_tiktok'] ?? null,
            'orders_total_real_tiktok' => $data['orders_total_real_tiktok'] ?? null,
            'estado' => 'procesando',
            'csv_contenido' => $contenidoCsv,
        ]);

        ProcesarImportacionCsv::dispatch(
            $importacion->id,
            $pais,
            $data['desde'],
            $data['hasta'],
            $data['nc_total_real_meta'] ?? null,
            $data['orders_total_real_meta'] ?? null,
            $data['nc_total_real_tiktok'] ?? null,
            $data['orders_total_real_tiktok'] ?? null,
            $data['nombre_archivo'],
        );

        return response()->json([
            'importacionId' => $importacion->id,
            'estado' => 'procesando',
        ], 202);
    }

    /**
     * Polling del frontend mientras ProcesarImportacionCsv corre en
     * background -- mismo shape de respuesta que el importar() síncrono de
     * antes cuando estado=completado, para no tener que tocar cómo
     * ImportarDatos.vue pinta el resumen final.
     */
    public function estadoImportacion(Request $request, string $pais, int $id): JsonResponse
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");
        $paisModelo = Pais::where('codigo', $config['codigo'])->firstOrFail();

        $importacion = Importacion::where('pais_id', $paisModelo->id)->findOrFail($id);

        // Colgada: el worker (Cloud Run Job, task-timeout 60 min) ya la
        // cortó sin poder marcarla -- sin esto quedaba "procesando" para
        // siempre y el panel haciendo polling sin fin (2026-10-06).
        if ($importacion->estado === 'procesando' && $importacion->creado_en?->lt(now()->subMinutes(self::MINUTOS_MAXIMOS_IMPORTACION))) {
            $importacion->update([
                'estado' => 'error',
                'error_mensaje' => 'La importación se detuvo: tardó más de '.self::MINUTOS_MAXIMOS_IMPORTACION.' minutos. Vuelve a intentarlo; si se repite, avísale al equipo de desarrollo.',
            ]);
        }

        if ($importacion->estado === 'error') {
            $explicacion = ErrorImportacion::explicar($importacion->error_mensaje);

            return response()->json([
                'estado' => 'error',
                'error' => $explicacion['mensaje'],
                'explicacion' => $explicacion,
                'pausaHasta' => ErrorImportacion::pausaActiva()['hasta'] ?? null,
                'puedeReintentar' => $this->sePuedeReintentar($importacion, $explicacion),
            ], 422);
        }

        if ($importacion->estado === 'procesando') {
            // progreso 0 sin etapa = todavía en cola (el worker no la tomó).
            return response()->json([
                'estado' => 'procesando',
                'progreso' => $importacion->progreso,
                'etapa' => $importacion->etapa,
            ]);
        }

        return response()->json([
            'estado' => 'completado',
            'esRangoParcial' => (bool) $importacion->es_rango_parcial,
            'creativosTocados' => $importacion->creativos_tocados,
            'resultadosTocados' => $importacion->resultados_tocados,
            'tieneMetaTrue' => $importacion->tiene_meta_true,
            'problemas' => $importacion->problemas,
            'excluidos' => $importacion->excluidos,
            'sinActividadDescartados' => $importacion->sin_actividad_descartados,
            'conciliacion' => $importacion->conciliacion,
            // Imágenes/videos que se siguen guardando en background -- el
            // panel avisa cuando estén listos (ver TareaMediosController).
            'tareaMediosId' => TareaMedios::where('importacion_id', $importacion->id)->value('id'),
        ]);
    }

    /**
     * Trae AppsFlyer vía API en vez de CSV subido a mano -- misma clase
     * ImportadorDatos (importarDesdeApi) que usa `importar:appsflyer-api`
     * por consola. Sin archivo/token/preview: no hay "archivo equivocado"
     * que previsualizar antes de confirmar.
     */
    public function importarApi(Request $request, string $pais): JsonResponse
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");
        $paisModelo = Pais::where('codigo', $config['codigo'])->firstOrFail();

        $data = $request->validate([
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date'],
            'nc_total_real_meta' => ['nullable', 'integer', 'min:0'],
            'orders_total_real_meta' => ['nullable', 'integer', 'min:0'],
            'nc_total_real_tiktok' => ['nullable', 'integer', 'min:0'],
            'orders_total_real_tiktok' => ['nullable', 'integer', 'min:0'],
        ], self::MENSAJES_TOTALES);

        if ($rechazo = $this->rechazarMesHistorico($request, $data['desde'])) {
            return $rechazo;
        }

        if ($pausa = ErrorImportacion::pausaActiva()) {
            return response()->json(ErrorImportacion::respuestaPausa($pausa), 429);
        }

        // Errores que se saben ANTES de encolar -- no tiene sentido esperar
        // al worker para descubrirlos.
        if (substr($data['desde'], 0, 7) !== substr($data['hasta'], 0, 7) || $data['desde'] > $data['hasta']) {
            return response()->json(['error' => 'Desde y hasta deben caer en el mismo mes, y desde no puede ser después de hasta.'], 422);
        }
        if (AppsflyerApp::where('pais_id', $paisModelo->id)->doesntExist()) {
            return response()->json(['error' => "{$paisModelo->nombre} no tiene apps de AppsFlyer configuradas -- agrégalas en Ajustes para poder importar por API."], 422);
        }
        $cuenta = Cuenta::findOrFail(CuentaActual::id());
        if (! $cuenta->credencial('appsflyer')?->listaParaImportar()) {
            return response()->json(['error' => "{$cuenta->nombre} no tiene AppsFlyer configurado (token o BigQuery) -- agrégalo en Cuentas → editar → Medición para poder importar por API."], 422);
        }

        // Background, igual que el CSV (2026-10-06): un país grande puede
        // pasar el timeout de Cloud Run. El panel hace polling de
        // estadoImportacion() y muestra el avance (ver ProcesarImportacionApi).
        $importacion = Importacion::create([
            'pais_id' => $paisModelo->id,
            'origen' => 'appsflyer_api',
            'nombre_archivo' => "AppsFlyer API {$data['desde']}..{$data['hasta']}",
            'desde' => $data['desde'],
            'hasta' => $data['hasta'],
            'nc_total_real_meta' => $data['nc_total_real_meta'] ?? null,
            'orders_total_real_meta' => $data['orders_total_real_meta'] ?? null,
            'nc_total_real_tiktok' => $data['nc_total_real_tiktok'] ?? null,
            'orders_total_real_tiktok' => $data['orders_total_real_tiktok'] ?? null,
            'estado' => 'procesando',
        ]);

        ProcesarImportacionApi::dispatch(
            $importacion->id,
            $pais,
            $data['desde'],
            $data['hasta'],
            $data['nc_total_real_meta'] ?? null,
            $data['orders_total_real_meta'] ?? null,
            $data['nc_total_real_tiktok'] ?? null,
            $data['orders_total_real_tiktok'] ?? null,
        );

        return response()->json(['importacionId' => $importacion->id, 'estado' => 'procesando'], 202);
    }

    /**
     * "Reintentar" (2026-12-02): vuelve a correr una carga que falló por algo
     * pasajero (pausa de Meta, sin conexión...) con el mismo archivo, rango y
     * totales, sin que nadie tenga que volver a subir ni teclear nada.
     */
    public function reintentar(Request $request, string $pais, int $id): JsonResponse
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");
        $paisModelo = Pais::where('codigo', $config['codigo'])->firstOrFail();
        $fallida = Importacion::where('pais_id', $paisModelo->id)->findOrFail($id);

        if ($pausa = ErrorImportacion::pausaActiva()) {
            return response()->json(ErrorImportacion::respuestaPausa($pausa), 429);
        }
        if (! $this->sePuedeReintentar($fallida, ErrorImportacion::explicar($fallida->error_mensaje))) {
            return response()->json(['error' => 'Esta carga ya no se puede reintentar. Vuelve a seleccionar el archivo y cárgalo de nuevo.'], 422);
        }
        if ($rechazo = $this->rechazarMesHistorico($request, $fallida->desde->toDateString())) {
            return $rechazo;
        }

        $nueva = Importacion::create([
            ...$fallida->only(['pais_id', 'origen', 'nombre_archivo', 'nc_total_real_meta', 'orders_total_real_meta', 'nc_total_real_tiktok', 'orders_total_real_tiktok', 'csv_contenido']),
            'desde' => $fallida->desde->toDateString(),
            'hasta' => $fallida->hasta->toDateString(),
            'estado' => 'procesando',
        ]);
        $fallida->update(['csv_contenido' => null]);

        $totales = array_map(
            fn ($v) => $v === null ? null : (int) $v,
            [$nueva->nc_total_real_meta, $nueva->orders_total_real_meta, $nueva->nc_total_real_tiktok, $nueva->orders_total_real_tiktok],
        );
        $nueva->origen === 'csv'
            ? ProcesarImportacionCsv::dispatch($nueva->id, $pais, $nueva->desde->toDateString(), $nueva->hasta->toDateString(), ...$totales, nombreArchivo: $nueva->nombre_archivo)
            : ProcesarImportacionApi::dispatch($nueva->id, $pais, $nueva->desde->toDateString(), $nueva->hasta->toDateString(), ...$totales);

        return response()->json(['importacionId' => $nueva->id, 'estado' => 'procesando'], 202);
    }

    private function sePuedeReintentar(Importacion $importacion, array $explicacion): bool
    {
        return $importacion->estado === 'error'
            && $explicacion['reintentable']
            && ($importacion->origen !== 'csv' || $importacion->csv_contenido !== null);
    }

    /**
     * resumenPorArte -- 2026-08-28, pedido explícito: al final del panel
     * "Cargar datos", una tabla agrupada por arte + FECHA (una fila por
     * arte por día -- pedido explícito posterior: "agregar una columna de
     * fecha para que se puedan ver por día"), mismas columnas que la
     * pestaña "Overview"/Meta Ads/TikTok Ads del Google Sheet de QA que ya
     * usan, para comparar lado a lado y cazar diferencias.
     *
     * Grano DIARIO (`resultados_diarios`), no mensual -- es el grano real
     * que trae Supermetrics en el sheet (por día y por anuncio). Solo
     * existe para países con pipeline diario (hoy Panamá, ver
     * ImportadorDatosDiario) -- un país sin esa tabla poblada simplemente
     * devuelve `rangoMin`/`rangoMax` null y `filas` vacío, el front muestra
     * el aviso correspondiente, nunca fuerza un dato que no existe.
     *
     * desde/hasta son querystring opcionales (YYYY-MM-DD) -- sin ellos,
     * default a los últimos 7 días con datos reales (hasta `rangoMax`, el
     * último día con alguna fila para este país), para que el primer
     * vistazo siempre traiga algo aunque hoy todavía no se haya importado.
     * Clampeados a [rangoMin, rangoMax] -- nunca se pide un rango fuera de
     * lo que existe.
     *
     * CPI/CAC/CPO se recalculan sobre la SUMA de cost/installs/nc/orders
     * del grupo (arte+fecha), nunca promediando un cpi/cac/cpo ya guardado
     * -- promediar eso pesaría mal un creativo con pocas installs igual que
     * uno con miles. nc/orders usan `nc_real`/`orders_real` cuando existen
     * (ya prorrateados por fila, ver migración de resultados_diarios),
     * crudo de AppsFlyer como fallback -- mismo criterio que
     * motor.js:derivarMetricaDiaria.
     */
    public function resumenPorArte(Request $request, string $pais): JsonResponse
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");

        $paisModelo = Pais::where('codigo', $config['codigo'])->firstOrFail();

        $rango = DB::table('resultados_diarios')
            ->join('creativos', 'creativos.id', '=', 'resultados_diarios.creativo_id')
            ->where('creativos.cuenta_id', CuentaActual::id())
            ->where('creativos.pais_id', $paisModelo->id)
            ->selectRaw('MIN(fecha) as min, MAX(fecha) as max')
            ->first();

        $rangoMin = $rango?->min ? substr((string) $rango->min, 0, 10) : null;
        $rangoMax = $rango?->max ? substr((string) $rango->max, 0, 10) : null;

        $hasta = $request->query('hasta') ?: $rangoMax;
        $desde = $request->query('desde') ?: ($hasta ? Carbon::parse($hasta)->subDays(6)->toDateString() : null);
        if ($desde && $rangoMin && $desde < $rangoMin) {
            $desde = $rangoMin;
        }
        if ($hasta && $rangoMax && $hasta > $rangoMax) {
            $hasta = $rangoMax;
        }

        // Filtros (2026-11-11, mismos que "Datos por mes"): por arte o por
        // anuncio, plataforma, etapa y búsqueda -- en el servidor para que el
        // total de abajo también los respete.
        $porAnuncio = $request->query('agrupar') === 'anuncio';
        $plataforma = in_array($request->query('plataforma'), ['meta', 'tiktok'], true) ? $request->query('plataforma') : null;
        $funnel = $request->query('funnel');
        $buscar = trim((string) $request->query('buscar', ''));

        $filas = collect();
        if ($desde && $hasta) {
            $consulta = DB::table('resultados_diarios')
                ->join('creativos', 'creativos.id', '=', 'resultados_diarios.creativo_id')
                ->where('creativos.cuenta_id', CuentaActual::id())
                ->where('creativos.pais_id', $paisModelo->id)
                ->whereBetween('resultados_diarios.fecha', [$desde, $hasta])
                ->when($plataforma, fn ($q) => $q->where('creativos.plataforma', $plataforma))
                ->when($funnel === 'SIN', fn ($q) => $q->whereNull('creativos.funnel'))
                ->when($funnel && $funnel !== 'SIN' && $funnel !== 'TODOS', fn ($q) => $q->where('creativos.funnel', $funnel))
                ->when($buscar !== '', function ($q) use ($buscar) {
                    $like = '%'.addcslashes($buscar, '%_\\').'%';
                    $q->where(fn ($w) => $w->where('creativos.nombre_comun', 'like', $like)
                        ->orWhere('creativos.nombre_completo', 'like', $like)
                        ->orWhere('creativos.ad_id', 'like', $like)
                        ->orWhere('creativos.nombre_campania', 'like', $like));
                });

            // Por arte: arte + plataforma + etapa, igual que "Datos por mes"
            // (antes un arte con anuncios en dos etapas salía en una sola
            // fila con la etapa de uno solo).
            $consulta = $porAnuncio
                ? $consulta->groupBy('creativos.id', 'resultados_diarios.fecha')
                : $consulta->groupBy('creativos.nombre_comun', 'creativos.plataforma', 'creativos.funnel', 'resultados_diarios.fecha');

            $filas = $consulta
                ->orderByDesc('resultados_diarios.fecha')
                ->orderByRaw('MIN(creativos.nombre_comun) is null, MIN(creativos.nombre_comun)')
                ->get([
                    'resultados_diarios.fecha',
                    DB::raw('MIN(creativos.nombre_comun) as nombre_comun'),
                    DB::raw('MIN(creativos.ad_id) as ad_id'),
                    DB::raw('MIN(creativos.nombre_campania) as campania'),
                    DB::raw('MIN(creativos.plataforma) as plataforma'),
                    DB::raw('COUNT(DISTINCT creativos.plataforma) as plataformas'),
                    DB::raw('COUNT(DISTINCT creativos.id) as anuncios'),
                    DB::raw('MIN(creativos.funnel) as funnel'),
                    DB::raw('SUM(resultados_diarios.cost) as cost'),
                    DB::raw('SUM(resultados_diarios.impressions) as impressions'),
                    DB::raw('SUM(resultados_diarios.clicks) as clicks'),
                    DB::raw('SUM(resultados_diarios.installs) as installs'),
                    DB::raw('SUM(COALESCE(resultados_diarios.nc_real, resultados_diarios.nc)) as nc'),
                    DB::raw('SUM(COALESCE(resultados_diarios.orders_real, resultados_diarios.orders)) as orders'),
                ])
                ->map(fn ($fila) => [
                    ...$this->filaConEficiencias(
                        $fila->nombre_comun,
                        (float) $fila->cost,
                        (int) $fila->impressions,
                        (int) $fila->clicks,
                        (int) $fila->installs,
                        (float) $fila->nc,
                        (float) $fila->orders,
                        substr((string) $fila->fecha, 0, 10),
                        $fila->funnel,
                    ),
                    // Por arte un mismo arte puede venir de Meta y TikTok.
                    'plataforma' => (int) $fila->plataformas > 1 ? 'ambas' : $fila->plataforma,
                    'adId' => $porAnuncio ? $fila->ad_id : null,
                    'anuncios' => (int) $fila->anuncios,
                    'campania' => $porAnuncio ? $fila->campania : null,
                ]);
        }

        $totales = $this->filaConEficiencias(
            null,
            (float) $filas->sum('cost'),
            (int) $filas->sum('impressions'),
            (int) $filas->sum('clicks'),
            (int) $filas->sum('installs'),
            (float) $filas->sum('nc'),
            (float) $filas->sum('orders'),
        );

        return response()->json([
            'desde' => $desde,
            'hasta' => $hasta,
            'rangoMin' => $rangoMin,
            'rangoMax' => $rangoMax,
            'filas' => $filas->values(),
            'totales' => $totales,
        ]);
    }

    /**
     * @return array{fecha: ?string, nombreComun: ?string, funnel: ?string, cost: float, impressions: int, clicks: int, installs: int, cpi: ?float, nc: float, cac: ?float, orders: float, cpo: ?float}
     */
    private function filaConEficiencias(?string $nombreComun, float $cost, int $impressions, int $clicks, int $installs, float $nc, float $orders, ?string $fecha = null, ?string $funnel = null): array
    {
        return [
            'fecha' => $fecha,
            'nombreComun' => $nombreComun,
            'funnel' => $funnel,
            'cost' => $cost,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'installs' => $installs,
            'cpi' => $installs > 0 ? $cost / $installs : null,
            'nc' => $nc,
            'cac' => $nc > 0 ? $cost / $nc : null,
            'orders' => $orders,
            'cpo' => $orders > 0 ? $cost / $orders : null,
        ];
    }
}
