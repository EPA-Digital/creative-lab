<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tipos de cambio (tipos_cambio), de solo lectura, para el MCP de medios:
 * todas las tasas con su vigencia; `moneda` filtra (ej. MXN). Globales, no
 * por cuenta.
 */
class TiposCambioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'moneda' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
        ]);

        $consulta = DB::table('tipos_cambio as t')
            ->leftJoin('users as u', 'u.id', '=', 't.actualizado_por')
            ->select('t.moneda', 't.vigente_desde', 't.por_usd', 'u.name as actualizado_por', 't.actualizado_en')
            ->orderBy('t.moneda')->orderBy('t.vigente_desde');

        if (isset($datos['moneda'])) {
            $consulta->where('t.moneda', strtoupper($datos['moneda']));
        }

        return response()->json([
            'datos' => $consulta->get()->map(fn ($t) => [
                'moneda' => $t->moneda,
                'vigente_desde' => substr((string) $t->vigente_desde, 0, 10),
                // Unidades de la moneda por 1 USD.
                'por_usd' => (float) $t->por_usd,
                'actualizado_por' => $t->actualizado_por,
                'actualizado_en' => $t->actualizado_en ? Carbon::parse($t->actualizado_en)->utc()->toIso8601String() : null,
            ])->values(),
        ]);
    }
}
