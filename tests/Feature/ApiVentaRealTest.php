<?php

namespace Tests\Feature;

use App\Models\Cuenta;
use App\Models\Pais;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * API de solo lectura de venta real para el MCP de medios (2026-11-28).
 */
class ApiVentaRealTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-de-prueba';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mcp_medios.token' => self::TOKEN]);

        $ec = Pais::create(['codigo' => 'EC', 'nombre' => 'Ecuador']);
        $pe = Pais::create(['codigo' => 'PE', 'nombre' => 'Perú']);
        $tada = Cuenta::where('slug', 'tada')->first();
        $u = User::factory()->create(['name' => 'Ana Medios']);

        $fila = fn ($pais, $tipo, $clave, $ordenes, $nc) => [
            'cuenta_id' => $tada->id, 'pais_id' => $pais->id, 'tipo' => $tipo, 'clave' => $clave,
            'ordenes' => $ordenes, 'nc' => $nc, 'capturado_por' => $u->id, 'actualizado_en' => '2026-11-20 10:00:00',
        ];
        DB::table('fuentes_venta_real')->insert([
            $fila($ec, 'mes', '2026-10', 5000, 800),
            $fila($ec, 'semana', '2026-10-26', 1200, null),
            $fila($pe, 'mes', '2026-10', 3000, 400),
        ]);
    }

    public function test_sin_token_o_con_token_equivocado_no_entra(): void
    {
        $this->getJson('/api/venta-real')->assertUnauthorized();
        $this->getJson('/api/venta-real', ['Authorization' => 'Bearer otro'])->assertUnauthorized();
    }

    public function test_sin_token_configurado_nadie_entra(): void
    {
        config(['services.mcp_medios.token' => null]);

        $this->getJson('/api/venta-real', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_devuelve_la_venta_real_con_quien_y_cuando(): void
    {
        $r = $this->getJson('/api/venta-real?pais=ecuador', ['Authorization' => 'Bearer '.self::TOKEN])->assertOk();

        $r->assertJsonPath('cuenta', 'tada')->assertJsonCount(2, 'datos');
        $r->assertJsonPath('datos.0', [
            'pais' => 'Ecuador', 'pais_codigo' => 'EC', 'tipo' => 'mes', 'periodo' => '2026-10',
            'ordenes' => 5000, 'nc' => 800, 'capturado_por' => 'Ana Medios',
            'capturado_en' => $r->json('datos.0.capturado_en'),
        ]);
        $this->assertStringStartsWith('2026-11-20T10:00:00', $r->json('datos.0.capturado_en'));
        $r->assertJsonPath('datos.1.tipo', 'semana')->assertJsonPath('datos.1.nc', null);
    }

    public function test_filtra_por_tipo_y_periodo(): void
    {
        $auth = ['Authorization' => 'Bearer '.self::TOKEN];

        $this->getJson('/api/venta-real?tipo=mes', $auth)->assertOk()->assertJsonCount(2, 'datos');
        $this->getJson('/api/venta-real?pais=PE&desde=2026-10&hasta=2026-10', $auth)
            ->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.ordenes', 3000);
        $this->getJson('/api/venta-real?tipo=dia', $auth)->assertUnprocessable();
        $this->getJson('/api/venta-real?cuenta=no-existe', $auth)->assertNotFound();
    }
}
