<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule::command('importar:csv')->everyFiveMinutes();

// Sin {pais} -> recorre cada cuenta activa con AppsFlyer y token propio (las
// que no tienen token se saltan con aviso) y, dentro de cada una, sus países
// con apps configuradas; nunca pasa totales manuales (el comando los rechaza en ese
// modo) -- corre 1 vez al día, no hace falta más seguido: el buffer de
// atribución (5 días default) ya evita pedir datos todavía inestables, y
// nc/orders/cac/cpo de meses ya cerrados quedan protegidos por
// ImportadorDatos::resolverNcOrdersFinal (nunca se pisan sin totales nuevos).
// 05:00 CDMX = 11:00 UTC ~= 06:00 en Ecuador (UTC-5) -- ajustar si se agregan países en
// otro huso horario donde ese horario deje de tener sentido como "arranque
// del día".
Schedule::command('importar:appsflyer-api')
    ->timezone('America/Mexico_City')
    ->dailyAt('05:00') // = 11:00 UTC, mismo momento de siempre
    ->withoutOverlapping();

// meta:sincronizar-estado-ads -- 2026-08-28, pedido explícito: Meta solo
// expone ~1 semana de Activity Log hacia atrás (confirmado contra la
// cuenta real de Ecuador), así que hay que correr esto con margen de sobra
// dentro de esa ventana para no perder eventos entre corrida y corrida --
// diario, no cada 2 días, para dejar colchón si un día falla (rate limit,
// token vencido) y el día siguiente igual recupera todo sin huecos.
Schedule::command('meta:sincronizar-estado-ads')
    ->timezone('America/Mexico_City')
    ->dailyAt('05:15') // = 11:15 UTC
    ->withoutOverlapping();

// optimizaciones:sincronizar -- 2026-11-18, pedido explícito: lo que hacía el
// trigger diario de Optis_Optimizaciones.gs (7am). Meta solo guarda ~1 semana
// de Activity Log, así que diario con margen; TikTok compara contra la foto.
Schedule::command('optimizaciones:sincronizar')
    ->timezone('America/Mexico_City')
    ->dailyAt('06:00')
    ->withoutOverlapping();

// costos:sincronizar-api -- 2026-11-26, pedido explícito: gasto, impresiones y
// clicks de Meta y TikTok por anuncio desde la API, cada hora al minuto 10
// (config/costos_api.php). En producción lo dispara Cloud Scheduler
// (zx-dashboard-sincronizar-costos-cada-hora) sobre el job del mismo nombre.
Schedule::command('costos:sincronizar-api')
    ->timezone('America/Mexico_City')
    ->hourlyAt(10)
    ->withoutOverlapping();

// timeline:feriados -- 2026-12-07, pedido explícito: los feriados del año
// siguiente llegan solos al Timeline como sugeridos (los confirma EPA). Una
// vez al año, el 1 de diciembre; también hay un botón en la pestaña.
Schedule::command('timeline:feriados')
    ->timezone('America/Mexico_City')
    ->yearlyOn(12, 1, '06:30')
    ->withoutOverlapping();
