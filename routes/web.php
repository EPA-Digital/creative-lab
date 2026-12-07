<?php

use App\Http\Controllers\AfDataController;
use App\Http\Controllers\AjustesController;
use App\Http\Controllers\AnalisisCreativoController;
use App\Http\Controllers\AsistenteController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ControlGastoController;
use App\Http\Controllers\CuentasController;
use App\Http\Controllers\DailyController;
use App\Http\Controllers\DatosMensualesController;
use App\Http\Controllers\DiarioController;
use App\Http\Controllers\EnVivoController;
use App\Http\Controllers\EvaluacionCreativoController;
use App\Http\Controllers\FuentesController;
use App\Http\Controllers\FunnelController;
use App\Http\Controllers\GestionNombresController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\ImportarDatosController;
use App\Http\Controllers\InteligenciaController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LogoCuentaController;
use App\Http\Controllers\MediosDataController;
use App\Http\Controllers\OptimizacionesController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SinCreativoController;
use App\Http\Controllers\SistemaOperativoController;
use App\Http\Controllers\TareaMediosController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\UsuariosController;
use App\Http\Controllers\VideoCreativoController;
use App\Http\Controllers\WeeklyController;
use App\Models\Cuenta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Todo el negocio detrás de login (2026-09-23) -- antes nada tenía
// middleware auth, dependía 100% de que Cloud Run fuera privado. Con login
// real (Google @epa.digital / correo-contraseña para 'cliente', ver
// routes/auth.php), el servicio pasa a ser público y la protección vive
// acá.
Route::middleware('auth')->group(function () {
    // Puerto de index.html -- selector de país, entrada real de la app.
    // LandingController filtra a los países que el usuario tiene asignados
    // (ver EnsureAccesoPais) -- nunca muestra una tarjeta que después 403ee.
    Route::get('/', [LandingController::class, 'index'])->name('landing');

    // URLs de antes de multi-cuenta (/pais/{pais}/...) -- todo era TaDa:
    // se redirigen a /tada/pais/... para no romper links guardados.
    Route::get('/pais/{pais}/{resto?}', function (Request $request, string $pais, ?string $resto = null) {
        $query = $request->getQueryString();

        return redirect('/'.Cuenta::SLUG_TADA."/pais/{$pais}".($resto ? "/{$resto}" : '').($query ? "?{$query}" : ''));
    })->where('resto', '.*');

    // Scope por cuenta y país (2026-09-23 país, 2026-11-04 cuenta) --
    // aplica a TODOS los roles por igual, incluido 'director' (ver
    // EnsureAccesoPais). Se asigna desde /usuarios, ver Gate
    // 'gestionar-usuarios' más abajo. {cuenta} la fija ResolverCuentaActual
    // y EnsureAccesoPais la saca de los parámetros: los controllers siguen
    // recibiendo ($pais, ...).
    Route::prefix('{cuenta}/pais/{pais}')->where(['cuenta' => '[a-z0-9-]+'])->middleware('acceso-pais')->group(function () {
        // Lectura -- cualquier usuario logueado con acceso a este país,
        // 'cliente' incluido (solo lectura, ver User::esEpa()).
        Route::get('/analisis/{plataforma?}', [AnalisisCreativoController::class, 'index'])
            ->name('analisis-creativo');
        Route::get('/inteligencia', [InteligenciaController::class, 'index'])->name('inteligencia');
        Route::get('/inteligencia/grupos', [InteligenciaController::class, 'grupos'])->name('inteligencia.grupos');
        // Video del creativo para el modal (2026-10-06) -- ver VideoCreativoController.
        Route::get('/creativos/{creativo}/video', [VideoCreativoController::class, 'show'])->name('creativos.video');

        // Asistente (chat con IA, 2026-12-04): todos los roles; qué puede
        // consultar cada uno lo decide HerramientasAsistente.
        Route::get('/asistente', [AsistenteController::class, 'index'])->name('asistente');
        // Timeline (2026-12-07): lectura aquí (el cliente solo si config('timeline.visible_cliente')); escritura solo EPA.
        Route::get('/timeline', [TimelineController::class, 'index'])->name('timeline');
        Route::get('/timeline/datos', [TimelineController::class, 'datos'])->name('timeline.datos');
        Route::get('/asistente/conversaciones', [AsistenteController::class, 'conversaciones'])->name('asistente.conversaciones');
        Route::get('/asistente/conversaciones/{id}', [AsistenteController::class, 'mensajes'])->whereNumber('id')->name('asistente.mensajes');
        Route::delete('/asistente/conversaciones/{id}', [AsistenteController::class, 'destroy'])->whereNumber('id')->name('asistente.destroy');
        Route::post('/asistente/preguntar', [AsistenteController::class, 'preguntar'])->middleware('throttle:asistente')->name('asistente.preguntar');

        // Escritura / herramientas de gestión -- EPA únicamente (Gate
        // 'epa', ver AppServiceProvider). Un 'cliente' nunca llega acá ni
        // por UI (DashboardLayout.vue las oculta) ni por URL directa (403).
        Route::middleware('can:epa')->group(function () {
            Route::post('/creativos/{creativo}/evaluar', [EvaluacionCreativoController::class, 'evaluar'])
                ->name('creativos.evaluar');

            // AF data (2026-11-13): el export de AppsFlyer limpio por canal, tipo Excel.
            Route::get('/af-data', [AfDataController::class, 'index'])->name('af-data');
            Route::post('/af-data/importar', [AfDataController::class, 'importar'])->name('af-data.importar');
            // Medios data (2026-11-13): gasto por medio y campaña, tipo data.medios.
            Route::get('/medios-data', [MediosDataController::class, 'index'])->name('medios-data');
            Route::post('/medios-data/gasto', [MediosDataController::class, 'store'])->name('medios-data.store');
            Route::delete('/medios-data/gasto/{gasto}', [MediosDataController::class, 'destroy'])->whereNumber('gasto')->name('medios-data.destroy');
            // data.medios (2026-11-18): el export de Supermetrics por medio, día y campaña.
            Route::post('/medios-data/importar', [MediosDataController::class, 'importar'])->name('medios-data.importar');
            // Diario medio / Diario campaña (2026-11-18): data.medios + AF data por día.
            Route::get('/diario-medio', [DiarioController::class, 'medio'])->name('diario-medio');
            Route::get('/diario-campania', [DiarioController::class, 'campania'])->name('diario-campania');
            // Daily (2026-11-18): presupuesto y pacing del mes por campaña; lo morado se edita aquí.
            Route::get('/daily', [DailyController::class, 'index'])->name('daily');
            // Control de gasto (2026-11-18): alertas y variaciones del día por campaña.
            // En vivo (2026-11-26): campaña → conjunto → anuncio desde la API de Meta y TikTok.
            Route::get('/en-vivo', [EnVivoController::class, 'index'])->name('en-vivo');
            Route::post('/en-vivo/actualizar', [EnVivoController::class, 'actualizar'])->middleware('throttle:4,1')->name('en-vivo.actualizar');
            Route::get('/control-gasto', [ControlGastoController::class, 'index'])->name('control-gasto');
            Route::post('/control-gasto/revisar', [ControlGastoController::class, 'revisar'])->name('control-gasto.revisar');
            Route::post('/control-gasto/equipo', [ControlGastoController::class, 'equipo'])->name('control-gasto.equipo');
            Route::delete('/control-gasto/equipo/{nombre}', [ControlGastoController::class, 'quitarEquipo'])->whereNumber('nombre')->name('control-gasto.equipo.quitar');
            // Historial de cambios (2026-11-17): la auditoría del país en frases.
            Route::get('/historial', [HistorialController::class, 'index'])->name('historial');
            // Optimizaciones (2026-11-18): la bitácora de lo que se hace en las plataformas.
            Route::post('/timeline/eventos', [TimelineController::class, 'store'])->name('timeline.store');
            Route::put('/timeline/eventos/{evento}', [TimelineController::class, 'update'])->whereNumber('evento')->name('timeline.update');
            Route::delete('/timeline/eventos/{evento}', [TimelineController::class, 'destroy'])->whereNumber('evento')->name('timeline.destroy');
            Route::post('/timeline/eventos/{evento}/confirmar', [TimelineController::class, 'confirmar'])->whereNumber('evento')->name('timeline.confirmar');
            Route::post('/timeline/eventos/{evento}/descartar', [TimelineController::class, 'descartar'])->whereNumber('evento')->name('timeline.descartar');
            Route::post('/timeline/feriados', [TimelineController::class, 'feriados'])->middleware('throttle:6,1')->name('timeline.feriados');
            Route::get('/optimizaciones', [OptimizacionesController::class, 'index'])->name('optimizaciones');
            Route::post('/optimizaciones', [OptimizacionesController::class, 'store'])->name('optimizaciones.store');
            Route::post('/optimizaciones/importar', [OptimizacionesController::class, 'importar'])->name('optimizaciones.importar');
            Route::post('/optimizaciones/sincronizar', [OptimizacionesController::class, 'sincronizar'])->middleware('throttle:6,1')->name('optimizaciones.sincronizar');
            Route::patch('/optimizaciones/{optimizacion}', [OptimizacionesController::class, 'update'])->whereNumber('optimizacion')->name('optimizaciones.update');
            Route::delete('/optimizaciones/{optimizacion}', [OptimizacionesController::class, 'destroy'])->whereNumber('optimizacion')->name('optimizaciones.destroy');
            Route::post('/control-gasto/excluir', [ControlGastoController::class, 'excluir'])->name('control-gasto.excluir');
            Route::post('/control-gasto/restaurar/{movimiento}', [ControlGastoController::class, 'restaurar'])->whereNumber('movimiento')->name('control-gasto.restaurar');
            Route::post('/daily/{mes}/iniciar', [DailyController::class, 'iniciar'])->name('daily.iniciar');
            Route::patch('/daily/{mes}/plan', [DailyController::class, 'plan'])->name('daily.plan');
            Route::post('/daily/{mes}/campanias', [DailyController::class, 'agregar'])->name('daily.agregar');
            Route::patch('/daily/campanias/{campania}', [DailyController::class, 'editar'])->whereNumber('campania')->name('daily.editar');
            Route::delete('/daily/campanias/{campania}', [DailyController::class, 'quitar'])->whereNumber('campania')->name('daily.quitar');
            // Fuentes (2026-11-13): venta real → canales, con inversión y eficiencia.
            Route::get('/fuentes', [FuentesController::class, 'index'])->name('fuentes');
            Route::post('/fuentes/venta-real', [FuentesController::class, 'guardarVentaReal'])->name('fuentes.venta-real');
            // Funnel (2026-11-17): eventos de la app etapa por etapa, desde AF data.
            Route::get('/funnel', [FunnelController::class, 'index'])->name('funnel');
            // Channel (2026-11-17): canales año contra año, todos los países.
            Route::get('/channel', [ChannelController::class, 'index'])->name('channel');
            // SO (2026-11-18): métricas por sistema operativo (so.2026 / ✅SO).
            Route::get('/so', [SistemaOperativoController::class, 'index'])->name('so');
            // Weekly (2026-11-18): weekly.fer, solo Ecuador y Panamá.
            Route::get('/weekly', [WeeklyController::class, 'index'])->name('weekly');
            Route::patch('/weekly/tipo', [WeeklyController::class, 'tipo'])->name('weekly.tipo');

            Route::get('/ajustes/nombres', [GestionNombresController::class, 'index'])->name('gestion-nombres');
            // Cola "Sin creativo" (Spark Ads y demás): asignar crea una regla
            // en el catálogo de la cuenta (ver SinCreativoController).
            Route::get('/ajustes/sin-creativo', [SinCreativoController::class, 'index'])->name('sin-creativo');
            Route::post('/ajustes/sin-creativo', [SinCreativoController::class, 'asignar'])->name('sin-creativo.asignar');
            Route::post('/creativos/{creativo}/nombre', [GestionNombresController::class, 'store'])
                ->name('creativos.nombre.store');

            Route::get('/importar', [ImportarDatosController::class, 'show'])->name('importar-datos');
            Route::post('/importar/previsualizar', [ImportarDatosController::class, 'previsualizar'])->name('importar-datos.previsualizar');
            Route::post('/importar', [ImportarDatosController::class, 'importar'])->name('importar-datos.importar');
            Route::get('/importar/estado/{id}', [ImportarDatosController::class, 'estadoImportacion'])->name('importar-datos.estado');
            Route::post('/importar/{id}/reintentar', [ImportarDatosController::class, 'reintentar'])->whereNumber('id')->name('importar-datos.reintentar');
            Route::post('/importar/api', [ImportarDatosController::class, 'importarApi'])->name('importar-datos.importar-api');
            Route::get('/importar/resumen', [ImportarDatosController::class, 'resumenPorArte'])->name('importar-datos.resumen');

            // Datos por mes (2026-10-05) -- ver/descargar es EPA, eliminar
            // un mes es solo superadmin.
            Route::get('/importar/mensual', [DatosMensualesController::class, 'index'])->name('importar-datos.mensual');
            // Reporte del mes en Excel/PDF con imágenes (2026-10-07).
            Route::get('/importar/mensual/{mes}/exportar', [DatosMensualesController::class, 'exportar'])->name('importar-datos.mensual.exportar');
            // PDF de la comparación por grupos de Inteligencia (2026-11-17).
            Route::get('/inteligencia/grupos/pdf', [InteligenciaController::class, 'gruposPdf'])->name('inteligencia.grupos.pdf');
            // Imágenes/videos en background (2026-10-07) -- avance de una
            // tarea y "Recuperar imágenes" de un mes.
            Route::get('/medios/tareas/{tarea}', [TareaMediosController::class, 'show'])->name('medios.tareas.show');
            Route::post('/importar/mensual/{mes}/recuperar-imagenes', [TareaMediosController::class, 'recuperarImagenes'])->name('importar-datos.mensual.recuperar-imagenes');
            Route::delete('/importar/mensual/{mes}', [DatosMensualesController::class, 'destroy'])
                ->middleware('can:eliminar-mes-importado')
                ->name('importar-datos.mensual.destroy');

            Route::get('/ajustes', [AjustesController::class, 'index'])->name('ajustes');
            Route::post('/ajustes/appsflyer-apps', [AjustesController::class, 'storeAppsflyerApp'])->name('ajustes.appsflyer-apps.store');

            // Cuentas publicitarias (2026-10-05) -- ver la lista es EPA,
            // agregar/editar es solo superadmin.
            Route::middleware('can:gestionar-cuentas-publicitarias')->group(function () {
                Route::post('/ajustes/cuentas-publicitarias', [AjustesController::class, 'storeCuentaPublicitaria'])
                    ->name('ajustes.cuentas-publicitarias.store');
                Route::patch('/ajustes/cuentas-publicitarias/{cuentaPublicitaria}', [AjustesController::class, 'updateCuentaPublicitaria'])
                    ->name('ajustes.cuentas-publicitarias.update');
                Route::post('/ajustes/tipos-cambio', [AjustesController::class, 'storeTipoCambio'])->name('ajustes.tipos-cambio.store');
                Route::delete('/ajustes/tipos-cambio/{tipoCambio}', [AjustesController::class, 'destroyTipoCambio'])->name('ajustes.tipos-cambio.destroy');
            });
        });
    });

    // Transversal a países -- no lleva 'acceso-pais'. Ver la lista e
    // invitar clientes es más estricto que el resto de /usuarios (pedido
    // explícito 2026-09-24: junior/senior no pueden ni ver ni invitar,
    // ver Gate 'ver-usuarios'); el resto sigue la jerarquía completa (ver
    // User::puedeGestionarA()) o restricciones más estrictas puntuales
    // (desactivar, aprobar invitaciones) -- ver UsuariosController.
    // Cuentas (multi-cuenta, 2026-11-04) -- cualquier persona de EPA da de
    // alta y edita; desactivar/reactivar es director/superadmin. El
    // parámetro {cuenta} fija además la cuenta actual (ResolverCuentaActual),
    // así las conexiones que se crean al editar nacen en esa cuenta.
    // Logo de la cuenta: lo ve quien tiene la cuenta (también un cliente,
    // en el nav) o EPA; subirlo y quitarlo es EPA (ver LogoCuentaController).
    Route::get('/cuentas/{cuenta}/logo', [LogoCuentaController::class, 'show'])->name('cuentas.logo');

    Route::middleware('can:epa')->group(function () {
        Route::post('/cuentas/{cuenta}/logo', [LogoCuentaController::class, 'store'])->name('cuentas.logo.store');
        Route::delete('/cuentas/{cuenta}/logo', [LogoCuentaController::class, 'destroy'])->name('cuentas.logo.destroy');
        Route::get('/cuentas', [CuentasController::class, 'index'])->name('cuentas.index');
        Route::get('/cuentas/nueva', [CuentasController::class, 'create'])->name('cuentas.create');
        Route::post('/cuentas', [CuentasController::class, 'store'])->name('cuentas.store');
        // Nomenclatura: proponer llama a la IA (con tope por minuto), probar no.
        Route::post('/cuentas/nomenclatura/proponer', [CuentasController::class, 'proponerNomenclatura'])
            ->middleware('throttle:10,1')->name('cuentas.nomenclatura.proponer');
        Route::post('/cuentas/nomenclatura/probar', [CuentasController::class, 'probarNomenclatura'])->name('cuentas.nomenclatura.probar');
        Route::post('/cuentas/nomenclatura/desde-formula', [CuentasController::class, 'nomenclaturaDesdeFormula'])->name('cuentas.nomenclatura.desde-formula');
        Route::post('/cuentas/fuentes/bigquery/probar', [CuentasController::class, 'probarBigQuery'])->middleware('throttle:20,1')->name('cuentas.bigquery.probar');
        Route::get('/cuentas/{cuenta}/editar', [CuentasController::class, 'edit'])->name('cuentas.edit');
        Route::put('/cuentas/{cuenta}', [CuentasController::class, 'update'])->name('cuentas.update');

        Route::middleware('can:desactivar-cuentas')->group(function () {
            Route::post('/cuentas/{cuenta}/desactivar', [CuentasController::class, 'desactivar'])->name('cuentas.desactivar');
            Route::post('/cuentas/{cuenta}/reactivar', [CuentasController::class, 'reactivar'])->name('cuentas.reactivar');
        });
    });

    Route::middleware('can:ver-usuarios')->group(function () {
        Route::get('/usuarios', [UsuariosController::class, 'index'])->name('usuarios.index');
        Route::get('/usuarios/presencia', [UsuariosController::class, 'presencia'])->name('usuarios.presencia');
        Route::post('/usuarios', [UsuariosController::class, 'store'])->name('usuarios.store');
    });

    Route::middleware('can:epa')->group(function () {
        Route::middleware('can:desactivar-usuarios')->group(function () {
            Route::delete('/usuarios/{usuario}', [UsuariosController::class, 'destroy'])->name('usuarios.destroy');

            // Inverso de desactivar -- mismo Gate (director/superadmin),
            // pedido explícito 2026-09-24.
            Route::post('/usuarios/{usuario}/reactivar', [UsuariosController::class, 'reactivar'])->name('usuarios.reactivar');
        });

        Route::middleware('can:eliminar-usuarios')->group(function () {
            Route::delete('/usuarios/{usuario}/eliminar', [UsuariosController::class, 'eliminar'])->name('usuarios.eliminar');
        });

        Route::middleware('can:gestionar-usuarios,usuario')->group(function () {
            Route::patch('/usuarios/{usuario}', [UsuariosController::class, 'actualizarRolYPaises'])->name('usuarios.actualizar');
        });

        Route::middleware('can:aprobar-invitaciones')->group(function () {
            Route::post('/usuarios/{usuario}/aprobar', [UsuariosController::class, 'aprobar'])->name('usuarios.aprobar');

            // "TOTP perdido" (auth-prompt.md Fase 3) -- sin autoservicio,
            // mismo Gate que aprobar invitaciones.
            Route::post('/usuarios/{usuario}/resetear-totp', [UsuariosController::class, 'resetearTotp'])->name('usuarios.resetear-totp');

            // "Olvidé mi contraseña" sin SMTP real (pedido explícito
            // 2026-09-24) -- mismo Gate, mismo patrón que resetear-totp.
            Route::post('/usuarios/{usuario}/resetear-password', [UsuariosController::class, 'resetearPassword'])->name('usuarios.resetear-password');

            // Cliente que quedó en metodo_auth=google -> contraseña + TOTP
            // (pedido explícito 2026-10-21), mismo Gate y mismo link.
            Route::post('/usuarios/{usuario}/activar-password', [UsuariosController::class, 'activarPassword'])->name('usuarios.activar-password');
        });
    });

    // "Editar perfil" del nav: cada quien el suyo (ver PerfilController).
    Route::patch('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    // Presencia (2026-11-11): cada pestaña avisa mientras alguien la usa.
    Route::post('/perfil/actividad', [PerfilController::class, 'actividad'])->name('perfil.actividad');
    Route::post('/perfil/foto', [PerfilController::class, 'subirFoto'])->name('perfil.foto.store');
    Route::delete('/perfil/foto', [PerfilController::class, 'quitarFoto'])->name('perfil.foto.destroy');
    Route::get('/perfil/dispositivos', [PerfilController::class, 'dispositivos'])->name('perfil.dispositivos');
    Route::delete('/perfil/dispositivos/{id?}', [PerfilController::class, 'quitarDispositivos'])->whereNumber('id')->name('perfil.dispositivos.destroy');
    Route::get('/usuarios/{usuario}/foto', [PerfilController::class, 'foto'])->name('usuarios.foto');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
