<?php

namespace App\Services\Asistente;

use App\Models\Cuenta;
use App\Models\Pais;
use App\Models\User;
use App\Support\CuentaActual;

/**
 * Quién pregunta y qué puede ver (2026-12-04). Lo arma el servidor a partir
 * de la sesión -- la IA nunca decide permisos: cada consulta pasa por acá.
 *
 * Países permitidos = los del usuario ∩ los de la cuenta actual (lo mismo
 * que exige EnsureAccesoPais para abrir una pestaña).
 */
final class ContextoAsistente
{
    /**
     * @param  array<string, array{id: int, codigo: string, nombre: string}>  $paises  slug => país
     */
    public function __construct(
        public readonly User $usuario,
        public readonly Cuenta $cuenta,
        public readonly string $paisActual,
        public readonly array $paises,
        public readonly ?string $vista = null,
        public readonly ?string $mes = null,
    ) {}

    public static function armar(User $usuario, string $paisActual, ?string $vista = null, ?string $mes = null): self
    {
        $cuenta = Cuenta::findOrFail(CuentaActual::id());
        $codigosUsuario = $usuario->paises()->pluck('codigo')->all();
        $codigosCuenta = $cuenta->paises()->pluck('codigo')->all();
        $porCodigo = Pais::whereIn('codigo', array_intersect($codigosUsuario, $codigosCuenta))->get()->keyBy('codigo');

        $paises = [];
        foreach (config('paises') as $slug => $config) {
            if ($p = $porCodigo->get($config['codigo'])) {
                $paises[$slug] = ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $config['nombre']];
            }
        }

        return new self($usuario, $cuenta, $paisActual, $paises, $vista, $mes);
    }

    public function esEpa(): bool
    {
        return $this->usuario->esEpa();
    }

    /**
     * El país pedido (slug, código o nombre), o el actual si no se pidió.
     *
     * @return array{slug: string, id: int, codigo: string, nombre: string}
     *
     * @throws ConsultaNoPermitida
     */
    public function pais(?string $pedido): array
    {
        $pedido = trim((string) $pedido);
        if ($pedido === '') {
            $pedido = $this->paisActual;
        }
        $normal = mb_strtolower($pedido);
        foreach ($this->paises as $slug => $p) {
            if ($normal === $slug || $normal === mb_strtolower($p['codigo']) || $normal === mb_strtolower($p['nombre'])) {
                return ['slug' => $slug, ...$p];
            }
        }

        throw new ConsultaNoPermitida("No tienes acceso a \"{$pedido}\" en {$this->cuenta->nombre}. Países disponibles: ".implode(', ', array_column($this->paises, 'nombre')).'.');
    }
}
