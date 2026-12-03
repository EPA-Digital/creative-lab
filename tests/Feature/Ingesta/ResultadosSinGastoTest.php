<?php

use App\Models\Creativo;
use App\Models\Cuenta;
use App\Models\CuentaPublicitaria;
use App\Models\Pais;
use App\Models\Resultado;
use App\Services\Ingesta\CruceCostosAppsFlyer;
use App\Services\Ingesta\ImportadorDatos;
use App\Support\CuentaActual;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Resultados sin gasto (2026-12-02, pedido explícito): un anuncio sin costo,
 * impresiones ni installs pero con NC u órdenes de AppsFlyer entra al
 * reparto de la venta real, como en el sheet de referencia (México nov:
 * 78 anuncios de Meta). Solo se descarta lo que no trae nada.
 */
uses(RefreshDatabase::class);

it('reparte la venta real también a los anuncios sin gasto con resultados, como el sheet', function () {
    CuentaActual::fijar(Cuenta::where('slug', 'tada')->first());
    $mx = Pais::firstOrCreate(['codigo' => 'MX'], ['nombre' => 'México']);
    $cuenta = CuentaPublicitaria::create(['pais_id' => $mx->id, 'plataforma' => 'meta', 'id_externo' => '123', 'nombre' => 'MX Meta', 'tipo' => 'tada']);
    $campania = 'MEX_DTC_TAD_AON_AON_TAD_CNV_EPA_FB-ADVANTAGE-AND-SALES';
    $ad = fn (string $id, string $arte, int $installs, int $nc, int $recompras) => [
        'adId' => $id, 'campaign' => $campania, 'adRaw' => "IMG_MUL_STA_AON_LLA_1_FB-ADVANTAGE-AND-SALES-{$arte}",
        'serie' => [['fecha' => '10-11-2026', 'installs' => $installs, 'newCustomers' => $nc, 'orders' => $recompras]],
    ];
    $clasificados = CruceCostosAppsFlyer::clasificarPorPlataforma([
        $ad('1', 'SP-24NOV-30NOV-CHIELERA', 9, 70, 300),   // con gasto
        $ad('2', 'SP-01NOV-10NOV-VIEJO', 0, 30, 100),       // apagado: sin gasto, con resultados
        $ad('3', 'SP-01NOV-10NOV-VACIO', 0, 0, 0),          // sin nada: se descarta
    ])['meta'];
    $costos = [['adId' => '1', 'adName' => 'IMG_MUL_STA_AON_LLA_1_FB-ADVANTAGE-AND-SALES-SP-24NOV-30NOV-CHIELERA', 'campaignName' => $campania, 'cost' => 343.0, 'impressions' => 97299, 'clicks' => 597, 'cuentaPublicitariaId' => $cuenta->id]];
    $revisados = [];

    $r = (new ReflectionMethod(ImportadorDatos::class, 'procesarPlataforma'))->invoke(
        null, $mx, 'meta', $clasificados, $costos, 'nc', 'orders', '2026-11-01', '2026-11-30', false, 100, 500,
        function (array $adIds) use (&$revisados) {
            $revisados = $adIds;

            return [];
        },
        collect([$cuenta]),
    );

    // Reparto: NC 70/100 y 30/100; órdenes (NC + recompras) 370/500 y 130/500.
    $resultado = fn (string $adId) => Resultado::whereHas('creativo', fn ($q) => $q->where('ad_id', $adId))->first();
    expect($resultado('1')->nc)->toBe(70)->and($resultado('1')->orders)->toBe(370)
        ->and($resultado('2')->nc)->toBe(30)->and($resultado('2')->orders)->toBe(130)
        ->and((float) $resultado('2')->cost)->toBe(0.0)->and($resultado('2')->cac)->toBeNull()
        ->and(Creativo::where('ad_id', '3')->exists())->toBeFalse()
        // Su tipo sale del nombre: no se gasta una llamada de "sin clasificar" en él.
        ->and(Creativo::where('ad_id', '2')->value('tipo_cuenta'))->toBe('DTC')
        ->and($revisados)->not->toContain('2');

    expect($r['sinActividadDescartados'])->toBe(1)
        ->and($r['conciliacion']['totales']['nc_repartido'])->toBe(100)
        ->and($r['conciliacion']['resultados_sin_gasto']['ads'])->toBe(1)
        ->and($r['conciliacion']['resultados_sin_gasto']['nc'])->toBe(30)
        ->and($r['conciliacion']['sin_cuenta']['ads'])->toBe(0);
});

it('solo entran los anuncios sin gasto que Meta reporta en el mes (los viejos que solo atribuye AppsFlyer no)', function () {
    CuentaActual::fijar(Cuenta::where('slug', 'tada')->first());
    $mx = Pais::firstOrCreate(['codigo' => 'MX'], ['nombre' => 'México']);
    $cuenta = CuentaPublicitaria::create(['pais_id' => $mx->id, 'plataforma' => 'meta', 'id_externo' => '123', 'nombre' => 'MX Meta', 'tipo' => 'tada']);
    $campania = 'MEX_DTC_TAD_AON_AON_TAD_CNV_EPA_FB-ADVANTAGE-AND-SALES';
    $ad = fn (string $id, string $arte, int $installs, int $nc, int $recompras) => [
        'adId' => $id, 'campaign' => $campania, 'adRaw' => "IMG_MUL_STA_AON_LLA_1_FB-ADVANTAGE-AND-SALES-{$arte}",
        'serie' => [['fecha' => '10-11-2026', 'installs' => $installs, 'newCustomers' => $nc, 'orders' => $recompras]],
    ];
    $clasificados = CruceCostosAppsFlyer::clasificarPorPlataforma([
        $ad('1', 'SP-24NOV-30NOV-CHIELERA', 9, 60, 300),  // con gasto
        $ad('2', 'SP-20OCT-31OCT-REPORTADO', 0, 30, 100), // sin gasto, Meta lo reporta en nov
        $ad('3', 'SP-01JUL-10JUL-VIEJO', 0, 10, 100),     // sin gasto, solo AppsFlyer
    ])['meta'];
    $costos = [['adId' => '1', 'adName' => 'IMG_MUL_STA_AON_LLA_1_FB-ADVANTAGE-AND-SALES-SP-24NOV-30NOV-CHIELERA', 'campaignName' => $campania, 'cost' => 343.0, 'impressions' => 97299, 'clicks' => 597, 'cuentaPublicitariaId' => $cuenta->id]];
    $preguntados = [];

    $r = (new ReflectionMethod(ImportadorDatos::class, 'procesarPlataforma'))->invoke(
        null, $mx, 'meta', $clasificados, $costos, 'nc', 'orders', '2026-11-01', '2026-11-30', false, 90, 450,
        fn (array $adIds) => [],
        collect([$cuenta]),
        null,
        function (array $adIds) use (&$preguntados) {
            $preguntados = $adIds;

            return ['2'];
        },
    );

    // Reparto solo entre 1 y 2 (60 + 30 NC de AppsFlyer).
    $resultado = fn (string $adId) => Resultado::whereHas('creativo', fn ($q) => $q->where('ad_id', $adId))->first();
    expect($preguntados)->toEqualCanonicalizing(['2', '3'])
        ->and($resultado('1')->nc)->toBe(60)
        ->and($resultado('2')->nc)->toBe(30)
        ->and(Creativo::where('ad_id', '3')->exists())->toBeFalse()
        ->and($r['sinActividadDescartados'])->toBe(1)
        ->and($r['conciliacion']['totales']['nc_repartido'])->toBe(90);
});
