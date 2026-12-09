<?php

namespace Tests\Feature;

use App\Models\AuditoriaAcceso;
use App\Models\Cuenta;
use App\Models\Pais;
use App\Models\TimelineEvento;
use App\Models\User;
use App\Services\Fuentes\HistorialCambios;
use App\Services\Timeline\Feriados;
use App\Support\CuentaActual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Timeline por país (2026-12-07): eventos que explican los números, sobre
 * la inversión y las órdenes Paid de cada día (las mismas de Weekly).
 */
class TimelineTest extends TestCase
{
    use RefreshDatabase;

    private Pais $ec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ec = Pais::firstOrCreate(['codigo' => 'EC'], ['nombre' => 'Ecuador']);
        CuentaActual::fijar(Cuenta::where('slug', 'tada')->first());
    }

    private function usuario(string $rol = 'junior'): User
    {
        $user = User::factory()->create(['rol' => $rol, 'name' => 'Ana']);
        $user->paises()->attach($this->ec->id);

        return $user;
    }

    private function evento(array $datos = []): TimelineEvento
    {
        return TimelineEvento::create([
            'pais_id' => $this->ec->id, 'desde' => '2026-11-27', 'hasta' => '2026-11-29', 'titulo' => 'Ley seca',
            'categoria' => 'ley', 'impacto' => 'negativo', 'visible_cliente' => true, 'estado' => 'confirmado', 'origen' => 'manual',
            ...$datos,
        ]);
    }

    private function datos(User $user, string $desde = '2026-11-01', string $hasta = '2026-11-30')
    {
        return $this->actingAs($user)->getJson("/tada/pais/ecuador/timeline/datos?desde={$desde}&hasta={$hasta}");
    }

    public function test_epa_ve_eventos_y_las_cifras_paid_de_weekly(): void
    {
        $this->evento();
        $this->evento(['titulo' => 'Final de LigaPro', 'categoria' => 'deporte', 'estado' => 'sugerido', 'origen' => 'feriados', 'desde' => '2026-11-05', 'hasta' => '2026-11-05']);
        $this->evento(['titulo' => 'Descartado', 'estado' => 'descartado']);
        $this->evento(['titulo' => 'De diciembre', 'desde' => '2026-12-10', 'hasta' => '2026-12-10']);
        DB::table('medios_diario')->insert([
            ['cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'fecha' => '2026-11-26', 'medio' => 'meta', 'medio_original' => 'meta', 'campania' => 'EC_CNV', 'costo' => 400],
            // BRD no cuenta en Paid (como Weekly).
            ['cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'fecha' => '2026-11-26', 'medio' => 'meta', 'medio_original' => 'meta', 'campania' => 'EC_BRD_X', 'costo' => 99],
        ]);
        DB::table('fuentes_appsflyer')->insert([
            ['cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'fecha' => '2026-11-26', 'app' => 'app', 'media_source' => 'Facebook Ads', 'campania' => 'x', 'installs' => 10, 'nc' => 5, 'recompras' => 7, 'ordenes' => 12, 'fuente_final' => 'TADA PERFORMANCE', 'canal' => 'Meta'],
            // Orgánico: no es Paid.
            ['cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'fecha' => '2026-11-26', 'app' => 'app', 'media_source' => 'organic', 'campania' => 'None', 'installs' => 50, 'nc' => 20, 'recompras' => 30, 'ordenes' => 50, 'fuente_final' => 'ORGANICO', 'canal' => 'Organic'],
        ]);

        $r = $this->datos($this->usuario())->assertOk();

        $this->assertSame(['Final de LigaPro', 'Ley seca'], array_column($r->json('eventos'), 'titulo'));
        $this->assertSame('sugerido', $r->json('eventos.0.estado'));
        $this->assertEquals(['inversion' => 400, 'nc' => 5, 'ordenes' => 12, 'installs' => 10], $r->json('dias.2026-11-26'));
        $this->assertSame('2026-11-26', $r->json('datosHasta'));
    }

    public function test_trae_las_4_semanas_previas_para_comparar_y_el_plan_diario_sin_brd(): void
    {
        DB::table('medios_diario')->insert([
            // 28 días antes del 1 de noviembre: entra como base de la comparación.
            ['cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'fecha' => '2026-10-04', 'medio' => 'meta', 'medio_original' => 'meta', 'campania' => 'EC_CNV', 'costo' => 300],
            ['cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'fecha' => '2026-10-03', 'medio' => 'meta', 'medio_original' => 'meta', 'campania' => 'EC_CNV', 'costo' => 999],
        ]);
        $plan = DB::table('daily_planes')->insertGetId([
            'cuenta_id' => CuentaActual::id(), 'pais_id' => $this->ec->id, 'mes' => '2026-11', 'tipo' => 'paid', 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30',
        ]);
        DB::table('daily_campanias')->insert([
            ['plan_id' => $plan, 'orden' => 1, 'medio' => 'meta', 'campania' => 'EC_CNV', 'daily_plataforma' => 500, 'budget' => 0],
            ['plan_id' => $plan, 'orden' => 2, 'medio' => 'tiktok', 'campania' => 'EC_AWA', 'daily_plataforma' => null, 'budget' => 3000],
            ['plan_id' => $plan, 'orden' => 3, 'medio' => 'meta', 'campania' => 'EC_BRD_X', 'daily_plataforma' => 900, 'budget' => 0],
        ]);

        $r = $this->datos($this->usuario())->assertOk();

        $this->assertEquals(300, $r->json('dias.2026-10-04.inversion'));
        $this->assertNull($r->json('dias.2026-10-03'));
        $this->assertEquals(600, $r->json('plan.2026-11'));
    }

    public function test_el_cliente_no_ve_la_pestania_mientras_el_flag_este_apagado(): void
    {
        $cliente = $this->usuario('cliente');
        $this->actingAs($cliente)->get('/tada/pais/ecuador/timeline')->assertForbidden();
        $this->datos($cliente)->assertForbidden();
    }

    public function test_el_cliente_solo_recibe_lo_confirmado_y_visible(): void
    {
        config(['timeline.visible_cliente' => true]);
        $this->evento(['titulo' => 'Visible']);
        $this->evento(['titulo' => 'Sugerido', 'estado' => 'sugerido']);
        $this->evento(['titulo' => 'Subimos presupuesto', 'categoria' => 'presupuesto', 'visible_cliente' => false]);

        $r = $this->datos($this->usuario('cliente'))->assertOk();

        $this->assertSame(['Visible'], array_column($r->json('eventos'), 'titulo'));
        // Sin los campos internos.
        $this->assertArrayNotHasKey('estado', $r->json('eventos.0'));
        $this->assertArrayNotHasKey('visible_cliente', $r->json('eventos.0'));
        $this->actingAs($this->usuario('cliente'))->get('/tada/pais/ecuador/timeline')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Timeline')->where('puedeEditar', false));
    }

    public function test_el_cliente_no_puede_crear_editar_ni_borrar(): void
    {
        config(['timeline.visible_cliente' => true]);
        $cliente = $this->usuario('cliente');
        $e = $this->evento();

        $this->actingAs($cliente)->postJson('/tada/pais/ecuador/timeline/eventos', ['titulo' => 'X', 'desde' => '2026-11-01', 'categoria' => 'otro', 'impacto' => 'sin'])->assertForbidden();
        $this->actingAs($cliente)->putJson("/tada/pais/ecuador/timeline/eventos/{$e->id}", ['titulo' => 'X', 'desde' => '2026-11-01', 'categoria' => 'otro', 'impacto' => 'sin'])->assertForbidden();
        $this->actingAs($cliente)->deleteJson("/tada/pais/ecuador/timeline/eventos/{$e->id}")->assertForbidden();
        $this->actingAs($cliente)->postJson("/tada/pais/ecuador/timeline/eventos/{$e->id}/confirmar")->assertForbidden();
        $this->actingAs($cliente)->postJson('/tada/pais/ecuador/timeline/feriados', ['anio' => 2027])->assertForbidden();
    }

    public function test_crear_editar_confirmar_y_borrar_queda_en_el_historial(): void
    {
        $user = $this->usuario();

        // Validación de fechas.
        $this->actingAs($user)->postJson('/tada/pais/ecuador/timeline/eventos', [
            'titulo' => 'Ley seca', 'desde' => '2026-11-29', 'hasta' => '2026-11-27', 'categoria' => 'ley', 'impacto' => 'negativo',
        ])->assertUnprocessable()->assertJsonValidationErrors(['hasta' => 'La fecha final no puede ser antes de la inicial.']);
        $this->actingAs($user)->postJson('/tada/pais/ecuador/timeline/eventos', ['desde' => '2026-11-27', 'categoria' => 'ley', 'impacto' => 'negativo'])
            ->assertUnprocessable()->assertJsonValidationErrors('titulo');

        $id = $this->actingAs($user)->postJson('/tada/pais/ecuador/timeline/eventos', [
            'titulo' => 'Ley seca', 'desde' => '2026-11-27', 'hasta' => '2026-11-29', 'categoria' => 'ley', 'impacto' => 'negativo', 'plataformas' => ['Meta', 'TikTok'],
        ])->assertOk()->json('evento.id');
        // Un día: hasta = desde. Lo interno nace oculto para el cliente.
        $interno = $this->actingAs($user)->postJson('/tada/pais/ecuador/timeline/eventos', [
            'titulo' => 'Subimos TikTok', 'desde' => '2026-11-15', 'categoria' => 'presupuesto', 'impacto' => 'positivo',
        ])->assertOk()->json('evento');
        $this->assertSame('2026-11-15', $interno['hasta']);
        $this->assertFalse($interno['visible_cliente']);

        $this->actingAs($user)->putJson("/tada/pais/ecuador/timeline/eventos/{$id}", [
            'titulo' => 'Ley seca (elecciones)', 'desde' => '2026-11-27', 'hasta' => '2026-11-29', 'categoria' => 'ley', 'impacto' => 'negativo',
        ])->assertOk();
        $sugerido = $this->evento(['titulo' => 'Navidad', 'categoria' => 'feriado', 'estado' => 'sugerido', 'origen' => 'feriados', 'desde' => '2026-12-25', 'hasta' => '2026-12-25']);
        $this->actingAs($user)->postJson("/tada/pais/ecuador/timeline/eventos/{$sugerido->id}/confirmar")->assertOk()->assertJsonPath('evento.estado', 'confirmado');
        $this->actingAs($user)->deleteJson("/tada/pais/ecuador/timeline/eventos/{$id}")->assertOk();

        $this->assertSoftDeleted('timeline_eventos', ['id' => $id]);
        $this->assertSame(5, AuditoriaAcceso::where('evento', 'like', 'timeline.%')->count());
        $textos = array_column(app(HistorialCambios::class)->listar('ecuador', 'EC', ['area' => 'timeline'])['eventos'], 'texto');
        $this->assertContains('Borró "Ley seca (elecciones)" del Timeline (27 nov 2026 al 29 nov 2026).', $textos);
        $this->assertContains('Confirmó "Navidad" en el Timeline (25 dic 2026).', $textos);
    }

    public function test_otro_pais_no_se_puede_tocar(): void
    {
        $mx = Pais::firstOrCreate(['codigo' => 'MX'], ['nombre' => 'México']);
        $deMexico = $this->evento(['pais_id' => $mx->id]);

        $this->actingAs($this->usuario())->deleteJson("/tada/pais/ecuador/timeline/eventos/{$deMexico->id}")->assertNotFound();
    }

    public function test_feriados_entran_sugeridos_juntan_dias_y_no_se_duplican(): void
    {
        Http::fake(['date.nager.at/*' => Http::response([
            ['date' => '2026-02-16', 'localName' => 'Carnaval', 'name' => 'Carnival', 'global' => true],
            ['date' => '2026-02-17', 'localName' => 'Carnaval', 'name' => 'Carnival', 'global' => true],
            ['date' => '2026-04-03', 'localName' => 'Viernes Santo', 'name' => 'Good Friday', 'global' => true],
            ['date' => '2026-05-24', 'localName' => 'Batalla de Pichincha', 'name' => 'x', 'global' => false],
        ])]);
        $user = $this->usuario();

        $this->actingAs($user)->postJson('/tada/pais/ecuador/timeline/feriados', ['anio' => 2026])->assertOk()->assertJsonPath('nuevos', 2);
        $this->actingAs($user)->postJson('/tada/pais/ecuador/timeline/feriados', ['anio' => 2026])->assertOk()->assertJsonPath('nuevos', 0);
        // Uno descartado tampoco vuelve a aparecer.
        TimelineEvento::where('titulo', 'Viernes Santo')->first()->delete();
        $this->assertSame(0, app(Feriados::class)->traer($this->ec->id, 'EC', 2026)['nuevos']);

        $carnaval = TimelineEvento::where('titulo', 'Carnaval')->sole();
        $this->assertSame(['2026-02-16', '2026-02-17', 'sugerido', 'feriado', 'feriados'], [(string) $carnaval->desde, (string) $carnaval->hasta, $carnaval->estado, $carnaval->categoria, $carnaval->origen]);
    }

    public function test_si_la_api_de_feriados_falla_no_rompe_nada(): void
    {
        Http::fake(['date.nager.at/*' => Http::response('caída', 500)]);

        $this->actingAs($this->usuario())->postJson('/tada/pais/ecuador/timeline/feriados', ['anio' => 2026])->assertStatus(502);
        $this->artisan('timeline:feriados', ['anio' => 2026])->assertSuccessful();
        $this->assertSame(0, TimelineEvento::count());
    }
}
