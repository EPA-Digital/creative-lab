<?php

use App\Services\Ingesta\EnriquecedorCostosMeta;
use App\Services\Ingesta\ImagenCacheService;
use App\Services\Ingesta\MetaApiClient;
use Illuminate\Support\Facades\Http;

/**
 * Imagen de los anuncios de catálogo (2026-12-08): Meta no manda image_url
 * y su thumbnail es de 64x64. Primero la tarjeta fija del carrusel, luego
 * un producto del catálogo; la miniatura solo si no hay otra.
 */
it('los anuncios de catálogo usan la tarjeta fija, luego un producto y al final la miniatura', function () {
    Http::fake([
        '*/act_1/ads*' => Http::response(['data' => [
            // Con tarjeta fija en el carrusel.
            ['id' => 'tarjeta', 'effective_status' => 'ACTIVE', 'creative' => [
                'thumbnail_url' => 'https://cdn/miniatura-64.jpg', 'product_set_id' => 'set9',
                'object_story_spec' => ['template_data' => ['child_attachments' => [['image_hash' => 'h-tarjeta', 'static_card' => true], []]]],
            ]],
            // Sin tarjeta: el primer producto con imagen del set.
            ['id' => 'producto', 'effective_status' => 'DELETED', 'creative' => [
                'thumbnail_url' => 'https://cdn/miniatura-64.jpg', 'product_set_id' => 'set9',
                'object_story_spec' => ['template_data' => ['child_attachments' => [['name' => '{{product.name}}']]]],
            ]],
            // El set no responde: queda la miniatura.
            ['id' => 'miniatura', 'effective_status' => 'PAUSED', 'creative' => [
                'thumbnail_url' => 'https://cdn/miniatura-64.jpg', 'product_set_id' => 'set-roto',
            ]],
            // Un anuncio normal no cambia.
            ['id' => 'normal', 'effective_status' => 'ACTIVE', 'creative' => ['image_url' => 'https://cdn/normal.jpg', 'thumbnail_url' => 'https://cdn/t.jpg']],
        ]]),
        '*/act_1/adimages*' => Http::response(['data' => [['hash' => 'h-tarjeta', 'url' => 'https://cdn/tarjeta-1200.jpg']]]),
        '*/set9/products*' => Http::response(['data' => [['image_url' => null], ['image_url' => 'https://catalogo/cerveza.jpg']]]),
        '*/set-roto/products*' => Http::response(['error' => ['message' => 'sin permiso', 'code' => 10]], 400),
    ]);

    $imagenes = (new EnriquecedorCostosMeta(new MetaApiClient('token-de-prueba', 'v21.0'), new ImagenCacheService))
        ->imagenesRemotas('1', ['tarjeta', 'producto', 'miniatura', 'normal']);

    expect($imagenes)->toBe([
        'normal' => 'https://cdn/normal.jpg',
        'tarjeta' => 'https://cdn/tarjeta-1200.jpg',
        'producto' => 'https://catalogo/cerveza.jpg',
        'miniatura' => 'https://cdn/miniatura-64.jpg',
    ]);
    // Una sola petición por set, aunque lo compartan varios anuncios.
    Http::assertSentCount(4);
});
