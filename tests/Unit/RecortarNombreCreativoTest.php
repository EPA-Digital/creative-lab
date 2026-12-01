<?php

use App\Models\Creativo;

/**
 * Nombres de anuncio más largos que su columna (TikTok Panamá, 2026-12-01:
 * el nombre era todo el copy, con emojis) tronaban la carga completa.
 */
it('recorta al largo de la columna contando caracteres, no bytes', function () {
    $copy = str_repeat('Solución #001 Ahórrate $3 🍻 ', 40); // ~1,100 caracteres

    $recortado = Creativo::recortar($copy, 500);

    expect(mb_strlen($recortado))->toBe(500)
        ->and($recortado)->toBe(mb_substr($copy, 0, 500))
        ->and(mb_check_encoding($recortado, 'UTF-8'))->toBeTrue();
});

it('deja igual lo que ya cabe y respeta null', function () {
    expect(Creativo::recortar('SLIDE-24', 500))->toBe('SLIDE-24')
        ->and(Creativo::recortar(null, 255))->toBeNull();
});
