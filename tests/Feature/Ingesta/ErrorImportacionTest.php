<?php

use App\Jobs\ProcesarImportacionApi;
use App\Jobs\ProcesarImportacionCsv;
use App\Models\Importacion;
use App\Models\Pais;
use App\Models\User;
use App\Support\ErrorImportacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Errores de carga explicados para personas, pausa cuando una plataforma
 * pide esperar y "Reintentar con el mismo archivo" (2026-12-02).
 */
uses(RefreshDatabase::class);

const LIMITE_META = 'Meta Graph API (act_123/insights) respondió 403: Application request limit reached';

beforeEach(function () {
    $this->mx = Pais::create(['codigo' => 'MX', 'nombre' => 'México']);
    $this->user = User::factory()->create(['rol' => 'gerente']);
    $this->user->paises()->attach($this->mx->id);
});

function importacionFallida(Pais $pais, string $error, array $extra = []): Importacion
{
    return Importacion::create([
        'pais_id' => $pais->id, 'origen' => 'csv', 'nombre_archivo' => 'Data.csv',
        'desde' => '2026-11-01', 'hasta' => '2026-11-30',
        'nc_total_real_meta' => 7693, 'orders_total_real_meta' => 132590,
        'estado' => 'error', 'error_mensaje' => $error, 'csv_contenido' => 'a,b', ...$extra,
    ]);
}

it('explica el límite de llamadas de Meta y pide una pausa', function () {
    $e = ErrorImportacion::explicar(LIMITE_META);

    expect($e['titulo'])->toBe('Meta pidió una pausa')
        ->and($e['reintentable'])->toBeTrue()
        ->and($e['pausaMinutos'])->toBe(30)
        ->and($e['mensaje'])->not->toContain('403')
        ->and($e['detalle'])->toBe(LIMITE_META);
});

it('explica accesos vencidos, permisos, caídas y errores al guardar', function () {
    expect(ErrorImportacion::explicar('Meta Graph API (act_1/ads) respondió 400: Error validating access token: Session has expired')['reintentable'])->toBeFalse()
        ->and(ErrorImportacion::explicar('Meta Graph API (act_77/ads) respondió 400: (#200) Ad account owner has NOT grant ads_management or ads_read permission')['mensaje'])->toContain('act_77')
        ->and(ErrorImportacion::explicar('TikTok API (/report/) respondió code 40100: Too many requests')['pausaMinutos'])->toBe(10)
        ->and(ErrorImportacion::explicar('Meta Graph API (act_1/ads) sin respuesta: cURL error 28: Operation timed out')['titulo'])->toBe('Meta no respondió')
        ->and(ErrorImportacion::explicar("SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'nombre_completo'")['reintentable'])->toBeFalse();
});

it('los mensajes ya escritos para personas se muestran tal cual', function () {
    $e = ErrorImportacion::explicar('México no tiene apps de AppsFlyer configuradas -- agrégalas en Ajustes para poder importar por API.');

    expect($e['mensaje'])->toStartWith('México no tiene apps')->and($e['detalle'])->toBeNull();
});

it('el estado de una carga fallida trae la explicación y si se puede reintentar', function () {
    $imp = importacionFallida($this->mx, LIMITE_META);

    $this->actingAs($this->user)->getJson("/tada/pais/mexico/importar/estado/{$imp->id}")
        ->assertStatus(422)
        ->assertJsonPath('explicacion.titulo', 'Meta pidió una pausa')
        ->assertJsonPath('puedeReintentar', true);
});

it('durante una pausa no deja lanzar cargas nuevas y el archivo subido se conserva', function () {
    Queue::fake();
    ErrorImportacion::registrarPausa(ErrorImportacion::explicar(LIMITE_META));
    Storage::put('imports/tok.csv', 'a,b');

    $this->actingAs($this->user)->postJson('/tada/pais/mexico/importar', [
        'token' => 'tok', 'nombre_archivo' => 'Data.csv', 'desde' => '2026-11-01', 'hasta' => '2026-11-30',
    ])->assertStatus(429)->assertJsonPath('explicacion.titulo', 'Meta sigue en pausa')->assertJsonStructure(['pausaHasta']);

    Storage::assertExists('imports/tok.csv');
    Queue::assertNothingPushed();

    $this->actingAs($this->user)->get('/tada/pais/mexico/importar')
        ->assertInertia(fn ($page) => $page->where('pausaApis.plataforma', 'meta'));

    $this->travel(31)->minutes();
    expect(ErrorImportacion::pausaActiva())->toBeNull();
});

it('reintentar vuelve a correr la carga con el mismo archivo, rango y totales', function () {
    Queue::fake();
    $fallida = importacionFallida($this->mx, LIMITE_META);

    $id = $this->actingAs($this->user)->postJson("/tada/pais/mexico/importar/{$fallida->id}/reintentar")
        ->assertStatus(202)->json('importacionId');

    $nueva = Importacion::find($id);
    expect($nueva->csv_contenido)->toBe('a,b')
        ->and($nueva->desde->toDateString())->toBe('2026-11-01')
        ->and($fallida->fresh()->csv_contenido)->toBeNull();
    Queue::assertPushed(ProcesarImportacionCsv::class, fn ($job) => $job->importacionId === $id && $job->ncTotalRealMeta === 7693 && $job->nombreArchivo === 'Data.csv');

    // Ya se reintentó: la fallida no se puede volver a lanzar.
    $this->actingAs($this->user)->postJson("/tada/pais/mexico/importar/{$fallida->id}/reintentar")->assertStatus(422);
});

it('no se reintenta un error que reintentar no arregla', function () {
    Queue::fake();
    $fallida = importacionFallida($this->mx, "SQLSTATE[22001]: Data too long for column 'nombre_completo'");

    $this->actingAs($this->user)->postJson("/tada/pais/mexico/importar/{$fallida->id}/reintentar")->assertStatus(422);
    Queue::assertNothingPushed();
});

it('reintentar una carga por API encola el job de API', function () {
    Queue::fake();
    $fallida = importacionFallida($this->mx, 'AppsFlyer Master API (app x) respondió 503: Service Unavailable', ['origen' => 'appsflyer_api', 'csv_contenido' => null]);

    $this->actingAs($this->user)->postJson("/tada/pais/mexico/importar/{$fallida->id}/reintentar")->assertStatus(202);
    Queue::assertPushed(ProcesarImportacionApi::class);
});

it('el job de CSV guarda el archivo para reintentar solo si conviene', function () {
    $imp = importacionFallida($this->mx, '', ['estado' => 'procesando']);

    // Rango de dos meses -> error de uso, reintentar igual no lo arregla.
    (new ProcesarImportacionCsv($imp->id, 'mexico', '2026-10-01', '2026-11-30', null, null, null, null, 'Data.csv'))->handle();

    expect($imp->fresh()->estado)->toBe('error')->and($imp->fresh()->csv_contenido)->toBeNull();
});
