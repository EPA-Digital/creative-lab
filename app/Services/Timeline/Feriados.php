<?php

namespace App\Services\Timeline;

use App\Models\TimelineEvento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Feriados oficiales para el Timeline (2026-12-07): de date.nager.at, sin
 * llave. Entran como sugeridos: nada se publica hasta que alguien de EPA lo
 * confirma. Días seguidos con el mismo nombre (Carnaval 16 y 17) quedan en
 * un solo evento. Reimportar no duplica. Si la API falla, no rompe nada.
 */
class Feriados
{
    /**
     * Trae e inserta los feriados de un país en la cuenta actual.
     *
     * @return array{nuevos: int, error: ?string}
     */
    public function traer(int $paisId, string $codigo, int $anio): array
    {
        try {
            $respuesta = Http::timeout(15)->acceptJson()
                ->get(str_replace(['{anio}', '{codigo}'], [$anio, $codigo], config('timeline.feriados_url')));
            if (! $respuesta->successful()) {
                throw new \RuntimeException("respondió {$respuesta->status()}");
            }
            $lista = $respuesta->json();
        } catch (Throwable $e) {
            Log::warning('Timeline: no se pudieron traer los feriados', ['codigo' => $codigo, 'anio' => $anio, 'error' => $e->getMessage()]);

            return ['nuevos' => 0, 'error' => 'No se pudieron traer los feriados. Intenta más tarde.'];
        }

        $nuevos = 0;
        foreach (self::agrupar(is_array($lista) ? $lista : []) as $f) {
            $evento = TimelineEvento::withTrashed()->firstOrCreate(
                ['pais_id' => $paisId, 'origen' => 'feriados', 'desde' => $f['desde'], 'titulo' => $f['titulo']],
                ['hasta' => $f['hasta'], 'categoria' => 'feriado', 'impacto' => 'sin', 'estado' => 'sugerido', 'visible_cliente' => true],
            );
            $nuevos += $evento->wasRecentlyCreated ? 1 : 0;
        }

        return ['nuevos' => $nuevos, 'error' => null];
    }

    /**
     * Solo nacionales; días consecutivos con el mismo nombre se juntan.
     *
     * @param  list<array<string, mixed>>  $lista
     * @return list<array{desde: string, hasta: string, titulo: string}>
     */
    public static function agrupar(array $lista): array
    {
        $salida = [];
        $nacionales = array_filter($lista, fn ($f) => ($f['global'] ?? true) && isset($f['date']));
        usort($nacionales, fn ($a, $b) => strcmp($a['date'], $b['date']));
        foreach ($nacionales as $f) {
            $titulo = mb_substr(trim((string) ($f['localName'] ?? $f['name'] ?? 'Feriado')), 0, 160);
            $ultimo = array_key_last($salida);
            if ($ultimo !== null && $salida[$ultimo]['titulo'] === $titulo
                && date('Y-m-d', strtotime($salida[$ultimo]['hasta'].' +1 day')) === $f['date']) {
                $salida[$ultimo]['hasta'] = $f['date'];

                continue;
            }
            $salida[] = ['desde' => $f['date'], 'hasta' => $f['date'], 'titulo' => $titulo];
        }

        return $salida;
    }
}
