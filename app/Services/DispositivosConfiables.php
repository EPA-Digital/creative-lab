<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Confiar en este navegador" por 30 días (2026-12-04, pedido explícito).
 *
 * - La cookie (cifrada por Laravel, httpOnly, segura en producción) lleva
 *   "id|token"; en la base solo queda el hash del token.
 * - Cada registro guarda una huella de la contraseña y del 2FA del usuario:
 *   si cambia cualquiera de los dos (cambio de contraseña, reinicio del 2FA
 *   desde Usuarios), ese navegador deja de ser de confianza solo.
 * - La persona puede quitarlos desde Editar perfil.
 */
class DispositivosConfiables
{
    public const COOKIE = 'tada_navegador_confiable';

    public const DIAS = 30;

    private const MAXIMO_POR_USUARIO = 10;

    public function confiar(User $usuario, Request $request): void
    {
        $token = Str::random(64);
        $id = DB::table('dispositivos_confiables')->insertGetId([
            'user_id' => $usuario->id,
            'token_hash' => hash('sha256', $token),
            'huella' => $this->huella($usuario),
            'nombre' => $this->nombreNavegador((string) $request->userAgent()),
            'ip' => $request->ip(),
            'creado_en' => now(),
            'ultimo_uso_en' => now(),
            'expira_en' => now()->addDays(self::DIAS),
        ]);

        // Solo los más recientes.
        $sobran = DB::table('dispositivos_confiables')->where('user_id', $usuario->id)
            ->orderByDesc('id')->skip(self::MAXIMO_POR_USUARIO)->take(PHP_INT_MAX)->pluck('id');
        DB::table('dispositivos_confiables')->whereIn('id', $sobran)->delete();

        Cookie::queue(self::COOKIE, "{$id}|{$token}", self::DIAS * 24 * 60);
    }

    /** ¿Este navegador es de confianza para este usuario? Si lo es, registra el uso. */
    public function esConfiable(User $usuario, Request $request): bool
    {
        $valor = (string) $request->cookie(self::COOKIE);
        if (! str_contains($valor, '|')) {
            return false;
        }
        [$id, $token] = explode('|', $valor, 2);

        $fila = DB::table('dispositivos_confiables')->where('id', (int) $id)->where('user_id', $usuario->id)->first();
        $valido = $fila
            && hash_equals($fila->token_hash, hash('sha256', $token))
            && now()->lt($fila->expira_en)
            && hash_equals($fila->huella, $this->huella($usuario))
            && $usuario->totp_confirmed_at !== null;

        if (! $valido) {
            Cookie::queue(Cookie::forget(self::COOKIE));

            return false;
        }

        DB::table('dispositivos_confiables')->where('id', $fila->id)->update(['ultimo_uso_en' => now(), 'ip' => $request->ip()]);

        return true;
    }

    /** @return list<array{id: int, nombre: string, ultimoUso: ?string, expira: string, actual: bool}> */
    public function listar(User $usuario, Request $request): array
    {
        $actual = (int) explode('|', (string) $request->cookie(self::COOKIE))[0];

        return DB::table('dispositivos_confiables')->where('user_id', $usuario->id)->where('expira_en', '>', now())
            ->orderByDesc('ultimo_uso_en')->get()
            ->map(fn ($f) => [
                'id' => (int) $f->id,
                'nombre' => $f->nombre,
                'ultimoUso' => $f->ultimo_uso_en ? now()->parse($f->ultimo_uso_en)->toIso8601String() : null,
                'expira' => now()->parse($f->expira_en)->toIso8601String(),
                'actual' => (int) $f->id === $actual,
            ])->all();
    }

    public function quitar(User $usuario, ?int $id = null): int
    {
        return DB::table('dispositivos_confiables')->where('user_id', $usuario->id)
            ->when($id, fn ($q) => $q->where('id', $id))
            ->delete();
    }

    /** Cambia si cambia la contraseña o se vuelve a configurar el 2FA. */
    private function huella(User $usuario): string
    {
        return hash('sha256', implode('|', [
            $usuario->getAuthPassword() ?? '',
            optional($usuario->totp_confirmed_at)->toIso8601String() ?? '',
        ]));
    }

    private function nombreNavegador(string $agente): string
    {
        $navegador = match (true) {
            str_contains($agente, 'Edg/') => 'Edge',
            str_contains($agente, 'OPR/') => 'Opera',
            str_contains($agente, 'Firefox/') => 'Firefox',
            str_contains($agente, 'Chrome/') => 'Chrome',
            str_contains($agente, 'Safari/') => 'Safari',
            default => 'Navegador',
        };
        $sistema = match (true) {
            str_contains($agente, 'iPhone') => 'iPhone',
            str_contains($agente, 'iPad') => 'iPad',
            str_contains($agente, 'Android') => 'Android',
            str_contains($agente, 'Mac OS X') => 'Mac',
            str_contains($agente, 'Windows') => 'Windows',
            str_contains($agente, 'Linux') => 'Linux',
            default => null,
        };

        return $sistema ? "{$navegador} en {$sistema}" : $navegador;
    }
}
