<?php

/*
 * Timeline por país (2026-12-07). Catálogos en un solo lugar: la página
 * los recibe como prop.
 */
return [
    // El cliente todavía no ve la pestaña: lo decide el equipo.
    'visible_cliente' => (bool) env('TIMELINE_VISIBLE_CLIENTE', false),

    'categorias' => [
        'feriado' => ['nombre' => 'Feriado / puente', 'color' => 'sky'],
        'ley' => ['nombre' => 'Ley seca', 'color' => 'coral'],
        'deporte' => ['nombre' => 'Deporte', 'color' => 'mint'],
        'comercial' => ['nombre' => 'Fecha comercial', 'color' => 'yellow'],
        'clima' => ['nombre' => 'Clima / catástrofe', 'color' => 'serie-2'],
        'plataforma' => ['nombre' => 'Incidente de plataforma', 'color' => 'violet', 'interna' => true],
        'presupuesto' => ['nombre' => 'Presupuesto', 'color' => 'amber', 'interna' => true],
        'estrategia' => ['nombre' => 'Estrategia / prueba', 'color' => 'serie-6', 'interna' => true],
        'promo' => ['nombre' => 'Promo del cliente', 'color' => 'serie-5'],
        'otro' => ['nombre' => 'Otro', 'color' => 'text-muted'],
    ],

    'impactos' => [
        'positivo' => 'Ayudó',
        'negativo' => 'Afectó',
        'neutro' => 'Neutro',
        'sin' => 'Sin evaluar',
    ],

    'plataformas' => ['Meta', 'TikTok', 'Google', 'ASA', 'RTB'],

    // Feriados oficiales: date.nager.at (pública, sin llave).
    'feriados_url' => 'https://date.nager.at/api/v3/PublicHolidays/{anio}/{codigo}',
];
