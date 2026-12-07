<?php

namespace App\Http\Controllers;

use App\Models\Pais;
use App\Models\TimelineEvento;
use App\Services\Auditoria;
use App\Services\Fuentes\PanelWeekly;
use App\Services\Timeline\Feriados;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Timeline por país (2026-12-07, pedido explícito): los eventos que explican
 * por qué se movieron los números, sobre la inversión y las órdenes Paid de
 * cada día (las mismas cifras de Weekly). Escribe solo EPA; el cliente, si
 * algún día ve la pestaña, recibe solo lo confirmado y visible (el filtro
 * vive aquí, nunca solo en la página).
 */
class TimelineController extends Controller
{
    public function index(Request $request, string $pais): Response
    {
        $this->paisDesdeSlug($pais);
        $this->autorizarLectura($request);
        $mes = $request->query('mes');

        return Inertia::render('Timeline', [
            'pais' => $pais,
            'mes' => is_string($mes) && preg_match('/^\d{4}-\d{2}$/', $mes) ? $mes : now()->format('Y-m'),
            'categorias' => collect(config('timeline.categorias'))->map(fn ($c, $k) => ['key' => $k, 'label' => $c['nombre'], 'color' => $c['color'], 'interna' => (bool) ($c['interna'] ?? false)])->values(),
            'impactos' => collect(config('timeline.impactos'))->map(fn ($n, $k) => ['key' => $k, 'label' => $n])->values(),
            'plataformas' => config('timeline.plataformas'),
            'puedeEditar' => $this->esEpa($request),
        ]);
    }

    /** Eventos del rango y la inversión / órdenes Paid de cada día (sin días futuros). */
    public function datos(Request $request, string $pais, PanelWeekly $weekly): JsonResponse
    {
        $paisModelo = $this->paisDesdeSlug($pais);
        $this->autorizarLectura($request);
        $datos = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $desde = $datos['desde'];
        $hasta = $datos['hasta'];
        abort_if(CarbonImmutable::parse($desde)->diffInDays(CarbonImmutable::parse($hasta)) > 400, 422, 'El rango es demasiado largo.');

        $eventos = TimelineEvento::where('pais_id', $paisModelo->id)->entre($desde, $hasta)
            ->where('estado', '!=', 'descartado')
            ->when(! $this->esEpa($request), fn ($q) => $q->paraCliente())
            ->with(['autor:id,name'])
            ->orderBy('desde')->orderBy('id')->get();

        $hoy = now()->toDateString();
        $dias = [];
        foreach ($weekly->globalPaid($paisModelo->id, $pais, $desde, min($hasta, $hoy)) as $fecha => [$gasto, , $ordenes]) {
            $dias[$fecha] = ['inversion' => $gasto, 'ordenes' => $ordenes];
        }

        return response()->json([
            'eventos' => $eventos->map(fn (TimelineEvento $e) => $this->presentar($e, $request))->all(),
            'dias' => (object) $dias,
            'datosHasta' => $dias ? array_key_last($dias) : null,
        ]);
    }

    public function store(Request $request, string $pais): JsonResponse
    {
        $paisModelo = $this->paisDesdeSlug($pais);
        $datos = $this->validar($request);
        $evento = TimelineEvento::create([
            ...$datos,
            'pais_id' => $paisModelo->id,
            'origen' => 'manual',
            'estado' => 'confirmado',
            'creado_por' => $request->user()->id,
            'actualizado_por' => $request->user()->id,
        ]);
        $this->auditar('timeline.creado', $request, $pais, $evento);

        return response()->json(['evento' => $this->presentar($evento, $request)]);
    }

    public function update(Request $request, string $pais, int $evento): JsonResponse
    {
        $fila = $this->deEstePais($pais, $evento);
        $fila->update([...$this->validar($request), 'actualizado_por' => $request->user()->id]);
        $this->auditar('timeline.editado', $request, $pais, $fila);

        return response()->json(['evento' => $this->presentar($fila, $request)]);
    }

    public function destroy(Request $request, string $pais, int $evento): JsonResponse
    {
        $fila = $this->deEstePais($pais, $evento);
        $fila->delete();
        $this->auditar('timeline.borrado', $request, $pais, $fila);

        return response()->json(['ok' => true]);
    }

    public function confirmar(Request $request, string $pais, int $evento): JsonResponse
    {
        $fila = $this->deEstePais($pais, $evento);
        $fila->update(['estado' => 'confirmado', 'actualizado_por' => $request->user()->id]);
        $this->auditar('timeline.confirmado', $request, $pais, $fila);

        return response()->json(['evento' => $this->presentar($fila, $request)]);
    }

    public function descartar(Request $request, string $pais, int $evento): JsonResponse
    {
        $fila = $this->deEstePais($pais, $evento);
        $fila->update(['estado' => 'descartado', 'actualizado_por' => $request->user()->id]);
        $this->auditar('timeline.descartado', $request, $pais, $fila);

        return response()->json(['ok' => true]);
    }

    /** "Traer feriados de {año}": sugeridos, sin duplicar. */
    public function feriados(Request $request, string $pais, Feriados $feriados): JsonResponse
    {
        $paisModelo = $this->paisDesdeSlug($pais);
        $anio = (int) $request->validate(['anio' => ['required', 'integer', 'min:2020', 'max:2100']])['anio'];
        $r = $feriados->traer($paisModelo->id, $paisModelo->codigo, $anio);
        if ($r['error']) {
            return response()->json(['message' => $r['error']], 502);
        }
        Auditoria::registrar('timeline.feriados', $request->user(), detalle: ['pais' => $pais, 'anio' => $anio, 'nuevos' => $r['nuevos']]);

        return response()->json($r);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'titulo' => ['required', 'string', 'max:160'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'categoria' => ['required', Rule::in(array_keys(config('timeline.categorias')))],
            'impacto' => ['required', Rule::in(array_keys(config('timeline.impactos')))],
            'plataformas' => ['nullable', 'array'],
            'plataformas.*' => [Rule::in(config('timeline.plataformas'))],
            'region' => ['nullable', 'string', 'max:120'],
            'visible_cliente' => ['nullable', 'boolean'],
        ], [
            'hasta.after_or_equal' => 'La fecha final no puede ser antes de la inicial.',
            'titulo.required' => 'Ponle un título al evento.',
            'desde.required' => 'Elige la fecha del evento.',
        ]);
        $datos['hasta'] = $datos['hasta'] ?? $datos['desde'];
        $datos['plataformas'] = array_values(array_unique($datos['plataformas'] ?? [])) ?: null;
        // Por omisión lo interno (presupuesto, estrategia, plataforma) no lo ve el cliente.
        $datos['visible_cliente'] = $datos['visible_cliente'] ?? ! TimelineEvento::esInterna($datos['categoria']);

        return $datos;
    }

    /** @return array<string, mixed> */
    private function presentar(TimelineEvento $e, Request $request): array
    {
        $epa = $this->esEpa($request);

        return [
            'id' => $e->id,
            'desde' => (string) $e->desde,
            'hasta' => (string) $e->hasta,
            'titulo' => $e->titulo,
            'descripcion' => $e->descripcion,
            'categoria' => $e->categoria,
            'impacto' => $e->impacto,
            'plataformas' => $e->plataformas ?? [],
            'region' => $e->region,
            // Lo interno no se le manda a un cliente.
            ...($epa ? [
                'visible_cliente' => $e->visible_cliente,
                'origen' => $e->origen,
                'estado' => $e->estado,
                'fuente_url' => $e->fuente_url,
                'autor' => $e->autor?->name,
            ] : []),
        ];
    }

    private function auditar(string $evento, Request $request, string $pais, TimelineEvento $e): void
    {
        Auditoria::registrar($evento, $request->user(), detalle: [
            'pais' => $pais, 'id' => $e->id, 'titulo' => $e->titulo, 'desde' => (string) $e->desde, 'hasta' => (string) $e->hasta,
        ]);
    }

    private function esEpa(Request $request): bool
    {
        return $request->user()?->can('epa') ?? false;
    }

    private function autorizarLectura(Request $request): void
    {
        abort_unless($this->esEpa($request) || config('timeline.visible_cliente'), 403);
    }

    private function paisDesdeSlug(string $pais): Pais
    {
        $config = config("paises.{$pais}");
        abort_unless($config, 404, "País \"{$pais}\" no existe en config/paises.php.");

        return Pais::where('codigo', $config['codigo'])->firstOrFail();
    }

    private function deEstePais(string $pais, int $id): TimelineEvento
    {
        $paisModelo = $this->paisDesdeSlug($pais);

        return TimelineEvento::where('pais_id', $paisModelo->id)->findOrFail($id);
    }
}
