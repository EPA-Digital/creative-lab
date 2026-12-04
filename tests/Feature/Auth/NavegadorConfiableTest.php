<?php

use App\Models\User;
use App\Services\DispositivosConfiables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;

/**
 * "Confiar en este navegador" por 30 días (2026-12-04): después de poner el
 * código una vez, en ese navegador solo se pide la contraseña (o Google).
 */
uses(RefreshDatabase::class);

const CLAVE_NAVEGADOR = 'ContraseñaSegura2026';

function usuarioConDosPasos(array $extra = []): User
{
    return User::factory()->create([
        'rol' => 'cliente',
        'metodo_auth' => User::METODO_PASSWORD,
        'password' => CLAVE_NAVEGADOR,
        'activo' => true,
        'totp_secret' => app(Google2FA::class)->generateSecretKey(),
        'totp_confirmed_at' => now()->subDay(),
        ...$extra,
    ]);
}

/** Login completo con código; devuelve el valor de la cookie de confianza (si se pidió). */
function entrarConCodigo(User $u, bool $confiar): ?string
{
    test()->post('/login', ['email' => $u->email, 'password' => CLAVE_NAVEGADOR])->assertRedirect(route('2fa.verificar'));
    $r = test()->post('/2fa/verificar', ['codigo' => app(Google2FA::class)->getCurrentOtp($u->fresh()->totp_secret), 'confiar' => $confiar]);
    test()->assertAuthenticatedAs($u->fresh());
    test()->post('/logout');

    return $r->getCookie(DispositivosConfiables::COOKIE)?->getValue();
}

it('con un navegador de confianza ya no pide el código, solo la contraseña', function () {
    $u = usuarioConDosPasos();
    $cookie = entrarConCodigo($u, true);
    expect($cookie)->not->toBeNull();

    $this->post('/login', ['email' => $u->email, 'password' => CLAVE_NAVEGADOR])->assertRedirect(route('2fa.verificar'));
    $this->withCookie(DispositivosConfiables::COOKIE, $cookie)->get('/2fa/verificar')
        ->assertRedirect(route('landing', absolute: false));

    $this->assertAuthenticatedAs($u->fresh());
});

it('sin marcar la casilla sigue pidiendo el código', function () {
    $u = usuarioConDosPasos();
    expect(entrarConCodigo($u, false))->toBeNull();

    $this->post('/login', ['email' => $u->email, 'password' => CLAVE_NAVEGADOR]);
    $this->get('/2fa/verificar')->assertInertia(fn ($p) => $p->component('Auth/VerificarTotp')->where('diasConfianza', 30));
    $this->assertGuest();
});

it('deja de valer si cambia la contraseña, si vence o si es de otra persona', function () {
    $u = usuarioConDosPasos();
    $cookie = entrarConCodigo($u, true);
    $pideCodigo = function (User $quien) use ($cookie) {
        $this->post('/login', ['email' => $quien->email, 'password' => CLAVE_NAVEGADOR]);
        $this->withCookie(DispositivosConfiables::COOKIE, $cookie)->get('/2fa/verificar')->assertInertia(fn ($p) => $p->component('Auth/VerificarTotp'));
        $this->assertGuest();
    };

    // Otra persona con la cookie de este navegador.
    $pideCodigo(usuarioConDosPasos());

    // Vence a los 30 días.
    $this->travel(31)->days();
    $pideCodigo($u);
    $this->travelBack();

    // Cambio de contraseña (misma contraseña nueva para poder entrar: cambia el hash).
    // El mismo código de 2FA no se acepta dos veces: se limpia el último usado.
    $u->forceFill(['totp_last_timestep' => null])->save();
    $cookie = entrarConCodigo($u, true);
    $u->update(['password' => CLAVE_NAVEGADOR]);
    $pideCodigo($u);
});

it('se ven y se quitan desde el perfil', function () {
    $u = usuarioConDosPasos();
    $cookie = entrarConCodigo($u, true);

    $this->actingAs($u)->withCredentials()->withCookie(DispositivosConfiables::COOKIE, $cookie)->getJson('/perfil/dispositivos')
        ->assertJsonCount(1, 'dispositivos')->assertJsonPath('dispositivos.0.actual', true);
    $this->actingAs($u)->deleteJson('/perfil/dispositivos')->assertJsonPath('quitados', 1);
    $this->post('/logout');

    $this->post('/login', ['email' => $u->email, 'password' => CLAVE_NAVEGADOR]);
    $this->withCookie(DispositivosConfiables::COOKIE, $cookie)->get('/2fa/verificar')->assertInertia(fn ($p) => $p->component('Auth/VerificarTotp'));
});
