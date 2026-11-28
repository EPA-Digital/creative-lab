<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cuenta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Venta real capturada en Fuentes (fuentes_venta_real), de solo lectura,
 * para el MCP de medios. La cuenta se pide explícita (slug; TaDa si no se
 * manda) en vez de salir de la sesión.
 */
class VentaRealController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'cuenta' => ['nullable', 'string', 'max:60'],
            'pais' => ['nullable', 'string', 'max:30'],
            'tipo' => ['nullable', 'in:mes,semana'],
            'desde' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}(-\d{2})?$/'],
            'hasta' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}(-\d{2})?$/'],
        ]);

        $cuenta = isset($datos['cuenta'])
            ? Cuenta::where('slug', $datos['cuenta'])->first()
            : Cuenta::tada();
        if (! $cuenta) {
            return response()->json(['error' => 'La cuenta no existe.'], 404);
        }

        $consulta = DB::table('fuentes_venta_real as v')
            ->join('paises as p', 'p.id', '=', 'v.pais_id')
            ->leftJoin('users as u', 'u.id', '=', 'v.capturado_por')
            ->where('v.cuenta_id', $cuenta->id)
            ->select('p.codigo', 'p.nombre as pais', 'v.tipo', 'v.clave', 'v.ordenes', 'v.nc', 'u.name as capturado_por', 'v.actualizado_en')
            ->orderBy('p.codigo')->orderBy('v.tipo')->orderBy('v.clave');

        if (isset($datos['pais'])) {
            // Slug de config/paises.php (ecuador) o código (EC).
            $codigo = config("paises.{$datos['pais']}.codigo") ?? strtoupper($datos['pais']);
            $consulta->where('p.codigo', $codigo);
        }
        if (isset($datos['tipo'])) {
            $consulta->where('v.tipo', $datos['tipo']);
        }
        if (isset($datos['desde'])) {
            $consulta->where('v.clave', '>=', $datos['desde']);
        }
        if (isset($datos['hasta'])) {
            $consulta->where('v.clave', '<=', $datos['hasta']);
        }

        return response()->json([
            'cuenta' => $cuenta->slug,
            'datos' => $consulta->get()->map(fn ($v) => [
                'pais' => $v->pais,
                'pais_codigo' => $v->codigo,
                'tipo' => $v->tipo,
                // Mes: 2026-10. Semana: primer día, 2026-10-26.
                'periodo' => $v->clave,
                'ordenes' => $v->ordenes !== null ? (int) $v->ordenes : null,
                'nc' => $v->nc !== null ? (int) $v->nc : null,
                'capturado_por' => $v->capturado_por,
                'capturado_en' => $v->actualizado_en ? Carbon::parse($v->actualizado_en)->toIso8601String() : null,
            ])->values(),
        ]);
    }
}
