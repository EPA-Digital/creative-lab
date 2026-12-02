<?php

use App\Services\Ingesta\ImportadorDatos;

/**
 * Cubre el fix de 2026-08-11: ImportadorDatos::esSinActividad() -- descarta
 * (sin crear/tocar creativo ni resultado) las cards sin actividad real, para
 * limpiar el ruido de variantes de anuncio de campañas automatizadas de
 * TikTok (Smart+/AUTOMATIC-PLACEMENTS) que nunca reciben presupuesto real.
 * Diagnosticado contra datos reales de Ecuador: 529 de 813 creativos (65%,
 * 100% TikTok) tenían cost/impressions/clicks/installs=0 en TODAS sus filas.
 */
function esSinActividad(array $card): bool
{
    $metodo = new ReflectionMethod(ImportadorDatos::class, 'esSinActividad');
    $metodo->setAccessible(true);

    return $metodo->invoke(null, $card);
}

it('descarta una card con cost/impressions/clicks/installs en 0', function () {
    expect(esSinActividad(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 0]))->toBeTrue();
});

it('descarta una card donde faltan las claves (tratadas como 0)', function () {
    expect(esSinActividad([]))->toBeTrue();
});

it('NO descarta una card con costo real aunque el resto sea 0', function () {
    expect(esSinActividad(['cost' => 5.5, 'impressions' => 0, 'clicks' => 0, 'installs' => 0]))->toBeFalse();
});

it('NO descarta una card con impressions reales aunque el resto sea 0', function () {
    expect(esSinActividad(['cost' => 0, 'impressions' => 120, 'clicks' => 0, 'installs' => 0]))->toBeFalse();
});

it('NO descarta una card con clicks reales aunque el resto sea 0', function () {
    expect(esSinActividad(['cost' => 0, 'impressions' => 0, 'clicks' => 3, 'installs' => 0]))->toBeFalse();
});

it('NO descarta una card con installs reales aunque el resto sea 0', function () {
    expect(esSinActividad(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 2]))->toBeFalse();
});

// Resultados sin gasto (2026-12-02): sin costo ni installs pero con NC u
// órdenes de AppsFlyer -- ya no se descartan, entran al reparto (sheet).
it('NO descarta un anuncio sin gasto con NC de AppsFlyer', function () {
    expect(esSinActividad(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 0, 'newCustomers' => 2, 'orders' => 0]))->toBeFalse();
});

it('NO descarta un anuncio sin gasto con recompras de AppsFlyer', function () {
    expect(esSinActividad(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 0, 'newCustomers' => 0, 'orders' => 54]))->toBeFalse();
});

it('marca como resultado sin gasto solo lo que no tiene gasto y sí tiene NC u órdenes', function () {
    expect(ImportadorDatos::esResultadoSinGasto(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 0, 'newCustomers' => 3, 'orders' => 45]))->toBeTrue()
        ->and(ImportadorDatos::esResultadoSinGasto(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 0, 'newCustomers' => 0, 'orders' => 0]))->toBeFalse()
        ->and(ImportadorDatos::esResultadoSinGasto(['cost' => 12.5, 'impressions' => 900, 'clicks' => 4, 'installs' => 0, 'newCustomers' => 3, 'orders' => 0]))->toBeFalse()
        ->and(ImportadorDatos::esResultadoSinGasto(['cost' => 0, 'impressions' => 0, 'clicks' => 0, 'installs' => 5, 'newCustomers' => 1, 'orders' => 0]))->toBeFalse();
});
