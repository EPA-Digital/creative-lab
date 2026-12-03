<?php

use App\Services\Ingesta\EnriquecedorCostosMeta;
use App\Services\Ingesta\ImagenCacheService;
use App\Services\Ingesta\MetaApiClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Qué anuncios sin gasto reporta Meta en el mes (2026-12-03): pide
 * `actions` y sigue la paginación -- sin la página 2 se perdían anuncios.
 */
it('pide acciones, sigue la paginación y devuelve los anuncios que Meta reporta', function () {
    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['data' => [['ad_id' => '2', 'spend' => '0']], 'paging' => ['next' => 'x', 'cursors' => ['after' => 'c1']]])
        ->push(['data' => [['ad_id' => '4', 'spend' => '0']]])]);

    $r = (new EnriquecedorCostosMeta(new MetaApiClient('token'), new ImagenCacheService))
        ->reportadosEnRango('123', ['2', '3', '4'], '2026-11-01', '2026-11-30');

    expect($r)->toEqualCanonicalizing(['2', '4']);
    Http::assertSent(fn (Request $q) => str_contains(urldecode($q->url()), 'actions') && str_contains(urldecode($q->url()), 'after=c1'));
});

it('si Meta falla, da la tanda por reportada para no perder venta real', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => '(#4) Application request limit reached']], 400)]);

    $r = (new EnriquecedorCostosMeta(new MetaApiClient('token'), new ImagenCacheService))
        ->reportadosEnRango('123', ['2', '3'], '2026-11-01', '2026-11-30');

    expect($r)->toEqualCanonicalizing(['2', '3']);
});
