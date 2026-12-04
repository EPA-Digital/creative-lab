<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Asistente\ClienteChat;
use App\Services\Asistente\ClienteChatConRespaldo;
use App\Services\Asistente\ClienteChatSinIa;
use App\Services\Ingesta\BigQueryClient;
use App\Support\CuentaActual;
use Google\Cloud\Storage\StorageClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use League\Flysystem\Filesystem;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;
use League\Flysystem\GoogleCloudStorage\UniformBucketLevelAccessVisibility;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // BigQuery con las credenciales por defecto (ver BigQueryClient);
        // los tests lo reemplazan con un token fijo.
        $this->app->bind(BigQueryClient::class, fn () => BigQueryClient::fromConfig());
        // Asistente: con ANTHROPIC_API_KEY responde Claude; sin ella, el modo
        // básico (reglas + plantillas con los mismos datos). Los tests lo
        // reemplazan con uno falso.
        // Con llave, Claude con respaldo en el modo básico si falla.
        $this->app->bind(ClienteChat::class, fn ($app) => config('services.anthropic.api_key')
            ? $app->make(ClienteChatConRespaldo::class)
            : $app->make(ClienteChatSinIa::class));
        // league/flysystem-google-cloud-storage no trae auto-registro de
        // Laravel -- disco 'gcs' (ver config/filesystems.php), usado por
        // ImagenCacheService. Autentica vía Application Default Credentials
        // (StorageClient sin key file explícito) -- en Cloud Run eso es la
        // service account de runtime del servicio, ya con los permisos
        // sobre el bucket.
        //
        // UniformBucketLevelAccessVisibility (no el PortableVisibilityHandler
        // default del paquete) -- el bucket tiene uniform bucket-level access
        // (acceso público vía IAM a nivel bucket, no ACLs por objeto, ver
        // epa-safe-vibe/epa-deploy). El handler default intenta setear un ACL
        // legacy en cada write y GCS lo rechaza con 400 "Cannot insert legacy
        // ACL for an object when uniform bucket-level access is enabled" --
        // confirmado en un smoke test real contra el bucket
        // zx-dashboard-creative-images (2026-09-23).
        Storage::extend('gcs', function ($app, array $config) {
            $client = new StorageClient(array_filter(['projectId' => $config['project_id'] ?? null]));
            $bucket = $client->bucket($config['bucket']);
            $adapter = new GoogleCloudStorageAdapter(
                $bucket,
                $config['path_prefix'] ?? '',
                new UniformBucketLevelAccessVisibility,
            );

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Asistente (2026-12-04): cada pregunta llama a la IA (cuesta), así
        // que se limita por persona. Por minuto y por día.
        RateLimiter::for('asistente', fn (Request $request) => [
            Limit::perMinute(10)->by('asistente-min:'.$request->user()?->id)->response(fn () => response()->json(['message' => 'Hiciste muchas preguntas seguidas. Espera un minuto y vuelve a intentar.'], 429)),
            Limit::perDay(200)->by('asistente-dia:'.$request->user()?->id)->response(fn () => response()->json(['message' => 'Llegaste al límite de preguntas de hoy. Mañana puedes seguir.'], 429)),
        ]);

        // Multi-cuenta: los comandos propios sin cuenta explícita y los jobs
        // encolados antes del cambio corren en TaDa (todo lo que existía era
        // de TaDa). Los jobs nuevos heredan la cuenta solos (Context) y los
        // programados (importar:appsflyer-api, meta:sincronizar-estado-ads)
        // recorren cada cuenta activa con CuentaActual::usar.
        Event::listen(CommandStarting::class, function (CommandStarting $evento) {
            if (in_array(strtok((string) $evento->command, ':'), ['importar', 'meta', 'reparar'], true) && ! CuentaActual::hay()) {
                CuentaActual::tadaPorDefecto();
            }
        });
        Queue::before(function () {
            if (! CuentaActual::hay()) {
                CuentaActual::tadaPorDefecto();
            }
        });

        // Política única de contraseñas (auth-prompt.md Fase 3) -- solo
        // aplica a metodo_auth=password, un @epa.digital nunca setea una
        // acá (entra por Google). Rules\Password::defaults() la toma
        // automáticamente en cualquier validación que use Password::
        // defaults() (reset de contraseña, ver NewPasswordController).
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->uncompromised());

        // URLs de assets relativas ("/build/assets/x.js") en vez de absolutas
        // con dominio completo -- ya no hace falta para el proxy (el
        // servicio pasa a ser público con --allow-unauthenticated, Laravel
        // protege todas las rutas -- ver auth-prompt.md), pero se mantiene
        // igual: sirve también contra un dominio custom o detrás de un CDN
        // sin tener que fijar APP_URL. Vite (esta versión de Laravel) no
        // trae Vite::useRelativeUrls() -- se logra lo mismo con el
        // resolver de paths.
        Vite::createAssetPathsUsing(fn (string $path, ?bool $secure = null) => '/'.ltrim($path, '/'));

        // Rutas de escritura (importar, evaluar IA, ajustes, invitar
        // usuarios) -- ver routes/web.php ->middleware('can:epa'). Un
        // 'cliente' (correo/contraseña, solo lectura) nunca pasa esto.
        Gate::define('epa', fn (User $user) => $user->esEpa());

        // Desactivar/reactivar una cuenta del dashboard -- mismo nivel que
        // desactivar usuarios (director/superadmin).
        Gate::define('desactivar-cuentas', fn (User $user) => $user->puedeDesactivarUsuarios());

        // Editar rol/países de OTRO usuario -- jerarquía completa (ver
        // User::puedeGestionarA()): gerente administra senior/junior/
        // cliente, senior administra junior/cliente, etc. Nunca del mismo
        // nivel ni hacia arriba. Otorgar 'director'/'superadmin' en sí es
        // más estricto todavía -- ver UsuariosController::ROLES_SOLO_
        // SUPERADMIN. can:gestionar-usuarios,usuario en la ruta pasa el
        // {usuario} del route model binding como $objetivo acá.
        Gate::define('gestionar-usuarios', fn (User $user, User $objetivo) => $user->puedeGestionarA($objetivo));

        // Desactivar es más estricto que la jerarquía general -- solo
        // director/superadmin (pedido explícito 2026-09-23), un gerente
        // no desactiva ni a su propio junior.
        Gate::define('desactivar-usuarios', fn (User $user) => $user->puedeDesactivarUsuarios());

        // Borrar la fila de verdad (no solo desactivar) -- exclusivo de
        // superadmin (pedido explícito 2026-09-24).
        Gate::define('eliminar-usuarios', fn (User $user) => $user->puedeEliminarUsuarios());

        // Aprobar una invitación que un junior/senior propuso con países --
        // gerente/director/superadmin (ver User::puedeAprobarInvitaciones()
        // y UsuariosController::store()/aprobar()).
        Gate::define('aprobar-invitaciones', fn (User $user) => $user->puedeAprobarInvitaciones());

        // Ver /usuarios e invitar clientes -- gerente/director/superadmin
        // (pedido explícito 2026-09-24: junior/senior ya no pueden ni ver
        // la lista ni invitar). Más estricto que el Gate 'epa' general de
        // arriba, que sigue abierto a cualquier rol EPA para el resto de
        // /usuarios (editar rol/países según jerarquía, desactivar, etc.)
        // -- ver routes/web.php.
        Gate::define('ver-usuarios', fn (User $user) => $user->puedeVerUsuarios());

        // Importar meses de más de 2 meses atrás -- solo superadmin (ver
        // User::puedeImportarMesHistorico() e ImportarDatosController).
        Gate::define('importar-mes-historico', fn (User $user) => $user->puedeImportarMesHistorico());

        // Cuentas publicitarias por país -- solo superadmin (ver
        // User::puedeGestionarCuentasPublicitarias() y AjustesController).
        Gate::define('gestionar-cuentas-publicitarias', fn (User $user) => $user->puedeGestionarCuentasPublicitarias());

        // Eliminar la data importada de un mes -- solo superadmin (ver
        // User::puedeEliminarMesImportado() y DatosMensualesController).
        Gate::define('eliminar-mes-importado', fn (User $user) => $user->puedeEliminarMesImportado());
    }
}
