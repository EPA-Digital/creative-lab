<?php

namespace App\Services\Asistente;

use App\Models\Creativo;
use App\Services\ImagenFirmadaService;

/**
 * Creativos que se muestran con su imagen debajo de una respuesta del
 * Asistente (2026-12-04, pedido explícito). Solo los que la respuesta
 * menciona por nombre, de entre los que devolvieron las consultas (que ya
 * respetan los permisos de quien pregunta). Se guardan los IDs y la imagen
 * se firma cada vez que se muestra (las URLs firmadas vencen).
 */
class AdjuntosCreativos
{
    private const MAXIMO = 8;

    /** Métricas que se muestran en la tarjeta (las que traiga la consulta). */
    private const METRICAS = ['gasto', 'nc', 'ordenes', 'cac', 'cpo', 'installs', 'cpi', 'ctr'];

    private const FUNNEL = ['AWA' => 'Awareness', 'CON' => 'Consideration', 'CONS' => 'Consideration', 'CNV' => 'Conversion', 'LOY' => 'Loyalty'];

    public function __construct(private readonly ImagenFirmadaService $imagenes) {}

    /**
     * Creativos (id + arte + sus métricas principales) dentro del
     * resultado de una consulta.
     *
     * @return list<array{id: int, arte: string, metricas?: array<string, float|int>}>
     */
    public static function candidatos(array $salida): array
    {
        $encontrados = [];
        $recorrer = function (array $nodo) use (&$recorrer, &$encontrados) {
            if (isset($nodo['id'], $nodo['arte']) && is_numeric($nodo['id']) && is_string($nodo['arte'])) {
                $metricas = array_filter(
                    array_intersect_key($nodo, array_flip(self::METRICAS)),
                    fn ($v) => is_int($v) || is_float($v),
                );
                $encontrados[] = ['id' => (int) $nodo['id'], 'arte' => $nodo['arte'], 'metricas' => $metricas];
            }
            foreach ($nodo as $hijo) {
                if (is_array($hijo)) {
                    $recorrer($hijo);
                }
            }
        };
        $recorrer($salida);

        return $encontrados;
    }

    /**
     * IDs de los candidatos cuyo arte aparece en el texto, en el orden en
     * que se mencionan.
     *
     * @param  list<array{id: int, arte: string}>  $candidatos
     * @return list<int>
     */
    public static function mencionados(array $candidatos, string $texto): array
    {
        $texto = mb_strtolower($texto);
        $conPosicion = [];
        foreach ($candidatos as $c) {
            $pos = mb_strpos($texto, mb_strtolower($c['arte']));
            if ($pos !== false && mb_strlen($c['arte']) >= 3 && ! isset($conPosicion[$c['id']])) {
                $conPosicion[$c['id']] = $pos;
            }
        }
        asort($conPosicion);

        return array_slice(array_keys($conPosicion), 0, self::MAXIMO);
    }

    /**
     * Lo que se guarda en el mensaje: el ID y las métricas con que lo
     * respondió la consulta (del periodo que se preguntó).
     *
     * @param  list<array{id: int, arte: string, metricas?: array}>  $candidatos
     * @param  list<int>  $ids
     * @return list<array{id: int, metricas: array}>
     */
    public static function paraGuardar(array $candidatos, array $ids): array
    {
        $metricas = [];
        foreach ($candidatos as $c) {
            // Si varias consultas traen al creativo, gana la que trae más cifras.
            if (count($c['metricas'] ?? []) > count($metricas[$c['id']] ?? [])) {
                $metricas[$c['id']] = $c['metricas'];
            }
        }

        return array_map(fn (int $id) => ['id' => $id, 'metricas' => $metricas[$id] ?? []], $ids);
    }

    /**
     * IDs de lo guardado en un mensaje (antes se guardaban solo los IDs).
     *
     * @return list<int>
     */
    public static function ids(?array $guardados): array
    {
        return array_map(fn ($g) => (int) (is_array($g) ? $g['id'] : $g), $guardados ?? []);
    }

    /**
     * Datos para mostrar (imagen firmada incluida), por ID. Los que ya no
     * existen o son de otra cuenta se omiten.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public function cargar(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Creativo::whereIn('id', array_unique($ids))->with('correccionNombre')->get()
            ->mapWithKeys(fn (Creativo $c) => [$c->id => [
                'id' => $c->id,
                'arte' => $c->nombre_comun,
                'nombre' => $c->nombre_amigable ?? $c->nombre_completo,
                'plataforma' => $c->plataforma,
                'funnel' => self::FUNNEL[$c->funnel] ?? null,
                'formato' => $c->formato,
                'imagen' => $this->imagenes->firmar($c->imagen_url),
                'esVideo' => (bool) $c->video_id,
            ]])->all();
    }

    /**
     * @param  list<int|array{id: int, metricas?: array}>|null  $guardados
     * @param  array<int, array<string, mixed>>  $cargados
     * @return list<array<string, mixed>>
     */
    public static function enOrden(?array $guardados, array $cargados): array
    {
        $salida = [];
        foreach ($guardados ?? [] as $g) {
            $id = (int) (is_array($g) ? $g['id'] : $g);
            if (isset($cargados[$id])) {
                $salida[] = $cargados[$id] + ['metricas' => is_array($g) ? ($g['metricas'] ?? []) : []];
            }
        }

        return $salida;
    }
}
