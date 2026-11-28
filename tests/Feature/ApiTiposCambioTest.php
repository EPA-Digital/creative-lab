<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * API de solo lectura de tipos de cambio para el MCP de medios (2026-11-28).
 */
class ApiTiposCambioTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-de-prueba';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mcp_medios.token' => self::TOKEN]);

        // La migración de divisas ya deja MXN desde 2026-01-01.
        $u = User::factory()->create(['name' => 'Ana Medios']);
        DB::table('tipos_cambio')->insert([
            ['moneda' => 'MXN', 'vigente_desde' => '2027-01-01', 'por_usd' => 19.25, 'actualizado_por' => $u->id, 'creado_en' => '2026-11-20 10:00:00', 'actualizado_en' => '2026-11-20 10:00:00'],
            ['moneda' => 'COP', 'vigente_desde' => '2026-01-01', 'por_usd' => 4100, 'actualizado_por' => null, 'creado_en' => null, 'actualizado_en' => null],
        ]);
    }

    public function test_sin_token_o_con_token_equivocado_no_entra(): void
    {
        $this->getJson('/api/tipos-cambio')->assertUnauthorized();
        $this->getJson('/api/tipos-cambio?moneda=MXN', ['Authorization' => 'Bearer otro'])->assertUnauthorized();
    }

    public function test_devuelve_todas_las_tasas_de_la_moneda(): void
    {
        $r = $this->getJson('/api/tipos-cambio?moneda=mxn', ['Authorization' => 'Bearer '.self::TOKEN])->assertOk();

        $r->assertJsonCount(2, 'datos')
            ->assertJsonPath('datos.0.vigente_desde', '2026-01-01')
            ->assertJsonPath('datos.0.por_usd', 18.677168)
            ->assertJsonPath('datos.1', [
                'moneda' => 'MXN', 'vigente_desde' => '2027-01-01', 'por_usd' => 19.25,
                'actualizado_por' => 'Ana Medios', 'actualizado_en' => '2026-11-20T10:00:00+00:00',
            ]);
    }

    public function test_sin_moneda_trae_todas_y_valida_el_codigo(): void
    {
        $auth = ['Authorization' => 'Bearer '.self::TOKEN];

        $this->getJson('/api/tipos-cambio', $auth)->assertOk()->assertJsonCount(3, 'datos')
            ->assertJsonPath('datos.0.moneda', 'COP')->assertJsonPath('datos.0.actualizado_en', null);
        $this->getJson('/api/tipos-cambio?moneda=PESOS', $auth)->assertUnprocessable();
    }
}
