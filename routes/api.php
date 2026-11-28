<?php

use App\Http\Controllers\Api\TiposCambioController;
use App\Http\Controllers\Api\VentaRealController;
use App\Http\Middleware\TokenMcpMedios;
use Illuminate\Support\Facades\Route;

// API de solo lectura para el MCP de medios (prefijo /api, sin sesión).
Route::middleware([TokenMcpMedios::class, 'throttle:60,1'])->group(function () {
    Route::get('/venta-real', [VentaRealController::class, 'index'])->name('api.venta-real');
    Route::get('/tipos-cambio', [TiposCambioController::class, 'index'])->name('api.tipos-cambio');
});
