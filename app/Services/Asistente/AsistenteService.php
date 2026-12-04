<?php

namespace App\Services\Asistente;

use App\Models\AsistenteConversacion;
use App\Models\AsistenteMensaje;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Corre una pregunta del Asistente (2026-12-04): manda la conversación al
 * modelo, ejecuta las consultas que pida (con los permisos de quien
 * pregunta) y guarda pregunta y respuesta.
 *
 * Al historial de turnos anteriores solo va el texto visible; las consultas
 * se vuelven a hacer si hacen falta (así los números siempre son los de ese
 * momento).
 *
 * `$emitir(evento, datos)` avisa a la pantalla: 'texto' (pedazo de
 * respuesta), 'consulta' (qué está revisando) y 'fin'.
 */
class AsistenteService
{
    private const MAX_RONDAS = 8;

    private const MENSAJES_DE_HISTORIAL = 20;

    private const ETIQUETAS = [
        'meses_disponibles' => 'Revisando meses con datos',
        'resumen_mes' => 'Calculando el resumen del mes',
        'ranking_creativos' => 'Ordenando creativos',
        'buscar_creativos' => 'Buscando creativos',
        'comparar_meses' => 'Comparando meses',
        'estado_cargas' => 'Revisando cargas de datos',
        'venta_real' => 'Revisando venta real',
        'control_gasto' => 'Revisando control de gasto',
        'gasto_hoy' => 'Revisando el gasto del día',
        'optimizaciones' => 'Revisando optimizaciones',
        'comparar_paises' => 'Comparando países',
        'creativos_vs_media' => 'Comparando contra la media',
        'weekly' => 'Revisando el Weekly',
        'fuentes' => 'Revisando fuentes',
        'historial_cambios' => 'Revisando historial de cambios',
    ];

    private readonly AdjuntosCreativos $adjuntos;

    public function __construct(private readonly ClienteChat $cliente, ?AdjuntosCreativos $adjuntos = null)
    {
        $this->adjuntos = $adjuntos ?? app(AdjuntosCreativos::class);
    }

    /**
     * @param  callable(string, array<string, mixed>): void  $emitir
     */
    public function responder(ContextoAsistente $contexto, ?AsistenteConversacion $conversacion, string $pregunta, callable $emitir): AsistenteMensaje
    {
        $conversacion ??= AsistenteConversacion::create([
            'user_id' => $contexto->usuario->id,
            'pais_id' => $contexto->paises[$contexto->paisActual]['id'] ?? null,
            'titulo' => Str::limit(preg_replace('/\s+/', ' ', trim($pregunta)), 80),
        ]);
        $emitir('conversacion', ['id' => $conversacion->id, 'titulo' => $conversacion->titulo]);

        $mensajes = $conversacion->mensajes()->latest('id')->limit(self::MENSAJES_DE_HISTORIAL)->get()->reverse()
            ->map(fn (AsistenteMensaje $m) => ['role' => $m->rol, 'content' => $m->contenido])
            ->values()->all();
        // La API pide que el historial empiece con la persona.
        while ($mensajes !== [] && $mensajes[0]['role'] !== 'user') {
            array_shift($mensajes);
        }
        $mensajes[] = ['role' => 'user', 'content' => $pregunta];

        $conversacion->mensajes()->create(['rol' => 'user', 'contenido' => $pregunta]);

        $herramientas = new HerramientasAsistente($contexto);
        $definiciones = $herramientas->definiciones();
        $system = InstruccionesAsistente::bloques($contexto);

        $textos = [];
        $consultas = [];
        $candidatos = [];
        $uso = ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0];

        try {
            for ($ronda = 1; $ronda <= self::MAX_RONDAS; $ronda++) {
                $respuesta = $this->cliente->responder($system, $mensajes, $definiciones, fn (string $t) => $emitir('texto', ['texto' => $t]));
                foreach ($uso as $k => $_) {
                    $uso[$k] += (int) ($respuesta['usage'][$k] ?? 0);
                }
                $contenido = $respuesta['content'] ?? [];
                foreach ($contenido as $bloque) {
                    if (($bloque['type'] ?? null) === 'text' && trim($bloque['text'] ?? '') !== '') {
                        $textos[] = $bloque['text'];
                    }
                }

                $stop = $respuesta['stop_reason'] ?? null;
                if ($stop === 'refusal') {
                    $textos = ['No puedo ayudarte con esa pregunta. Intenta formularla de otra manera o pregúntame por los resultados de los creativos.'];
                    break;
                }
                if ($stop !== 'tool_use') {
                    if ($stop === 'max_tokens') {
                        $textos[] = '_(La respuesta quedó cortada. Pídeme que continúe o haz una pregunta más acotada.)_';
                    }
                    break;
                }

                $resultados = [];
                foreach ($contenido as $bloque) {
                    if (($bloque['type'] ?? null) !== 'tool_use') {
                        continue;
                    }
                    $nombre = (string) ($bloque['name'] ?? '');
                    $input = is_array($bloque['input'] ?? null) ? $bloque['input'] : [];
                    $emitir('consulta', ['nombre' => $nombre, 'etiqueta' => self::ETIQUETAS[$nombre] ?? 'Consultando datos']);
                    [$salida, $esError] = $this->ejecutar($herramientas, $nombre, $input);
                    $consultas[] = ['nombre' => $nombre, 'input' => $input, 'error' => $esError];
                    if (! $esError) {
                        array_push($candidatos, ...AdjuntosCreativos::candidatos($salida));
                    }
                    $resultados[] = [
                        'type' => 'tool_result',
                        'tool_use_id' => $bloque['id'],
                        'content' => json_encode($salida, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'is_error' => $esError,
                    ];
                }
                $mensajes[] = ['role' => 'assistant', 'content' => self::sinNulos($contenido)];
                $mensajes[] = ['role' => 'user', 'content' => $resultados];

                if ($ronda === self::MAX_RONDAS) {
                    $textos[] = 'Necesité demasiadas consultas para esta pregunta. Intenta dividirla en preguntas más concretas.';
                }
            }
        } catch (Throwable $e) {
            Log::error('Asistente: falló la respuesta', ['conversacion' => $conversacion->id, 'error' => $e->getMessage()]);
            $textos = ['No pude responder en este momento (el servicio de IA no respondió). Intenta de nuevo en un minuto.'];
        }

        $texto = trim(implode("\n\n", $textos)) ?: 'No encontré qué responder. ¿Puedes reformular la pregunta?';
        // Los creativos que la respuesta nombra se muestran con su imagen.
        $ids = AdjuntosCreativos::mencionados($candidatos, $texto);
        $creativos = AdjuntosCreativos::paraGuardar($candidatos, $ids);
        $mensaje = $conversacion->mensajes()->create([
            'rol' => 'assistant',
            'contenido' => $texto,
            'consultas' => $consultas ?: null,
            'creativos' => $creativos ?: null,
            'uso' => $uso,
        ]);
        $conversacion->touch();

        $emitir('fin', [
            'texto' => $texto,
            'mensajeId' => $mensaje->id,
            'conversacionId' => $conversacion->id,
            'creativos' => AdjuntosCreativos::enOrden($creativos, $this->adjuntos->cargar($ids)),
        ]);

        return $mensaje;
    }

    /**
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function ejecutar(HerramientasAsistente $herramientas, string $nombre, array $input): array
    {
        try {
            return [$herramientas->ejecutar($nombre, $input), false];
        } catch (ConsultaNoPermitida $e) {
            return [['error' => $e->getMessage()], true];
        } catch (Throwable $e) {
            Log::error('Asistente: falló una consulta', ['consulta' => $nombre, 'error' => $e->getMessage()]);

            return [['error' => 'La consulta falló por un error interno. Dile a la persona que no pudiste obtener ese dato.'], true];
        }
    }

    /**
     * Los bloques acumulados traen campos en null (citations, etc.) que la
     * API no acepta de vuelta.
     */
    private static function sinNulos(array $valor): array
    {
        $limpio = [];
        foreach ($valor as $k => $v) {
            if ($v === null) {
                continue;
            }
            // Un tool_use sin argumentos trae input {}; como array vacío se
            // mandaría [] y la API lo rechaza.
            if ($k === 'input' && $v === []) {
                $limpio[$k] = new \stdClass;

                continue;
            }
            $limpio[$k] = is_array($v) && $v !== [] ? self::sinNulos($v) : $v;
        }

        return $limpio;
    }
}
