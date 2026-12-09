<?php

use Anthropic\Core\Exceptions\AuthenticationException;
use App\Http\Controllers\EnVivoController;
use App\Models\AsistenteConversacion;
use App\Models\AsistenteMensaje;
use App\Models\Creativo;
use App\Models\CuentaPublicitaria;
use App\Models\Pais;
use App\Models\Resultado;
use App\Models\User;
use App\Services\Asistente\AdjuntosCreativos;
use App\Services\Asistente\ClienteChat;
use App\Services\Asistente\ClienteChatAnthropic;
use App\Services\Asistente\ClienteChatConRespaldo;
use App\Services\Asistente\ConsultaNoPermitida;
use App\Services\Asistente\ContextoAsistente;
use App\Services\Asistente\HerramientasAsistente;
use App\Services\Fuentes\ControlGasto;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Asistente (chat con IA, 2026-12-04): los clientes solo consultan
 * creativos de sus países; EPA consulta todo. Los números son los mismos
 * que la pestaña Creativos.
 */
uses(RefreshDatabase::class);

/** ClienteChat falso: devuelve respuestas fijas y guarda lo que recibió. */
class ClienteChatFalso implements ClienteChat
{
    public array $llamadas = [];

    public function __construct(private array $respuestas) {}

    public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array
    {
        $this->llamadas[] = compact('system', 'mensajes', 'herramientas');
        $r = array_shift($this->respuestas);
        foreach ($r['content'] as $b) {
            if ($b['type'] === 'text') {
                $alTexto($b['text']);
            }
        }

        return $r + ['usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
    }
}

function usoDeConsulta(string $nombre, array $input = []): array
{
    return ['stop_reason' => 'tool_use', 'content' => [
        ['type' => 'thinking', 'thinking' => '', 'signature' => 'firma'],
        ['type' => 'tool_use', 'id' => 'tu_'.$nombre, 'name' => $nombre, 'input' => $input, 'caller' => null],
    ]];
}

function textoFinal(string $texto): array
{
    return ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $texto, 'citations' => null]]];
}

beforeEach(function () {
    $this->mx = Pais::create(['codigo' => 'MX', 'nombre' => 'México']);
    $this->pe = Pais::create(['codigo' => 'PE', 'nombre' => 'Perú']);
    $this->cliente = User::factory()->create(['rol' => 'cliente']);
    $this->cliente->paises()->attach($this->mx->id);
    $this->epa = User::factory()->create(['rol' => 'gerente']);
    $this->epa->paises()->attach([$this->mx->id, $this->pe->id]);

    $resultado = function (string $adId, string $arte, ?string $funnel, string $mes, array $valores) {
        $creativo = Creativo::firstOrCreate(
            ['ad_id' => $adId, 'pais_id' => $this->mx->id],
            ['nombre_comun' => $arte, 'nombre_completo' => "AD-{$arte}-{$adId}", 'plataforma' => 'meta', 'funnel' => $funnel, 'tipo_cuenta' => 'DTC'],
        );
        Resultado::create([
            'creativo_id' => $creativo->id, 'mes' => $mes, 'fecha_inicio' => "{$mes}-01", 'fecha_fin' => "{$mes}-28",
            'impressions' => 1000, 'clicks' => 10, 'installs' => 5, 'reorders' => 0, 'tiene_meta' => true, ...$valores,
        ]);
    };
    // CHIELERA tiene 2 anuncios: se suma como un solo arte (igual que la pestaña).
    $resultado('1', 'CHIELERA', 'CNV', '2026-11', ['cost' => 100, 'nc' => 10, 'orders' => 40, 'cac' => 10]);
    $resultado('2', 'CHIELERA', 'CNV', '2026-11', ['cost' => 200, 'nc' => 10, 'orders' => 60, 'cac' => 20]);
    $resultado('3', 'BARATO', 'CNV', '2026-11', ['cost' => 50, 'nc' => 10, 'orders' => 20, 'cac' => 5]);
    $resultado('4', 'SINCLASE', null, '2026-11', ['cost' => 10, 'nc' => 5, 'orders' => 5, 'cac' => 2]);
    $resultado('1', 'CHIELERA', 'CNV', '2026-10', ['cost' => 90, 'nc' => 3, 'orders' => 9, 'cac' => 30]);
});

function herramientas(User $u, string $pais = 'mexico'): HerramientasAsistente
{
    return new HerramientasAsistente(ContextoAsistente::armar($u, $pais));
}

it('un cliente solo tiene consultas de creativos y no puede pedir las de EPA', function () {
    $h = herramientas($this->cliente);

    expect(array_column($h->definiciones(), 'name'))->toBe(['meses_disponibles', 'resumen_mes', 'ranking_creativos', 'comparar_meses', 'buscar_creativos', 'creativos_vs_media', 'comparar_paises'])
        ->and(fn () => $h->ejecutar('estado_cargas', []))->toThrow(ConsultaNoPermitida::class)
        ->and(fn () => $h->ejecutar('ranking_creativos', ['pais' => 'peru', 'metrica' => 'cac', 'orden' => 'mejores']))->toThrow(ConsultaNoPermitida::class);

    expect(array_column(herramientas($this->epa)->definiciones(), 'name'))->toContain('estado_cargas', 'control_gasto', 'historial_cambios');
});

it('el ranking agrupa por arte como la pestaña y "mejor" CAC es el más bajo', function () {
    $r = herramientas($this->epa)->ejecutar('ranking_creativos', ['metrica' => 'cac', 'orden' => 'mejores']);

    // SINCLASE (5 NC) no llega al volumen mínimo de CAC (10 NC).
    expect($r['mes'])->toBe('2026-11')
        ->and(array_column($r['creativos'], 'arte'))->toBe(['BARATO', 'CHIELERA'])
        ->and($r['volumen_minimo'])->toBe(['base' => 'nc', 'valor' => 10])
        ->and($r['creativos'][1])->toMatchArray(['anuncios' => 2, 'gasto' => 300.0, 'nc' => 20, 'cac' => 15.0]);

    // Con un mínimo de NC explícito entra.
    $todos = herramientas($this->epa)->ejecutar('ranking_creativos', ['metrica' => 'cac', 'orden' => 'mejores', 'minimo_nc' => 1]);
    expect(array_column($todos['creativos'], 'arte'))->toBe(['SINCLASE', 'BARATO', 'CHIELERA']);

    // Un cliente no ve lo "Sin clasificar".
    $delCliente = herramientas($this->cliente)->ejecutar('ranking_creativos', ['metrica' => 'cac', 'orden' => 'mejores']);
    expect(array_column($delCliente['creativos'], 'arte'))->toBe(['BARATO', 'CHIELERA']);
});

it('busca un creativo y devuelve su tendencia por mes; el resumen compara con el mes anterior', function () {
    $h = herramientas($this->cliente);
    $b = $h->ejecutar('buscar_creativos', ['texto' => 'chiel']);

    expect($b['encontrados'])->toBe(1)
        ->and($b['creativos'][0]['por_mes']['2026-10']['cac'])->toBe(30.0)
        ->and($b['creativos'][0]['por_mes']['2026-11']['nc'])->toBe(20);

    $res = $h->ejecutar('resumen_mes', ['mes' => '2026-11']);
    expect($res['actual']['total'])->toMatchArray(['gasto' => 350.0, 'nc' => 30, 'cac' => 11.67])
        ->and($res['mes_anterior']['mes'])->toBe('2026-10');
});

it('responde en streaming, ejecuta las consultas y guarda la conversación', function () {
    $falso = new ClienteChatFalso([
        usoDeConsulta('ranking_creativos', ['metrica' => 'cac', 'orden' => 'mejores', 'limite' => 1]),
        textoFinal('El mejor CAC de noviembre es **BARATO** ($5.00).'),
    ]);
    $this->app->instance(ClienteChat::class, $falso);

    $respuesta = $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => '¿Cuál es el mejor creativo?', 'vista' => 'creativos']);
    $cuerpo = $respuesta->streamedContent();

    expect($respuesta->headers->get('Content-Type'))->toStartWith('text/event-stream')
        ->and($cuerpo)->toContain('event: consulta')->toContain('Ordenando creativos')->toContain('event: fin');

    // La segunda llamada lleva el resultado real de la consulta.
    $resultado = json_decode($falso->llamadas[1]['mensajes'][2]['content'][0]['content'], true);
    expect($resultado['creativos'][0]['arte'])->toBe('BARATO')
        ->and($falso->llamadas[1]['mensajes'][1]['content'][1])->not->toHaveKey('caller')
        // Las instrucciones son las del cliente.
        ->and($falso->llamadas[0]['system'][0]['text'])->toContain('solo puedes ayudar con los creativos');

    $conv = AsistenteConversacion::where('user_id', $this->cliente->id)->sole();
    expect($conv->mensajes->pluck('rol')->all())->toBe(['user', 'assistant'])
        ->and($conv->mensajes[1]->contenido)->toContain('BARATO')
        ->and($conv->mensajes[1]->consultas[0]['nombre'])->toBe('ranking_creativos');
});

it('si la IA pide una consulta de EPA para un cliente, recibe un error y no los datos', function () {
    $falso = new ClienteChatFalso([usoDeConsulta('estado_cargas'), textoFinal('Aquí solo puedo ayudarte con los creativos.')]);
    $this->app->instance(ClienteChat::class, $falso);

    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => '¿Cómo van las cargas?'])->streamedContent();

    $resultado = $falso->llamadas[1]['mensajes'][2]['content'][0];
    expect($resultado['is_error'])->toBeTrue()->and($resultado['content'])->not->toContain('cargas"')
        // Un tool_use sin argumentos se devuelve como objeto, no como lista.
        ->and($falso->llamadas[1]['mensajes'][1]['content'][1]['input'])->toBeInstanceOf(stdClass::class);
});

it('cada quien ve solo sus conversaciones', function () {
    $ajena = AsistenteConversacion::create(['user_id' => $this->epa->id, 'titulo' => 'Privada']);

    $this->actingAs($this->cliente)->getJson("/tada/pais/mexico/asistente/conversaciones/{$ajena->id}")->assertNotFound();
    // Con una conversación ajena (o borrada) empieza una nueva; la ajena no se toca.
    config(['services.anthropic.api_key' => null]);
    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'hola', 'conversacion_id' => $ajena->id])->assertOk()->streamedContent();
    expect($ajena->mensajes()->count())->toBe(0)
        ->and(AsistenteConversacion::where('user_id', $this->cliente->id)->count())->toBe(1);
    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'hola', 'conversacion_id' => 999999])->assertOk()->streamedContent();
    $this->actingAs($this->cliente)->get('/tada/pais/mexico/asistente')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Asistente')->has('conversaciones', 2));
    $this->actingAs($this->epa)->getJson('/tada/pais/mexico/asistente/conversaciones')->assertJsonPath('conversaciones.0.titulo', 'Privada');
});

/** Pregunta en modo básico (sin llave de Anthropic) y devuelve la respuesta guardada. */
function preguntaBasica(User $u, string $pregunta): string
{
    config(['services.anthropic.api_key' => null]);
    test()->actingAs($u)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => $pregunta])->streamedContent();

    return AsistenteConversacion::where('user_id', $u->id)->latest('id')->first()->mensajes()->where('rol', 'assistant')->reorder('id', 'desc')->value('contenido');
}

it('sin llave de Anthropic responde en modo básico con los datos del dashboard', function () {
    $ranking = preguntaBasica($this->cliente, '¿Cuáles son los 2 mejores creativos por CAC de noviembre 2026?');
    expect($ranking)->toContain('Mejores creativos por **CAC**')->toContain('| 1 | BARATO |')->toContain('| 2 | CHIELERA |')->toContain('$15.00')
        ->not->toContain('SINCLASE');

    $busqueda = preguntaBasica($this->cliente, '¿Cómo le fue a CHIELERA?');
    expect($busqueda)->toContain('**CHIELERA**')->toContain('octubre 2026')->toContain('$30.00');

    $resumen = preguntaBasica($this->cliente, 'Resumen de noviembre 2026');
    expect($resumen)->toContain('Gasto: $350.00')->toContain('vs octubre 2026');

    // Un cliente que pide algo de EPA recibe la negativa, no los datos.
    expect(preguntaBasica($this->cliente, '¿Cómo quedaron las cargas?'))->toContain('no está disponible para tu usuario');

    // EPA sí ve las cargas.
    expect(preguntaBasica($this->epa, '¿Cómo quedaron las últimas cargas?'))->toContain('no tiene cargas registradas');

    // Algo que no entiende: explica qué sí puede responder.
    expect(preguntaBasica($this->cliente, 'hola'))->toContain('modo básico');
});

it('compara el mejor creativo entre dos meses, por etapa o "el 1" de cada mes', function () {
    Creativo::create(['ad_id' => '5', 'pais_id' => $this->mx->id, 'nombre_comun' => 'OCTUBRE-TOP', 'nombre_completo' => 'AD-OCT', 'plataforma' => 'tiktok', 'funnel' => 'CNV', 'tipo_cuenta' => 'DTC'])
        ->resultados()->create(['mes' => '2026-10', 'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-31', 'cost' => 120, 'impressions' => 5000, 'clicks' => 100, 'installs' => 20, 'nc' => 12, 'orders' => 30, 'reorders' => 0, 'cac' => 10, 'tiene_meta' => true]);

    $porEtapa = preguntaBasica($this->cliente, '¿Cuál fue el mejor creativo de nov vs oct?');
    expect($porEtapa)->toContain('**octubre 2026** contra **noviembre 2026**')
        ->toContain('**Conversion** (gana el menor CAC')
        ->toContain('En octubre 2026 fue **OCTUBRE-TOP**')
        ->toContain('En noviembre 2026 fue **BARATO**')
        // La métrica que decide va primero en las diferencias.
        ->toContain('Principal diferencia (noviembre 2026 vs octubre 2026): CAC $5.00 vs $10.00 (-50%)');

    // "El 1" de cada mes, en general, en la misma conversación.
    $conv = AsistenteConversacion::where('user_id', $this->cliente->id)->latest('id')->first();
    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'Compara el 1 de octubre vs el 1 de noviembre', 'conversacion_id' => $conv->id])->streamedContent();
    $general = $conv->mensajes()->where('rol', 'assistant')->reorder('id', 'desc')->value('contenido');
    expect($general)->toContain('Comparo el mejor creativo de **octubre 2026** contra **noviembre 2026** en México (gana el menor CAC')
        ->not->toContain('**Conversion**');
});

it('muestra con su imagen los creativos que menciona la respuesta', function () {
    config(['services.anthropic.api_key' => null]);
    Creativo::where('ad_id', '3')->update(['imagen_url' => 'https://cdn.example.com/barato.jpg']);

    $cuerpo = test()->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => '¿Cuáles son los 2 mejores creativos por CAC de noviembre 2026?'])->streamedContent();
    // La URL viaja escapada en el JSON del evento.
    expect($cuerpo)->toContain('"creativos":[{')->toContain('cdn.example.com');

    $conv = AsistenteConversacion::where('user_id', $this->cliente->id)->latest('id')->first();
    $mensaje = $conv->mensajes()->where('rol', 'assistant')->sole();
    $barato = Creativo::where('ad_id', '3')->value('id');
    expect($mensaje->creativos)->toHaveCount(2)->and($mensaje->creativos[0]['id'])->toBe($barato);

    // Al reabrir la conversación vuelven con su imagen.
    $this->actingAs($this->cliente)->getJson("/tada/pais/mexico/asistente/conversaciones/{$conv->id}")
        ->assertJsonPath('mensajes.1.creativos.0.arte', 'BARATO')
        ->assertJsonPath('mensajes.1.creativos.0.imagen', 'https://cdn.example.com/barato.jpg')
        ->assertJsonPath('mensajes.1.creativos.1.arte', 'CHIELERA')
        // Con las métricas con que respondió la consulta.
        ->assertJsonPath('mensajes.1.creativos.0.metricas.gasto', fn ($v) => is_numeric($v));
});

it('guarda las métricas principales de cada creativo adjunto', function () {
    $candidatos = AdjuntosCreativos::candidatos(['creativos' => [
        ['id' => 7, 'arte' => 'BARATO', 'gasto' => 442.46, 'nc' => 87, 'cac' => 5.09, 'ctr' => 0.22, 'cpm' => 3.1, 'plataforma' => 'tiktok', 'ordenes' => null],
    ]]);
    $guardados = AdjuntosCreativos::paraGuardar($candidatos, [7]);

    expect($guardados)->toBe([['id' => 7, 'metricas' => ['gasto' => 442.46, 'nc' => 87, 'cac' => 5.09, 'ctr' => 0.22]]])
        // Los mensajes viejos solo guardaban IDs: siguen abriendo.
        ->and(AdjuntosCreativos::ids([7, ['id' => 8, 'metricas' => []]]))->toBe([7, 8])
        ->and(AdjuntosCreativos::enOrden([7], [7 => ['id' => 7, 'arte' => 'BARATO']]))->toBe([['id' => 7, 'arte' => 'BARATO', 'metricas' => []]]);
});

it('solo adjunta los creativos que la respuesta nombra', function () {
    $candidatos = [['id' => 1, 'arte' => 'BARATO'], ['id' => 2, 'arte' => 'CHIELERA'], ['id' => 3, 'arte' => 'OTRO']];

    expect(AdjuntosCreativos::mencionados($candidatos, 'CHIELERA le ganó a barato'))->toBe([2, 1]);
});

it('compara los totales de dos meses y empieza por la métrica que se pregunta', function () {
    $r = preguntaBasica($this->cliente, '¿Cuál fue el gasto que tuvimos de octubre 2026 vs noviembre 2026?');

    expect($r)->toContain('**México: noviembre 2026 vs octubre 2026**')
        ->toContain('Gasto de noviembre 2026: **$350.00** contra $90.00 en octubre 2026 (+288.9%)')
        ->toContain('| Métrica | Octubre 2026 | Noviembre 2026 | Cambio |');
});

it('"el mejor" pide uno solo y "los mejores" la lista', function () {
    $uno = preguntaBasica($this->cliente, 'Me puedes mostrar el mejor creativo de noviembre 2026, hablando de mejor cac');
    expect($uno)->toStartWith('El mejor creativo por **CAC** en **México**, noviembre 2026, fue **BARATO**')
        ->not->toContain('| # |');
    expect(AsistenteConversacion::where('user_id', $this->cliente->id)->latest('id')->first()->mensajes()->where('rol', 'assistant')->value('creativos'))->toHaveCount(1);

    expect(preguntaBasica($this->cliente, '¿Cuáles son los mejores creativos de noviembre 2026 por CAC?'))->toContain('| 2 | CHIELERA |');
    expect(preguntaBasica($this->cliente, 'Los 1 peores por CAC de noviembre 2026'))->toContain('El peor creativo por **CAC**');
});

/** Claude que falla siempre con el error dado; cuenta cuántas veces lo llamaron. */
function iaQueFalla(Throwable $error): object
{
    return new class($error) extends ClienteChatAnthropic
    {
        public int $llamadas = 0;

        public function __construct(private Throwable $error) {}

        public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array
        {
            $this->llamadas++;
            throw $this->error;
        }
    };
}

it('si Anthropic rechaza la llave responde el modo básico y deja de intentarlo un rato', function () {
    config(['services.anthropic.api_key' => 'llave-de-prueba']);
    $rechazo = new AuthenticationException(new Request('POST', 'https://api.example.test/v1/messages'), new Response(401));
    $ia = iaQueFalla($rechazo);
    $this->app->instance(ClienteChatAnthropic::class, $ia);

    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'Resumen de noviembre 2026'])->streamedContent();
    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'Resumen de octubre 2026'])->streamedContent();

    $respuestas = AsistenteMensaje::where('rol', 'assistant')->pluck('contenido');
    expect($respuestas)->toHaveCount(2)
        ->and($respuestas[0])->toContain('**México, noviembre 2026**')->not->toContain('servicio de IA')
        ->and($ia->llamadas)->toBe(1)
        ->and(ClienteChatConRespaldo::iaDisponible())->toBeFalse();
    $this->actingAs($this->cliente)->get('/tada/pais/mexico/asistente')->assertInertia(fn ($p) => $p->where('asistenteConIa', false));
});

it('si Anthropic no responde un momento, esa vez contesta el modo básico y la siguiente vuelve a intentar', function () {
    config(['services.anthropic.api_key' => 'llave-de-prueba']);
    $ia = iaQueFalla(new RuntimeException('timeout'));
    $this->app->instance(ClienteChatAnthropic::class, $ia);

    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'Resumen de noviembre 2026'])->streamedContent();
    $this->actingAs($this->cliente)->post('/tada/pais/mexico/asistente/preguntar', ['pregunta' => 'Resumen de octubre 2026'])->streamedContent();

    expect($ia->llamadas)->toBe(2)->and(ClienteChatConRespaldo::iaDisponible())->toBeTrue();
});

it('EPA: campañas que se apagaron o encendieron según su gasto diario', function () {
    $this->app->instance(ControlGasto::class, new class extends ControlGasto
    {
        public function armar(int $paisId, string $pais, ?string $al = null, ?CarbonImmutable $hoy = null): array
        {
            $fechas = ['2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30'];
            $serie = fn (array $gastos) => array_map(fn ($g) => [$g, 0, 0, 0, 0], $gastos);
            $campania = fn (string $nombre, array $gastos) => ['k' => $nombre, 'campania' => $nombre, 'nombre' => null, 'medio' => 'meta', 'funnel' => 'CNV', 'status' => null, 'responsable' => null, 'budget' => null, 'serie' => $serie($gastos)];

            return [
                'alertasCuenta' => [], 'fechas' => $fechas, 'corte' => '2026-11-30', 'ultimoCosto' => '2026-11-30', 'ultimoAf' => '2026-11-30',
                'plan' => null, 'revisadas' => (object) [],
                'campanias' => [
                    $campania('SIEMPRE', [10, 10, 10, 10, 10, 10, 30]),
                    $campania('APAGADA', [5, 5, 5, 5, 5, 0, 0]),
                    $campania('NUEVA', [0, 0, 0, 0, 0, 0, 20]),
                    [...$campania('PAN_DTC_EPA_FB-AWARENESS-INT', [8, 8, 8, 8, 8, 8, 8]), 'budget' => 400.0, 'daily' => 12.0],
                ],
            ];
        }
    });

    // Una campaña en singular: solo ella, no el reporte completo.
    $una = preguntaBasica($this->epa, '¿Cuánto presupuesto está gastando esta campaña, FB-AWARENESS-INT?');
    expect($una)->toStartWith('**PAN_DTC_EPA_FB-AWARENESS-INT** (Meta · Conversion), al 30 de noviembre:')
        ->toContain('Gasto del mes: **$56.00** de un budget de $400.00 (14% usado)')
        ->toContain('Daily planeado: $12.00')
        ->toContain('gasto de hoy de FB-AWARENESS-INT')
        ->not->toContain('SIEMPRE')->not->toContain('APAGADA');

    $cambios = preguntaBasica($this->epa, '¿Alguna campaña se apagó o encendió de manera reciente?');
    expect($cambios)->toContain('**Dejaron de gastar (1)**')->toContain('APAGADA (meta): último gasto el 28 de noviembre')
        ->toContain('**Empezaron a gastar (1)**')->toContain('NUEVA (meta): empezó a gastar el 30 de noviembre')
        ->not->toContain('SIEMPRE');

    // Un cliente no ve control de gasto.
    expect(preguntaBasica($this->cliente, '¿Alguna campaña se apagó?'))->toContain('no está disponible para tu usuario');
});

it('EPA: el gasto de hoy sale de las plataformas, por campaña y contra ayer a la misma hora', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 18:47', 'UTC'));
    [$hoy] = EnVivoController::fechas('hoy');
    [$ayer] = EnVivoController::fechas('ayer');
    $cuenta = CuentaPublicitaria::create(['pais_id' => $this->mx->id, 'plataforma' => 'tiktok', 'id_externo' => '1', 'nombre' => 'MX TikTok', 'tipo' => 'tada']);
    $anuncio = fn (string $fecha, string $id, string $nombre, float $costo) => DB::table('plataforma_anuncios_diario')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'cuenta_publicitaria_id' => $cuenta->id, 'plataforma' => 'tiktok', 'fecha' => $fecha,
        'campania_id' => $id, 'campania' => $nombre, 'anuncio_id' => $id.'-a', 'costo' => $costo, 'impresiones' => 10000, 'clicks' => 150, 'actualizado_en' => '2026-12-04 18:47:04',
    ]);
    $hora = fn (string $fecha, int $h, string $id, string $nombre, float $costo) => DB::table('plataforma_campanias_hora')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'cuenta_publicitaria_id' => $cuenta->id, 'plataforma' => 'tiktok', 'fecha' => $fecha, 'hora' => $h,
        'campania_id' => $id, 'campania' => $nombre, 'costo' => $costo,
    ]);
    $anuncio($hoy, 'c1', 'MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART', 300);
    $anuncio($hoy, 'c2', 'MEX_DTC_TAD_AWA_EPA_TKT-AWARENESS', 100);
    $hora($hoy, 11, 'c1', 'MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART', 300);
    $hora($ayer, 10, 'c1', 'MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART', 200);
    $hora($ayer, 20, 'c1', 'MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART', 150);

    $todo = preguntaBasica($this->epa, '¿Cuál es el gasto de hoy?');
    expect($todo)->toContain('Gasto de hoy de **México**: **$400.00** (datos de las plataformas al 4 de diciembre, 12:47 hora CDMX)')
        ->toContain('| MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART | Tiktok | $300.00 | 1.50% |');

    $una = preguntaBasica($this->epa, 'Podrías darme el gasto de hoy para la campaña MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART');
    expect($una)->toStartWith('Gasto de hoy de **MEX_DTC_TAD_CNV_EPA_TKT-CONVERSION-AND-SMART** (Tiktok): **$300.00**')
        ->toContain('Ayer a la misma hora (hasta las 11:59) iban $200.00 (+50.0% hoy); ayer cerró en $350.00.')
        ->not->toContain('| Campaña |');

    expect(preguntaBasica($this->epa, 'gasto de hoy de la campaña "NO-EXISTE"'))->toContain('No encontré gasto hoy en **México** para una campaña con "NO-EXISTE"');
    expect(preguntaBasica($this->cliente, '¿Cuál es el gasto de hoy?'))->toContain('no está disponible para tu usuario');
});

it('EPA: "¿cuánto gastamos el 4 de diciembre?" siendo 4 da lo que va de hoy, y avisa si el día de la semana no cuadra', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-04 18:47', 'UTC')); // viernes
    [$hoy] = EnVivoController::fechas('hoy');
    $cuenta = CuentaPublicitaria::create(['pais_id' => $this->mx->id, 'plataforma' => 'tiktok', 'id_externo' => '1', 'nombre' => 'MX TikTok', 'tipo' => 'tada']);
    DB::table('plataforma_anuncios_diario')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'cuenta_publicitaria_id' => $cuenta->id, 'plataforma' => 'tiktok', 'fecha' => $hoy,
        'campania_id' => 'c1', 'campania' => 'MEX_DTC_TAD_CNV_EPA_TKT', 'anuncio_id' => 'c1-a', 'costo' => 400, 'impresiones' => 10000, 'clicks' => 150, 'actualizado_en' => '2026-12-04 18:47:04',
    ]);

    expect(preguntaBasica($this->epa, '¿Cuánto gastamos el 4 de diciembre?'))->toContain('Gasto de hoy de **México**: **$400.00**')->not->toContain('_Ojo');
    // El 4 de diciembre de 2026 es viernes: se responde por el 4 y se avisa cuál fue el jueves.
    expect(preguntaBasica($this->epa, '¿Cuánto gastamos el jueves 4 de diciembre?'))
        ->toStartWith('_Ojo: el 4 de diciembre fue viernes; el jueves fue el 3 de diciembre.')
        ->toContain('Gasto de hoy de **México**: **$400.00**');
});

it('EPA: el gasto de un día concreto toma por medio la primera fuente con datos', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 16:00', 'UTC'));
    $dia = '2026-12-06';
    $cp = CuentaPublicitaria::create(['pais_id' => $this->mx->id, 'plataforma' => 'meta', 'id_externo' => '7', 'nombre' => 'MX Meta', 'tipo' => 'tada']);
    $medios = fn (string $medio, string $origen, string $campania, float $costo) => DB::table('medios_diario')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'fecha' => $dia, 'medio' => $medio, 'medio_original' => $medio, 'origen' => $origen,
        'campania' => $campania, 'costo' => $costo, 'impresiones' => 1000, 'clicks' => 10,
    ]);
    // TikTok: viene en el CSV de data.medios y también en Diario (API) -> manda el CSV.
    $medios('tiktok', 'csv', 'MEX_DTC_TAD_CNV_EPA_TKT-X', 120);
    $medios('tiktok', 'api', 'MEX_DTC_TAD_CNV_EPA_TKT-X-API', 999);
    // Meta: sin CSV ni captura -> En vivo.
    DB::table('plataforma_anuncios_diario')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'cuenta_publicitaria_id' => $cp->id, 'plataforma' => 'meta', 'fecha' => $dia,
        'campania_id' => 'm1', 'campania' => 'MEX_BRD_MLM_AWA_EPA_FB-X', 'anuncio_id' => 'a1', 'costo' => 80, 'impresiones' => 5000, 'clicks' => 50, 'actualizado_en' => '2026-12-07 05:00:00',
    ]);
    // Google: solo en Diario (medios_diario de la API).
    $medios('google-ads', 'api', 'MEX_DTC_TAD_CON_EPA_AW-X', 30);
    // Apple Search Ads: solo capturado a mano en Medios data.
    DB::table('medios_gasto_manual')->insert(['cuenta_id' => 1, 'pais_id' => $this->mx->id, 'medio' => 'Apple Search Ads', 'fecha' => $dia, 'gasto' => 15]);

    $r = preguntaBasica($this->epa, '¿cuál fue el costo total del día 6 de dic?');
    expect($r)->toContain('Gasto total del **6 de diciembre** en **México**: **$245.00** USD')
        ->toContain('TikTok $120.00')->not->toContain('$999')
        ->toContain('De eso, $80.00 son campañas BRD.')
        ->toContain('TikTok: Medios data (CSV)')->toContain('Meta: En vivo')->toContain('Google Ads: Diario')->toContain('Apple Search Ads: Medios data (captura)');

    // Otras formas de decir la fecha, y un día sin gasto.
    expect(preguntaBasica($this->epa, 'cuanto gastamos el 06/12'))->toContain('**$245.00**');
    expect(preguntaBasica($this->epa, 'gasto total del 2 de diciembre'))->toContain('No hay gasto registrado el **2 de diciembre**');
    expect(preguntaBasica($this->cliente, 'costo total del 6 de dic'))->toContain('no está disponible para tu usuario');
});

it('EPA: compara varios días con su gasto y resultados Paid, y dice cuál fue el mejor', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 16:00', 'UTC'));
    $gasto = fn (string $fecha, string $campania, float $costo) => DB::table('medios_diario')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'fecha' => $fecha, 'medio' => 'meta', 'medio_original' => 'meta', 'origen' => 'csv',
        'campania' => $campania, 'costo' => $costo, 'impresiones' => 1000, 'clicks' => 10,
    ]);
    $af = fn (string $fecha, string $fuente, int $nc, int $ordenes) => DB::table('fuentes_appsflyer')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'fecha' => $fecha, 'app' => 'app', 'media_source' => 'x', 'campania' => 'x',
        'installs' => $nc * 2, 'nc' => $nc, 'recompras' => $ordenes - $nc, 'ordenes' => $ordenes, 'fuente_final' => $fuente, 'canal' => 'Facebook Ads',
    ]);
    $gasto('2026-12-04', 'MEX_DTC_TAD_CNV_EPA_FB-X', 100);
    $gasto('2026-12-05', 'MEX_DTC_TAD_CNV_EPA_FB-X', 300);
    $gasto('2026-12-05', 'MEX_BRD_MLM_AWA_EPA_FB-X', 50); // BRD: cuenta en el gasto, no en el CAC
    $gasto('2026-12-06', 'MEX_DTC_TAD_CNV_EPA_FB-X', 90);
    $af('2026-12-04', 'TADA PERFORMANCE', 10, 20);
    $af('2026-12-05', 'TADA PERFORMANCE', 20, 30);
    $af('2026-12-05', 'ORGANIC', 500, 900); // no es Paid
    // El 6 todavía no tiene AppsFlyer.

    $r = preguntaBasica($this->epa, 'dame un resumen de como nos fue los dias 4, 5 y 6 de dic compara cada dia y dime cual fue el mejor');
    expect($r)->toStartWith('El mejor día fue el **4 de diciembre**: el CAC más bajo ($10.00) con 10 NC.')
        ->toContain('El que trajo más NC fue el 5 de diciembre (20), pero más caro (CAC $15.00).')
        ->toContain('| 5 de diciembre | $350.00 | $300.00 | 20 | 30 | $15.00 | $10.00 |')
        ->toContain('| 6 de diciembre | $90.00 | $90.00 | — | — | — | — |')
        ->toContain('Sin datos de AppsFlyer todavía: 6 de diciembre. AppsFlyer llega hasta el 5 de diciembre.');

    // Rango y un solo día.
    expect(preguntaBasica($this->epa, 'compara del 4 al 5 de diciembre'))->toStartWith('El mejor día fue el **4 de diciembre**');
    expect(preguntaBasica($this->epa, '¿cómo nos fue el 5 de dic?'))
        ->toContain('Así nos fue el **5 de diciembre** en **México**: gasto **$350.00** ($300.00 de performance, sin BRD), **20 NC**, 30 órdenes y 40 installs Paid; CAC $15.00');
});

it('EPA: "¿cuánto gastamos el fin de semana?" da el total del viernes al domingo, sin necesitar el mes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 16:00', 'UTC')); // lunes
    foreach (['2026-12-03' => 999, '2026-12-04' => 100, '2026-12-05' => 350, '2026-12-06' => 90] as $fecha => $costo) {
        DB::table('medios_diario')->insert([
            'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'fecha' => $fecha, 'medio' => 'meta', 'medio_original' => 'meta', 'origen' => 'csv',
            'campania' => $fecha === '2026-12-05' ? 'MEX_BRD_MLM_AWA_EPA_FB-X' : 'MEX_DTC_TAD_CNV_EPA_FB-X', 'costo' => $costo, 'impresiones' => 0, 'clicks' => 0,
        ]);
    }

    foreach (['Me podrías decir cuánto gastamos el fin de semana 4, 5 y 6', '¿cuánto gastamos el fin de semana?'] as $pregunta) {
        expect(preguntaBasica($this->epa, $pregunta))
            ->toStartWith('Gastamos **$540.00** USD en **México** el fin de semana (viernes 4 de diciembre al domingo 6 de diciembre) ($190.00 de performance, sin BRD).')
            ->not->toContain('El mejor día')->not->toContain('noviembre');
    }
    expect(preguntaBasica($this->epa, 'cuanto gastamos del 4 al 6'))->toStartWith('Gastamos **$540.00** USD en **México** del 4 de diciembre al 6 de diciembre');

    // En pleno sábado, "el fin de semana" es el que va (viernes y sábado).
    $this->travelTo(CarbonImmutable::parse('2026-12-05 20:00', 'UTC'));
    expect(preguntaBasica($this->epa, '¿cuánto gastamos el fin de semana?'))->toContain('el fin de semana (viernes 4 de diciembre al sábado 5 de diciembre)');
});

it('"el mejor" sin métrica responde por volumen y por costo; con métrica, solo esa', function () {
    $doble = preguntaBasica($this->cliente, '¿Cuál fue el mejor creativo de noviembre 2026?');
    expect($doble)->toContain('**Por volumen (NC)**')->toContain('El mejor creativo por **NC** en **México**, noviembre 2026, fue **CHIELERA**')
        ->toContain('**Por costo (CAC)**')->toContain('El mejor creativo por **CAC** en **México**, noviembre 2026, fue **BARATO**');

    // Con la métrica (y un error de dedo): una respuesta, la métrica al frente.
    expect(preguntaBasica($this->cliente, '¿Cuántos new costumers trajo el mejor creativo de noviembre 2026?'))
        ->toStartWith('El mejor creativo por **NC**')->toContain('NC **20**')->not->toContain('Por costo');

    // Vacío por volumen mínimo: se explica.
    Creativo::create(['ad_id' => '9', 'pais_id' => $this->mx->id, 'nombre_comun' => 'TIKTOKITO', 'nombre_completo' => 'AD-TT', 'plataforma' => 'tiktok', 'funnel' => 'CNV', 'tipo_cuenta' => 'DTC'])
        ->resultados()->create(['mes' => '2026-11', 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30', 'cost' => 30, 'impressions' => 1000, 'clicks' => 10, 'installs' => 5, 'nc' => 3, 'orders' => 3, 'reorders' => 0, 'cac' => 10, 'tiene_meta' => true]);
    expect(preguntaBasica($this->cliente, 'El mejor creativo de tiktok por CAC de noviembre 2026'))
        ->toContain('Hay 1 creativo con dato, pero no llegó a 10 NC');
});

/** ControlGasto falso con campañas y alertas dadas. */
function controlGastoFalso(array $campanias, array $alertas = []): void
{
    app()->instance(ControlGasto::class, new class($campanias, $alertas) extends ControlGasto
    {
        public function __construct(private array $c, private array $a) {}

        public function armar(int $paisId, string $pais, ?string $al = null, ?CarbonImmutable $hoy = null): array
        {
            return [
                'alertasCuenta' => $this->a, 'fechas' => ['2026-12-01', '2026-12-02', '2026-12-03'], 'corte' => '2026-12-03', 'ultimoCosto' => '2026-12-03', 'ultimoAf' => '2026-12-03',
                'plan' => ['inicio' => '2026-12-01', 'fin' => '2026-12-31', 'metas' => null], 'revisadas' => (object) [], 'campanias' => $this->c,
            ];
        }
    });
}

it('EPA: alertas agrupadas por campaña, con su nombre corto y sin la tabla de campañas', function () {
    $c = fn (string $campania, ?string $nombre) => ['k' => $campania, 'campania' => $campania, 'nombre' => $nombre, 'medio' => 'meta', 'funnel' => 'AWA', 'status' => null, 'responsable' => null, 'budget' => null, 'daily' => null, 'serie' => [[5, 0, 0, 0, 0], [5, 0, 0, 0, 0], [5, 0, 0, 0, 0]]];
    $a = fn (string $campania, string $titulo) => ['clave' => uniqid(), 'tipo' => 'sobre_plan', 'fecha' => '2026-12-03', 'medio' => 'meta', 'campania' => $campania, 'titulo' => $titulo];
    controlGastoFalso(
        [$c('PAN_DTC_EPA_FB-AWA-INT-V2', 'FB-AWARENESS-INT'), $c('PAN_DTC_EPA_TKT-CONVERSION-SMART', null)],
        [$a('PAN_DTC_EPA_FB-AWA-INT-V2', 'Presupuesto sobre lo planeado +75%'), $a('PAN_DTC_EPA_FB-AWA-INT-V2', 'Presupuesto sobre lo planeado +250%'), $a('PAN_DTC_EPA_TKT-CONVERSION-SMART', 'Subió la base +40%')],
    );

    $r = preguntaBasica($this->epa, '¿Qué alertas de control de gasto hay?');
    expect($r)->toContain('3 alertas en 2 campañas:')
        ->toContain('- **FB-AWARENESS-INT** (meta): Presupuesto sobre lo planeado +250% · 2 alertas')
        ->toContain('- **TKT-CONVERSION-SMART** (meta): Subió la base +40%')
        ->not->toContain('Campañas con más gasto')->not->toContain('PAN_DTC');
});

it('EPA: lo que una campaña debe gastar hoy, resuelta por su nombre corto del Daily', function () {
    controlGastoFalso([['k' => 'x', 'campania' => 'PAN_DTC_EPA_FB-AWA-INT-V2', 'nombre' => 'FB-AWARENESS-INT', 'medio' => 'meta', 'funnel' => 'AWA', 'status' => 'ACTIVA', 'responsable' => null, 'budget' => 400.0, 'daily' => 12.0, 'serie' => [[10, 0, 0, 0, 0], [10, 0, 0, 0, 0], [10, 0, 0, 0, 0]]]]);
    $planId = DB::table('daily_planes')->insertGetId(['cuenta_id' => 1, 'pais_id' => $this->mx->id, 'mes' => '2026-12', 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-31']);
    DB::table('daily_campanias')->insert(['plan_id' => $planId, 'medio' => 'meta', 'nombre_comun' => 'FB-AWARENESS-INT', 'campania' => 'PAN_DTC_EPA_FB-AWA-INT-V2', 'campania_id' => 'c9', 'budget' => 400]);
    [$hoy] = EnVivoController::fechas('hoy');
    $cuenta = CuentaPublicitaria::create(['pais_id' => $this->mx->id, 'plataforma' => 'meta', 'id_externo' => '9', 'nombre' => 'MX Meta', 'tipo' => 'tada']);
    DB::table('plataforma_anuncios_diario')->insert([
        'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'cuenta_publicitaria_id' => $cuenta->id, 'plataforma' => 'meta', 'fecha' => $hoy,
        'campania_id' => 'c9', 'campania' => 'PAN_DTC_EPA_FB-AWA-INT-V2', 'anuncio_id' => 'a9', 'costo' => 6, 'impresiones' => 1000, 'clicks' => 5, 'actualizado_en' => now(),
    ]);

    $r = preguntaBasica($this->epa, '¿Cuál es el presupuesto que debe gastar el día de hoy la campaña de FB-AWARENESS-INT?');
    expect($r)->toStartWith('**FB-AWARENESS-INT** (Meta) debería gastar **$12.00** hoy (daily planeado en el Daily).')
        ->toContain('Hoy lleva **$6.00**')->toContain('50% de lo del día.')
        ->toContain('En el mes lleva $30.00 al 3 de diciembre.');
});

it('lote 1: glosario, plataformas, dos creativos, países y negativas al cliente', function () {
    expect(preguntaBasica($this->cliente, '¿Qué es el CAC y el CTR?'))->toContain('**CAC**: lo que cuesta conseguir un cliente nuevo')->toContain('**CTR**');

    Creativo::create(['ad_id' => '7', 'pais_id' => $this->mx->id, 'nombre_comun' => 'TIKTOKERO', 'nombre_completo' => 'AD-TT', 'plataforma' => 'tiktok', 'funnel' => 'CNV', 'tipo_cuenta' => 'DTC'])
        ->resultados()->create(['mes' => '2026-11', 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30', 'cost' => 40, 'impressions' => 1000, 'clicks' => 10, 'installs' => 5, 'nc' => 10, 'orders' => 12, 'reorders' => 0, 'cac' => 4, 'tiene_meta' => true]);
    expect(preguntaBasica($this->cliente, '¿Cómo va Meta contra TikTok en creativos?'))
        ->toContain('**Plataformas en México, noviembre 2026**: el CAC más bajo es el de **Tiktok**.');

    expect(preguntaBasica($this->cliente, 'Compara el creativo BARATO contra CHIELERA'))
        ->toContain('**BARATO** contra **CHIELERA**, noviembre 2026: el CAC más bajo es el de **BARATO**.')
        ->toContain('| CAC | $5.00 | $15.00 |');

    Creativo::create(['ad_id' => '8', 'pais_id' => $this->pe->id, 'nombre_comun' => 'PERUANO', 'nombre_completo' => 'AD-PE', 'plataforma' => 'meta', 'funnel' => 'CNV', 'tipo_cuenta' => 'DTC'])
        ->resultados()->create(['mes' => '2026-11', 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30', 'cost' => 100, 'impressions' => 1000, 'clicks' => 10, 'installs' => 5, 'nc' => 50, 'orders' => 60, 'reorders' => 0, 'cac' => 2, 'tiene_meta' => true]);
    expect(preguntaBasica($this->epa, '¿Qué país tiene mejor CAC este mes?'))
        ->toContain('el CAC más bajo es el de **Perú** ($2.00)')->toContain('| México |');

    expect(preguntaBasica($this->cliente, '¿Qué optimizaciones hizo el equipo esta semana?'))->toContain('no está disponible para tu usuario');
    expect(preguntaBasica($this->cliente, '¿Cuánto llevamos gastado en diciembre y cuánto nos queda?'))->toContain('no está disponible para tu usuario');
});

it('lote 2: contra la media, qué apagar, el porqué, Weekly, Fuentes y conjuntos', function () {
    // CHIELERA (CAC $15) contra BARATO (CAC $5), mismo grupo: Meta · DTC · Conversion.
    expect(preguntaBasica($this->cliente, '¿Qué creativos están bajo la media en noviembre 2026?'))
        ->toContain('creativos bajo la media** en **México**, noviembre 2026')->toContain('**CHIELERA**')->not->toContain('**BARATO**')
        ->toContain('misma plataforma, tipo de cuenta y etapa');
    expect(preguntaBasica($this->cliente, '¿Por qué CHIELERA sale bajo la media en noviembre 2026?'))
        ->toContain('**CHIELERA** (Meta · Conversion) está **Bajo la media** en noviembre 2026, comparado con 1 creativos')
        ->toContain('su costo por cliente nuevo');
    expect(preguntaBasica($this->cliente, '¿Qué creativos debería apagar o renovar en noviembre 2026?'))->toContain('**Candidatos a apagar o renovar**');

    expect(preguntaBasica($this->epa, 'Resume la semana pasada contra la anterior en Perú'))->toContain('Perú no tiene Weekly');
    expect(preguntaBasica($this->cliente, '¿Cuál canal trae más nuevos clientes, paid u orgánico?'))->toContain('no está disponible para tu usuario');

    // Conjuntos: lo que gastó desde la actualización anterior.
    [$hoy] = EnVivoController::fechas('hoy');
    $cuenta = CuentaPublicitaria::create(['pais_id' => $this->mx->id, 'plataforma' => 'meta', 'id_externo' => '3', 'nombre' => 'MX Meta', 'tipo' => 'tada']);
    DB::table('sincronizaciones_costos')->insert(['cuenta_id' => 1, 'iniciado_en' => now()->subMinutes(5), 'terminado_en' => now(), 'estado' => 'ok']);
    foreach ([['s1', 'CONJUNTO-A', 50, 20], ['s2', 'CONJUNTO-B', 80, 75]] as [$id, $nombre, $costo, $previo]) {
        DB::table('plataforma_anuncios_diario')->insert([
            'cuenta_id' => 1, 'pais_id' => $this->mx->id, 'cuenta_publicitaria_id' => $cuenta->id, 'plataforma' => 'meta', 'fecha' => $hoy,
            'campania_id' => 'c1', 'campania' => 'MEX_DTC_EPA_FB-CONVERSION', 'conjunto_id' => $id, 'conjunto' => $nombre, 'anuncio_id' => $id.'a',
            'costo' => $costo, 'costo_previo' => $previo, 'impresiones' => 100, 'clicks' => 1, 'actualizado_en' => now(),
        ]);
    }
    expect(preguntaBasica($this->epa, '¿Qué conjunto está gastando más en la última hora?'))
        ->toContain('El conjunto que más gastó desde la actualización anterior es **CONJUNTO-A** ($30.00)')
        ->toContain('| CONJUNTO-B | FB-CONVERSION | Meta | $5.00 | $80.00 |');
});
