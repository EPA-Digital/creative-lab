<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceso del MCP de medios a la API de solo lectura: header
 * "Authorization: Bearer <token>". El token sale de Secret Manager
 * (ZxDashboardMcpMediosToken → MCP_MEDIOS_TOKEN); si no está configurado,
 * no entra nadie.
 */
class TokenMcpMedios
{
    public function handle(Request $request, Closure $next): Response
    {
        $esperado = (string) config('services.mcp_medios.token');
        $recibido = (string) $request->bearerToken();

        if ($esperado === '' || $recibido === '' || ! hash_equals($esperado, $recibido)) {
            return response()->json(['error' => 'No autorizado.'], 401);
        }

        return $next($request);
    }
}
