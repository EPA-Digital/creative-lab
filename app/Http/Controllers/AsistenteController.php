<?php

namespace App\Http\Controllers;

use App\Models\AsistenteConversacion;
use App\Models\AsistenteMensaje;
use App\Services\Asistente\AdjuntosCreativos;
use App\Services\Asistente\AsistenteService;
use App\Services\Asistente\ContextoAsistente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Asistente (chat con IA, 2026-12-04): panel flotante en cada pestaña y
 * pestaña propia con el historial. Clientes: solo creativos; EPA: todo el
 * dashboard (ver HerramientasAsistente). Cada quien ve solo sus
 * conversaciones de la cuenta actual.
 */
class AsistenteController extends Controller
{
    public function index(Request $request, string $pais): Response
    {
        return Inertia::render('Asistente', [
            'pais' => $pais,
            'conversaciones' => $this->listar($request),
        ]);
    }

    public function conversaciones(Request $request, string $pais): JsonResponse
    {
        return response()->json(['conversaciones' => $this->listar($request)]);
    }

    public function mensajes(Request $request, string $pais, int $id, AdjuntosCreativos $adjuntos): JsonResponse
    {
        $conversacion = $this->propia($request, $id);
        // Imágenes de toda la conversación en una sola consulta (se firman de nuevo: vencen).
        $cargados = $adjuntos->cargar($conversacion->mensajes->flatMap(fn (AsistenteMensaje $m) => AdjuntosCreativos::ids($m->creativos))->all());

        return response()->json([
            'id' => $conversacion->id,
            'titulo' => $conversacion->titulo,
            'mensajes' => $conversacion->mensajes->map(fn (AsistenteMensaje $m) => [
                'id' => $m->id,
                'rol' => $m->rol,
                'texto' => $m->contenido,
                'creativos' => AdjuntosCreativos::enOrden($m->creativos, $cargados),
                'en' => $m->creado_en?->toIso8601String(),
            ]),
        ]);
    }

    public function destroy(Request $request, string $pais, int $id): JsonResponse
    {
        $this->propia($request, $id)->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Responde en streaming (text/event-stream): eventos `conversacion`,
     * `consulta`, `texto` y `fin`.
     */
    public function preguntar(Request $request, string $pais, AsistenteService $asistente): StreamedResponse
    {
        $datos = $request->validate([
            'pregunta' => ['required', 'string', 'max:2000'],
            'conversacion_id' => ['nullable', 'integer'],
            'vista' => ['nullable', 'string', 'max:40'],
            'mes' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);
        // Si la conversación ya no existe (se borró) o no es suya, se empieza
        // una nueva en vez de fallar: el panel recuerda la última abierta.
        $conversacion = isset($datos['conversacion_id'])
            ? AsistenteConversacion::where('user_id', $request->user()->id)->find((int) $datos['conversacion_id'])
            : null;
        $contexto = ContextoAsistente::armar($request->user(), $pais, $datos['vista'] ?? null, $datos['mes'] ?? null);

        return response()->stream(function () use ($asistente, $contexto, $conversacion, $datos) {
            // Esperar a la API no cuenta como CPU, pero varias rondas de
            // consultas pueden pasar el límite por omisión de 30 s.
            set_time_limit(180);
            $asistente->responder($contexto, $conversacion, $datos['pregunta'], function (string $evento, array $info) {
                echo "event: {$evento}\ndata: ".json_encode($info, JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            });
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            // nginx (docker/nginx.conf) no debe juntar la respuesta.
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** @return list<array{id: int, titulo: string, actualizada: ?string}> */
    private function listar(Request $request): array
    {
        return AsistenteConversacion::where('user_id', $request->user()->id)
            ->latest('actualizado_en')->latest('id')->limit(50)
            ->get(['id', 'titulo', 'actualizado_en'])
            ->map(fn (AsistenteConversacion $c) => ['id' => $c->id, 'titulo' => $c->titulo, 'actualizada' => $c->actualizado_en?->toIso8601String()])
            ->all();
    }

    private function propia(Request $request, int $id): AsistenteConversacion
    {
        // El filtro global de cuenta + el usuario: una conversación ajena da 404.
        return AsistenteConversacion::where('user_id', $request->user()->id)->findOrFail($id);
    }
}
