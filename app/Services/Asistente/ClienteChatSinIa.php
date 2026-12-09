<?php

namespace App\Services\Asistente;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Modo básico del Asistente (2026-12-04, pedido explícito: "mientras no
 * tengamos la key de Anthropic, que busque los datos desde el dashboard").
 *
 * Imita al modelo con reglas: en la primera vuelta reconoce qué se pregunta
 * (palabras clave) y pide UNA consulta; en la segunda arma la respuesta con
 * plantillas a partir del resultado. Usa las mismas consultas y permisos que
 * el modo con IA (HerramientasAsistente), así que un cliente tampoco puede
 * ver nada fuera de creativos.
 *
 * Cuando se configure ANTHROPIC_API_KEY, AppServiceProvider cambia a
 * ClienteChatAnthropic y esto deja de usarse.
 */
class ClienteChatSinIa implements ClienteChat
{
    private const MESES = [
        'enero' => 1, 'ene' => 1, 'febrero' => 2, 'feb' => 2, 'marzo' => 3, 'mar' => 3, 'abril' => 4, 'abr' => 4,
        'mayo' => 5, 'may' => 5, 'junio' => 6, 'jun' => 6, 'julio' => 7, 'jul' => 7, 'agosto' => 8, 'ago' => 8,
        'septiembre' => 9, 'setiembre' => 9, 'sep' => 9, 'sept' => 9, 'octubre' => 10, 'oct' => 10,
        'noviembre' => 11, 'nov' => 11, 'diciembre' => 12, 'dic' => 12,
    ];

    private const NOMBRE_MES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** Palabras en mayúsculas que no son nombres de creativos. */
    private const NO_SON_ARTES = ['CAC', 'CPO', 'CPI', 'CTR', 'CPM', 'NC', 'META', 'TIKTOK', 'GOOGLE', 'DTC', 'BRD', 'USD', 'EPA', 'AWA', 'CONS', 'CNV', 'LOY', 'MX', 'EC', 'PE', 'PA'];

    private const ETIQUETA_METRICA = [
        'cac' => 'CAC', 'nc' => 'NC', 'ordenes' => 'órdenes', 'gasto' => 'gasto', 'cpo' => 'CPO', 'cpi' => 'CPI',
        'ctr' => 'CTR', 'cpm' => 'CPM', 'installs' => 'installs', 'impresiones' => 'impresiones', 'clicks' => 'clicks',
    ];

    private const ETIQUETA_BASE = ['nc' => 'NC', 'ordenes' => 'órdenes', 'installs' => 'installs', 'impresiones' => 'impresiones'];

    /** "Mejor" o "peor" sin métrica: por volumen y por costo, según la etapa. */
    private const CRITERIOS = [
        'AWA' => ['impresiones', 'cpm'], 'CONS' => ['installs', 'cpi'], 'CNV' => ['nc', 'cac'], 'LOY' => ['ordenes', 'cpo'], '' => ['nc', 'cac'],
    ];

    public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array
    {
        $ultimo = end($mensajes);

        // Segunda vuelta: ya llegó el resultado de la consulta.
        if (is_array($ultimo['content']) && ($ultimo['content'][0]['type'] ?? null) === 'tool_result') {
            $pedidas = collect($mensajes[count($mensajes) - 2]['content'])->where('type', 'tool_use')->keyBy('id');
            $partes = [];
            foreach ($ultimo['content'] as $resultado) {
                $pedida = $pedidas[$resultado['tool_use_id'] ?? ''] ?? $pedidas->first();
                $datos = json_decode((string) $resultado['content'], true) ?? [];
                $partes[] = [
                    'nombre' => $pedida['name'],
                    'input' => (array) ($pedida['input'] ?? []),
                    'datos' => $datos,
                    'error' => ($resultado['is_error'] ?? false) ? ($datos['error'] ?? 'No pude obtener ese dato.') : null,
                ];
            }

            $pregunta = (string) collect($mensajes)->where('role', 'user')->pluck('content')->filter(fn ($c) => is_string($c))->last();

            return $this->texto($this->avisoDiaSemana($pregunta).$this->combinar($partes), $alTexto);
        }

        $pregunta = (string) $ultimo['content'];
        $esEpa = in_array('estado_cargas', array_column($herramientas, 'name'), true);
        $anteriores = collect($mensajes)->slice(0, -1)->where('role', 'user')->pluck('content')->filter(fn ($c) => is_string($c))->reverse()->implode(' ');
        [$nombre, $input] = $this->entender($pregunta, $esEpa, $anteriores);

        if ($nombre === null) {
            return $this->texto($this->ayuda($esEpa), $alTexto);
        }
        if ($nombre === '__texto') {
            return $this->texto($input, $alTexto);
        }

        // Varias consultas a la vez (mejor por volumen y por costo; plan y gasto de hoy).
        $llamadas = $nombre === '__varias' ? $input : [[$nombre, $input]];

        return [
            'stop_reason' => 'tool_use',
            'content' => array_map(fn ($l, $i) => ['type' => 'tool_use', 'id' => "basico_{$i}_".Str::random(6), 'name' => $l[0], 'input' => $l[1]], $llamadas, array_keys($llamadas)),
            'usage' => [],
        ];
    }

    // ------------------------------------------------------------ entender

    /**
     * @return array{0: ?string, 1: array<string, mixed>}
     */
    private function entender(string $pregunta, bool $esEpa, string $antes = ''): array
    {
        $t = ' '.Str::lower(Str::ascii($pregunta)).' ';
        // Lo que no dice esta pregunta se toma de las anteriores de la
        // conversación ("compara el 1 de sep vs el 1 de oct" después de un
        // ranking de Ecuador por CPO).
        $a = ' '.Str::lower(Str::ascii($antes)).' ';
        $base = array_filter(['pais' => $this->pais($t) ?? $this->pais($a), 'mes' => $this->mes($t)]);
        $sinMes = array_diff_key($base, ['mes' => 1]);

        // Glosario ("¿qué es el CAC?", "¿qué significa catálogo dinámico?").
        if (preg_match('/\\b(que es|que son|que significa|que significan|significado|que quiere decir|definicion|define)\\b/', $t) && ($glosario = $this->glosario($t))) {
            return ['__texto', $glosario];
        }
        // Varios países ("¿qué país tiene mejor CAC?", "compara Ecuador y Panamá").
        if (count($this->paisesEn($t)) >= 2 || preg_match('/\\b(que|cual) pais|entre paises|por pais|todos los paises/', $t)) {
            return ['comparar_paises', array_filter(['mes' => $base['mes'] ?? null])];
        }
        // Sobre / bajo la media, qué apagar o renovar, y el porqué de un creativo.
        $media = preg_match('/\b(sobre|arriba|encima|bajo|debajo|abajo|en) (de )?la media|(mejor|peor)(es)? que (la )?media|benchmark/', $t);
        $apagar = preg_match('/\bapagar\b|\brenovar\b|a mejorar|fatiga|cambiar (de |los )?creativ/', $t);
        if ($media || $apagar) {
            $calificacion = match (true) {
                (bool) preg_match('/\b(bajo|debajo|abajo) (de )?la media|peor(es)? que (la )?media/', $t), (bool) $apagar => 'malo',
                (bool) preg_match('/\b(sobre|arriba|encima) (de )?la media|mejor(es)? que (la )?media/', $t) => 'bueno',
                (bool) preg_match('/\ben la media/', $t) => 'promedio',
                default => null,
            };
            $nombre = $this->arte($pregunta);
            // "¿Por qué X sale bajo la media?": la explicación de ese creativo.
            if ($nombre) {
                return ['creativos_vs_media', [...$base, 'nombre' => $nombre]];
            }

            return ['creativos_vs_media', array_filter([...$base, 'calificacion' => $calificacion, 'vista' => $apagar ? 'apagar' : null])];
        }
        // Lo de un creativo por día ("el mejor creativo ayer"): los resultados son por mes.
        if (preg_match('/creativ|anuncio|\\barte\\b/', $t) && preg_match('/\\b(ayer|hoy|por dia)\\b/', $t)) {
            return $this->rankingDoble($t, $base, ['nota_dia' => true]);
        }

        // Días concretos: "cómo nos fue el 4, 5 y 6 de dic, ¿cuál fue el mejor?".
        $dias = $this->fechas($t);
        $esCreativos = (bool) preg_match('/creativ|\barte\b|anuncio/', $t) || count($this->meses($t)) >= 2;
        if (! $esCreativos && (count($dias) >= 2 || ($dias && preg_match('/resumen|como (nos )?(fue|va|le fue)|como estuvo|resultados|\bnc\b|new custom|ordenes|\bcac\b|\bcpo\b|compar|mejor|peor/', $t)))) {
            // "¿Cuánto gastamos…?" pide el gasto; "¿cuál fue el mejor?" o "cómo nos fue", la comparación.
            $soloGasto = preg_match('/gast|cost|invers|invirti/', $t) && ! preg_match('/mejor|peor|compar|como (nos )?(fue|va|le fue)|resumen|resultados|\bnc\b|\bcac\b/', $t);

            return ['comparar_dias', array_filter(['pais' => $base['pais'] ?? null, 'fechas' => $dias, 'enfoque' => $soloGasto ? 'gasto' : null, 'fin_de_semana' => str_contains($t, 'fin de semana') ?: null])];
        }

        // Lo de EPA se reconoce para todos: si un cliente lo pide, la
        // consulta le responde que no tiene acceso.
        if (preg_match('/\b(carga|cargas|cargue|importacion|importaciones|csv)\b/', $t)) {
            return ['estado_cargas', array_diff_key($base, ['mes' => 1])];
        }
        if (preg_match('/hasta que (fecha|dia)|fecha de corte|ultimo dato|datos de costo|que tan actualizad|ultima actualizacion/', $t)) {
            return ['control_gasto', [...$sinMes, 'vista' => 'cortes']];
        }
        if (preg_match('/optimizacion/', $t)) {
            return ['optimizaciones', array_filter([...$base, 'vista' => preg_match('/\\bquien/', $t) ? 'quien' : null])];
        }
        if (preg_match('/historial|quien cambio|quien modifico|\\bcambios? (hubo|se hicieron|hicieron|en)\\b|que cambios/', $t)) {
            return ['historial_cambios', array_filter([...$sinMes, 'limite' => 40, 'medio' => $this->plataforma($t), 'dias' => preg_match('/semana/', $t) ? 7 : null])];
        }
        if (preg_match('/en pausa|pausadas|pendientes?\\b|\\bstatus|estatus|inactiv/', $t)) {
            return ['control_gasto', [...$sinMes, 'vista' => 'status']];
        }
        if (preg_match('/cuanto (llevamos|van|hemos|vamos|se ha)|cuanto (nos |le )?queda|presupuesto (restante|que queda)|contra (el )?plan|vs (el )?plan|\\bmetas\\b|la meta de|daily sugerido|sugerido/', $t) && ! $this->campania($pregunta)) {
            return ['control_gasto', array_filter([...$sinMes, 'vista' => 'mes', 'medio' => $this->plataforma($t)])];
        }
        if (preg_match('/sobregir|subgir|sobre ?ejecut|sub ?ejecut|\\britmo\\b|pacing|daily ideal/', $t) && ! $this->campania($pregunta)) {
            return ['control_gasto', [...$sinMes, 'vista' => 'ritmo']];
        }
        // Campañas que se apagaron o encendieron, según su gasto diario.
        if (preg_match('/se apag|apago|apagaron|apagada|encendi|encendio|encendieron|prendi|prendieron|reactiv|dejo de gastar|dejaron de gastar|empezo a gastar|empezaron a gastar/', $t)) {
            return ['control_gasto', [...array_diff_key($base, ['mes' => 1]), 'vista' => 'cambios']];
        }
        // Conjuntos de anuncios, o lo que más gastó en la última hora.
        if (preg_match('/conjunto|\bad ?sets?\b|grupos? de anuncios|ultima hora/', $t)) {
            return ['gasto_hoy', array_filter([...$sinMes, 'dia' => 'hoy', 'agrupar' => 'conjunto', 'campania' => $this->campania($pregunta)])];
        }
        // El mejor día por campaña (Weekly diario por campaña).
        if (preg_match('/(dia|dias) con mas|mejor dia|dia (que|en que) mas/', $t)) {
            return ['weekly', array_filter([...$base, 'vista' => 'dias'])];
        }
        // Semana contra semana.
        if (preg_match('/semana pasada|semana anterior|ultima semana completa|\bweekly\b|semana contra|semana vs/', $t) && ! preg_match('/cambio|historial/', $t)) {
            return ['weekly', $sinMes];
        }
        // AppsFlyer por canal: paid contra orgánico, funnel, installs.
        if (preg_match('/\bcanal|organic|\bpaid\b|fuentes?\b|funnel de|install a|a orden|onboarding|appsflyer/', $t) && ! preg_match('/hasta que|corte/', $t)) {
            return ['fuentes', array_filter([...$base, 'vista' => match (true) {
                (bool) preg_match('/funnel|install a|a orden|onboarding/', $t) => 'funnel',
                (bool) preg_match('/medios|plataforma|coinciden/', $t) => 'af_medios',
                default => null,
            }])];
        }
        // El gasto de un día concreto ("¿cuál fue el costo total del 6 de dic?").
        // Antes caía en el resumen del mes de Creativos y respondía "no hay datos".
        $fecha = $this->fecha($t);
        $hoyCdmx = CarbonImmutable::now('America/Mexico_City')->toDateString();
        if ($fecha && preg_match('/gast|cost|invers|invirti|total|cuanto|spend/', $t) && ! preg_match('/creativ|\barte\b|anuncio/', $t)) {
            // La fecha de hoy ("el 9 de diciembre" siendo 9): lo que va del día, de las plataformas.
            return $fecha === $hoyCdmx
                ? ['gasto_hoy', array_filter(['pais' => $base['pais'] ?? null, 'dia' => 'hoy', 'campania' => $this->campania($pregunta)])]
                : ['gasto_dia', array_filter(['pais' => $base['pais'] ?? null, 'fecha' => $fecha, 'campania' => $this->campania($pregunta)])];
        }
        // Lo que una campaña DEBE gastar hoy (plan del Daily) y lo que lleva.
        $campania = $this->campania($pregunta);
        if ($campania && preg_match('/debe gastar|deberia gastar|tiene que gastar|debe de gastar|daily|planead|ideal|ritmo|pacing|presupuesto.*\\b(hoy|dia)\\b|\\b(hoy|dia)\\b.*presupuesto/', $t)) {
            $sinMes = array_diff_key($base, ['mes' => 1]);

            return ['__varias', [
                ['control_gasto', [...$sinMes, 'campania' => $campania, 'vista' => 'plan']],
                ['gasto_hoy', [...$sinMes, 'dia' => 'hoy', 'campania' => $campania]],
            ]];
        }
        // El gasto de hoy o de ayer (de las plataformas, actualizado cada hora),
        // de una campaña si la nombra.
        if (preg_match('/\b(hoy|ayer|gasto del dia|gasto diario|en este momento|ahorita)\b/', $t) && ! preg_match('/alerta/', $t)) {
            return ['gasto_hoy', array_filter([
                'pais' => $base['pais'] ?? null,
                'dia' => preg_match('/\bayer\b/', $t) && ! preg_match('/\bhoy\b/', $t) ? 'ayer' : 'hoy',
                'campania' => $this->campania($pregunta),
            ])];
        }
        // Una campaña en particular ("¿cuánto presupuesto está gastando FB-AWARENESS-INT?").
        if ($campania && preg_match('/presupuesto|budget|gast|invers|como va|rinde|resultados|alerta/', $t)) {
            return ['control_gasto', [...array_diff_key($base, ['mes' => 1]), 'campania' => $campania, 'vista' => 'campania']];
        }
        if (preg_match('/alerta/', $t)) {
            return ['control_gasto', [...array_diff_key($base, ['mes' => 1]), 'vista' => 'alertas']];
        }
        if (preg_match('/control de gasto|presupuesto|budget|ultimos 7|ultima semana/', $t)) {
            return ['control_gasto', array_diff_key($base, ['mes' => 1])];
        }
        if (preg_match('/venta real|conciliacion|cuadra|cuadran/', $t)) {
            return ['venta_real', $base];
        }
        if (preg_match('/que meses|meses (hay|disponibles|con datos)/', $t)) {
            return ['meses_disponibles', array_diff_key($base, ['mes' => 1])];
        }

        $metrica = $this->metrica($t);

        // Dos meses + creativos/mejor/posición: comparar los ganadores.
        $meses = $this->meses($t);
        $posicion = $this->posicion($t);
        $hablaDeCreativos = preg_match('/mejor|peor|top|ganador|creativo|arte|anuncio|primer|segund|tercer/', $t) || $posicion !== null;
        if (count($meses) >= 2 && $hablaDeCreativos) {
            $metrica ??= $this->metrica($a);
            // Por etapa, salvo que pida una posición o métrica concreta sin hablar del funnel.
            $porFunnel = (bool) preg_match('/funnel|etapa|cada|awareness|consideration|consideracion|conversion|loyalty/', $t)
                || ($posicion === null && $this->metrica($t) === null);

            return ['comparar_meses', array_filter([
                'pais' => $base['pais'] ?? null,
                'mes_a' => min($meses[0], $meses[1]),
                'mes_b' => max($meses[0], $meses[1]),
                'por_funnel' => $porFunnel,
                'metrica' => $porFunnel ? $this->metrica($t) : ($metrica ?? 'cac'),
                'posicion' => $posicion,
                'plataforma' => $this->plataforma($t) ?? $this->plataforma($a),
            ], fn ($v) => $v !== null)];
        }

        if (preg_match('/\b(mejor|mejores|peor|peores|top|ranking|mas alto|mas altos|mas bajo|mas bajos|mayor|mayores|menor|menores|mas caro|mas caros|mas barato|mas baratos)\b/', $t)) {
            // "El mejor/peor" sin métrica: dos respuestas, por volumen y por costo.
            if ($metrica === null && preg_match('/\\b(mejor|mejores|peor|peores|top)\\b/', $t)) {
                return $this->rankingDoble($t, $base);
            }
            $metrica ??= 'cac';
            $esCosto = in_array($metrica, ['cac', 'cpo', 'cpi', 'cpm'], true);
            $peores = preg_match('/\bpeor|\bpeores/', $t)
                || ($esCosto && preg_match('/mas alto|mayor|mas caro/', $t))
                || (! $esCosto && preg_match('/mas bajo|menor|menos/', $t));

            return ['ranking_creativos', array_filter([
                ...$base,
                'metrica' => $metrica,
                'orden' => $peores ? 'peores' : 'mejores',
                'plataforma' => $this->plataforma($t),
                'funnel' => $this->funnel($t),
                'limite' => $this->cuantos($t),
            ])];
        }

        // Meta contra TikTok.
        if (preg_match('/(meta|facebook).*(tiktok)|(tiktok).*(meta|facebook)|por plataforma|plataformas/', $t)) {
            return ['resumen_mes', [...$base, 'vista' => 'plataformas']];
        }
        // "¿Cómo le fue a Catálogo Octubre…?": un creativo, mes a mes.
        if (preg_match('/le (fue|va) (a|al)\\s+(?:creativo\\s+|arte\\s+)?(.+?)(?:\\s+en\\s+|\\s+de\\s+|\\?|$)/iu', $pregunta, $m) && mb_strlen(trim($m[3])) >= 3) {
            return ['buscar_creativos', [...$sinMes, 'texto' => trim($m[3]), 'meses' => 3]];
        }
        // Dos creativos ("compara Caballero-TADI contra Caballero-Embrujamos").
        if (preg_match('/compar/', $t) && ($par = $this->dosNombres($pregunta))) {
            return ['__varias', [
                ['buscar_creativos', [...$sinMes, 'texto' => $par[0], 'meses' => 2]],
                ['buscar_creativos', [...$sinMes, 'texto' => $par[1], 'meses' => 2]],
            ]];
        }
        if (preg_match('/\\bcreativos?\\b/', $t) && isset($base['mes'])) {
            return $this->rankingDoble($t, $base);
        }

        $arte = $this->arte($pregunta);
        if ($arte !== null) {
            return ['buscar_creativos', [...array_diff_key($base, ['mes' => 1]), 'texto' => $arte]];
        }

        // Dos meses sin hablar de creativos: comparar los totales de esos meses.
        if (count($meses) >= 2) {
            return ['resumen_mes', array_filter([
                'pais' => $base['pais'] ?? null,
                'mes' => max($meses[0], $meses[1]),
                'comparar_con' => min($meses[0], $meses[1]),
                // Solo para el formato de la respuesta (la consulta lo ignora).
                'destacar' => $metrica,
                'comparar' => true,
            ])];
        }

        if (preg_match('/resumen|como (vamos|va|fue|nos fue|le fue|quedo|estamos)|total|totales|compar|general|mes pasado|este mes|cuanto (gastamos|se gasto)/', $t) || $metrica) {
            return ['resumen_mes', array_filter([...$base, 'destacar' => $metrica, 'comparar' => (bool) preg_match('/\bvs\b|versus|compar|contra/', $t)])];
        }

        return [null, []];
    }

    private function pais(string $t): ?string
    {
        foreach (config('paises') as $slug => $p) {
            $nombre = Str::lower(Str::ascii($p['nombre']));
            if (preg_match('/\b('.preg_quote($slug, '/').'|'.preg_quote($nombre, '/').')\b/', $t)) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Un día concreto en la pregunta: "6 de dic", "6 de diciembre de 2026",
     * "06/12", "2026-12-06" o "el día 6" (del mes en curso). Sin año, el más
     * reciente que no sea futuro.
     */
    /**
     * Varios días: "4, 5 y 6 de dic", "del 4 al 6 de diciembre" o uno solo
     * (ver fecha()). Hasta 31.
     *
     * @return list<string>
     */
    private function fechas(string $t): array
    {
        $palabras = implode('|', array_keys(self::MESES));
        $numeros = null;
        if (preg_match('/\b(\d{1,2}) (?:al|a) (?:el )?(\d{1,2}) de ('.$palabras.')\b/', $t, $m) && (int) $m[1] < (int) $m[2]) {
            $numeros = range((int) $m[1], min((int) $m[2], (int) $m[1] + 30));
            $mesPalabra = $m[3];
        } elseif (preg_match('/\b(\d{1,2}(?:\s*(?:,|y)\s*\d{1,2})+) de ('.$palabras.')\b/', $t, $m)) {
            preg_match_all('/\d{1,2}/', $m[1], $n);
            $numeros = array_map('intval', $n[0]);
            $mesPalabra = $m[2];
        }
        // Sin mes ("el fin de semana 4, 5 y 6", "del 4 al 6"): el mes en curso,
        // o el anterior si alguno de los días todavía no llega.
        if ($numeros === null && (preg_match('/\b(\d{1,2}) al (?:el )?(\d{1,2})\b/', $t, $r) && (int) $r[1] < (int) $r[2] && (int) $r[2] <= 31)) {
            $numeros = range((int) $r[1], (int) $r[2]);
        } elseif ($numeros === null && preg_match('/\b(\d{1,2}(?:\s*(?:,|y)\s*\d{1,2})+)\b(?! de \d)/', $t, $r) && preg_match('/\bdias?\b|fin de semana|\bdel\b|\bel\b|\blos\b/', $t) && ! preg_match('/\bde ('.$palabras.')\b|\/|20\d{2}-/', $t)) {
            preg_match_all('/\d{1,2}/', $r[1], $n);
            $numeros = array_map('intval', $n[0]);
        }
        if ($numeros !== null && ! isset($mesPalabra)) {
            $numeros = array_values(array_filter($numeros, fn ($n) => $n >= 1 && $n <= 31));
            $hoy = CarbonImmutable::now('America/Mexico_City')->startOfDay();
            $mes = max($numeros) > $hoy->day ? $hoy->startOfMonth()->subMonth() : $hoy->startOfMonth();
            $resultado = [];
            foreach (array_unique($numeros) as $dia) {
                if ($dia <= $mes->daysInMonth) {
                    $resultado[] = $mes->setDay($dia)->toDateString();
                }
            }
            sort($resultado);

            return array_slice($resultado, 0, 31);
        }
        // "El fin de semana" sin días: viernes a domingo, el que va o el último.
        if ($numeros === null && preg_match('/fin de semana/', $t) && ! preg_match('/\d/', $t)) {
            $hoy = CarbonImmutable::now('America/Mexico_City')->startOfDay();
            $enCurso = $hoy->dayOfWeekIso >= 5;
            $viernes = $enCurso ? $hoy->startOfWeek()->addDays(4) : $hoy->startOfWeek()->subDays(3);
            if ($enCurso && preg_match('/pasado|anterior/', $t)) {
                $viernes = $viernes->subWeek();
            }
            $fin = $viernes->addDays(2)->min($hoy);

            return collect(range(0, (int) $viernes->diffInDays($fin)))->map(fn ($i) => $viernes->addDays($i)->toDateString())->all();
        }
        if ($numeros === null) {
            $una = $this->fecha($t);

            return $una ? [$una] : [];
        }
        $resultado = [];
        foreach (array_unique($numeros) as $dia) {
            $f = $this->fecha(" {$dia} de {$mesPalabra}".(preg_match('/\b(20\d{2})\b/', $t, $a) ? " de {$a[1]}" : '').' ');
            if ($f) {
                $resultado[] = $f;
            }
        }
        sort($resultado);

        return array_slice($resultado, 0, 31);
    }

    private function fecha(string $t): ?string
    {
        $hoy = CarbonImmutable::now('America/Mexico_City')->startOfDay();
        $palabras = implode('|', array_keys(self::MESES));
        [$dia, $mes, $anio] = [null, null, null];
        if (preg_match('/\b(20\d{2})-(\d{2})-(\d{2})\b/', $t, $m)) {
            [$anio, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/\b(\d{1,2}) de ('.$palabras.')\b(?: (?:de |del )?(20\d{2}))?/', $t, $m)) {
            [$dia, $mes, $anio] = [(int) $m[1], self::MESES[$m[2]], isset($m[3]) ? (int) $m[3] : null];
        } elseif (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(20\d{2}))?\b/', $t, $m)) {
            [$dia, $mes, $anio] = [(int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null];
        } elseif (preg_match('/\b(?:el )?dia (\d{1,2})\b/', $t, $m)) {
            [$dia, $mes, $anio] = [(int) $m[1], $hoy->month, $hoy->year];
        }
        if ($dia === null || $mes < 1 || $mes > 12 || $dia < 1 || $dia > 31) {
            return null;
        }
        $anio ??= $hoy->year;
        if (! checkdate($mes, $dia, $anio)) {
            return null;
        }
        $f = CarbonImmutable::create($anio, $mes, $dia, 0, 0, 0, 'America/Mexico_City');
        if ($f->greaterThan($hoy) && ! preg_match('/\b20\d{2}\b/', $t)) {
            $f = $f->subYear();
        }

        return $f->toDateString();
    }

    private function mes(string $t): ?string
    {
        return $this->meses($t)[0] ?? null;
    }

    /**
     * Todos los meses que menciona la pregunta, sin repetir ("oct vs sep").
     *
     * @return list<string>
     */
    private function meses(string $t): array
    {
        $hoy = CarbonImmutable::now('America/Mexico_City');
        $anioDe = fn (int $n) => preg_match('/\b(20\d{2})\b(?!-)/', $t, $a) ? (int) $a[1] : ($n > $hoy->month ? $hoy->year - 1 : $hoy->year);

        $encontrados = [];
        $palabras = implode('|', array_keys(self::MESES));
        preg_match_all('/\b(20\d{2})-(0[1-9]|1[0-2])\b|\b(mes pasado|mes anterior)\b|\b('.$palabras.')\b/', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($m as $g) {
            $encontrados[] = match (true) {
                ($g[1][0] ?? '') !== '' => "{$g[1][0]}-{$g[2][0]}",
                ($g[3][0] ?? '') !== '' => $hoy->subMonthNoOverflow()->format('Y-m'),
                default => sprintf('%04d-%02d', $anioDe(self::MESES[$g[4][0]]), self::MESES[$g[4][0]]),
            };
        }

        return array_values(array_unique($encontrados));
    }

    /**
     * Cuántos creativos pide: un número manda ("los 5 mejores"); si no, el
     * singular pide uno ("el mejor", "¿cuál fue…?") y el plural la lista
     * ("los mejores", "¿cuáles…?"). Null = lo de siempre (10).
     */
    private function cuantos(string $t): ?int
    {
        if (preg_match('/\b(\d{1,2})\b/', $t, $m) && (int) $m[1] > 0 && (int) $m[1] <= 25) {
            return (int) $m[1];
        }
        if (preg_match('/\b(los|las|cuales|top|mejores|peores|ranking)\b/', $t)) {
            return null;
        }
        if (preg_match('/\b(el|la) (mejor|peor)\b|\b(mejor|peor) (creativo|anuncio|arte)\b|\bcual\b/', $t)) {
            return 1;
        }

        return null;
    }

    /** "el 1", "el #2", "top 3", "el primero"... */
    private function posicion(string $t): ?int
    {
        if (preg_match('/\b(el|la|lugar|numero|top|no\.?)\s*#?\s*(\d{1,2})\b/', $t, $m) || preg_match('/#\s*(\d{1,2})\b/', $t, $m)) {
            $n = (int) end($m);

            return $n >= 1 && $n <= 25 ? $n : null;
        }
        foreach (['primer' => 1, 'segund' => 2, 'tercer' => 3, 'cuart' => 4, 'quint' => 5] as $palabra => $n) {
            if (preg_match('/\b'.$palabra.'(o|a|os|as)?\b/', $t)) {
                return $n;
            }
        }

        return null;
    }

    private function metrica(string $t): ?string
    {
        $reglas = [
            'cac' => '/\bcac\b|costo por (cliente|nc|new customer)/',
            'cpo' => '/\bcpo\b|costo por (orden|pedido)/',
            'cpi' => '/\bcpi\b|costo por (instal|install)/',
            'ctr' => '/\bctr\b/',
            'cpm' => '/\bcpm\b/',
            'nc' => '/\bnc\b|new\s*c\w*mers?|clientes? nuevos?|nuevos? clientes?/',
            'ordenes' => '/ordenes|pedidos|\borders\b/',
            'installs' => '/installs?|instalaciones/',
            'impresiones' => '/impresiones|alcance/',
            'clicks' => '/\bclicks?\b|\bclics?\b/',
            'gasto' => '/gasto|inversion|invertido|gastaron|costo total/',
        ];
        foreach ($reglas as $metrica => $patron) {
            if (preg_match($patron, $t)) {
                return $metrica;
            }
        }

        return null;
    }

    private function plataforma(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/\b(meta|facebook|instagram|fb)\b/', $t) => 'meta',
            (bool) preg_match('/\btiktok\b/', $t) => 'tiktok',
            (bool) preg_match('/\b(google|youtube)\b/', $t) => 'google',
            default => null,
        };
    }

    private function funnel(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/awareness|reconocimiento/', $t) => 'AWA',
            (bool) preg_match('/consideration|consideracion/', $t) => 'CONS',
            (bool) preg_match('/conversion/', $t) => 'CNV',
            (bool) preg_match('/loyalty|lealtad|recompra/', $t) => 'LOY',
            default => null,
        };
    }

    /** Nombre del creativo: entre comillas, una palabra en MAYÚSCULAS o después de "creativo/arte/anuncio". */
    private function arte(string $pregunta): ?string
    {
        if (preg_match('/["“\'«]([^"”\'»]{2,60})["”\'»]/u', $pregunta, $m)) {
            return trim($m[1]);
        }
        if (preg_match_all('/\b[A-Z0-9][A-Z0-9_-]{3,}\b/', $pregunta, $m)) {
            foreach ($m[0] as $palabra) {
                if (! in_array($palabra, self::NO_SON_ARTES, true) && ! preg_match('/^\d+$/', $palabra)) {
                    return $palabra;
                }
            }
        }
        if (preg_match('/\\b(creativo|arte|anuncio|ad)\\s+(?:de\\s+|del\\s+|llamado\\s+)?([\\p{L}0-9_-]{3,})/iu', $pregunta, $m)
            && ! in_array(Str::lower(Str::ascii($m[2])), ['esta', 'estan', 'tuvo', 'tiene', 'fue', 'que', 'con', 'mas', 'menos', 'del', 'los', 'las', 'sale', 'salio', 'debo', 'deberia', 'funciona', 'trajo', 'tuvieron', 'para', 'por', 'dinamico'], true)) {
            return $m[2];
        }

        return null;
    }

    // ------------------------------------------------------------ formatear

    private function formatear(string $consulta, array $input, array $d): string
    {
        return match ($consulta) {
            'ranking_creativos' => $this->fRanking($d, $input),
            'resumen_mes' => ($input['vista'] ?? null) === 'plataformas' ? $this->fPlataformas($d) : (($input['comparar'] ?? false) && $d['mes_anterior'] ? $this->fComparacionMeses($d, $input['destacar'] ?? null) : $this->fResumen($d)),
            'optimizaciones' => $this->fOptimizaciones($d, $input),
            'comparar_paises' => $this->fPaises($d),
            'creativos_vs_media' => $this->fMedia($d, $input),
            'weekly' => ($input['vista'] ?? null) === 'dias' ? $this->fMejorDia($d) : $this->fWeekly($d),
            'fuentes' => $this->fFuentes($d, $input),
            'buscar_creativos' => $this->fBuscar($d),
            'comparar_meses' => $this->fComparar($d),
            'meses_disponibles' => "Meses con datos en **{$d['pais']}**: ".implode(', ', array_map(fn ($m) => $this->mesLegible($m), $d['meses'])).'.',
            'estado_cargas' => $this->fCargas($d),
            'venta_real' => $this->fVentaReal($d),
            'control_gasto' => match ($input['vista'] ?? null) {
                'cambios' => $this->fCambiosCampanias($d),
                'campania', 'plan' => $this->fCampania($d),
                'alertas' => $this->fAlertas($d),
                'cortes' => $this->fCortes($d),
                'mes' => $this->fMesContraPlan($d),
                'ritmo' => $this->fRitmo($d),
                'status' => $this->fStatus($d),
                default => $this->fControl($d),
            },
            'gasto_hoy' => $this->fGastoHoy($d),
            'gasto_dia' => $this->fGastoDia($d),
            'comparar_dias' => $this->fCompararDias($d, $input),
            'historial_cambios' => $this->fHistorial($d, $input),
            default => 'Listo.',
        };
    }

    private function fRanking(array $d, array $input): string
    {
        $etiqueta = self::ETIQUETA_METRICA[$d['metrica']] ?? $d['metrica'];
        $filtros = array_filter([$input['plataforma'] ?? null, isset($input['funnel']) ? ['AWA' => 'Awareness', 'CONS' => 'Consideration', 'CNV' => 'Conversion', 'LOY' => 'Loyalty'][$input['funnel']] : null]);
        $cabeza = ($d['orden'] === 'mejores' ? 'Mejores' : 'Peores')." creativos por **{$etiqueta}** en **{$d['pais']}**, {$this->mesLegible($d['mes'])}"
            .($filtros ? ' ('.implode(', ', $filtros).')' : '').'.';

        if ($d['creativos'] === []) {
            $vm = $d['volumen_minimo'] ?? null;

            return $cabeza."\n\n".(($vm && ($d['creativos_con_dato'] ?? 0) > 0)
                ? ($d['creativos_con_dato'] === 1 ? 'Hay 1 creativo con dato, pero no llegó' : "Hay {$d['creativos_con_dato']} creativos con dato, pero ninguno llegó")." a {$this->minimoTexto($vm)}, así que el {$etiqueta} no sería confiable."
                : 'No hay creativos con datos con esos filtros.');
        }

        // Pidió uno solo ("el mejor"): una frase, no una tabla.
        if (($input['limite'] ?? null) === 1) {
            $c = $d['creativos'][0];
            // Las métricas de su etapa (en Awareness no tiene caso mostrar NC ni CAC), sin vacíos.
            $deEtapa = self::CRITERIOS[$input['funnel'] ?? ''] ?? null;
            $claves = array_values(array_filter(
                array_unique([$d['metrica'], 'gasto', ...(isset($input['funnel']) ? $deEtapa : ['nc', 'ordenes', 'cac']), 'ctr']),
                fn ($k) => ($c[$k] ?? null) !== null,
            ));
            $quien = $d['orden'] === 'mejores' ? 'mejor' : 'peor';
            $vm = $d['volumen_minimo'] ?? null;
            $nota = $vm ? "\n\n_".($d['creativos_considerados'] === 1 ? 'Es el único' : "Entre {$d['creativos_considerados']} creativos").' con al menos '.$this->minimoTexto($vm).'._' : '';

            return "El {$quien} creativo por **{$etiqueta}** en **{$d['pais']}**, {$this->mesLegible($d['mes'])}".($filtros ? ' ('.implode(', ', $filtros).')' : '')
                .", fue **{$c['arte']}** (".ucfirst((string) $c['plataforma'])." · {$c['funnel']}): "
                .implode(', ', array_map(fn ($k) => (self::ETIQUETA_METRICA[$k] ?? $k).' '.($k === $d['metrica'] ? '**'.$this->valor($k, $c[$k]).'**' : $this->valor($k, $c[$k])), $claves)).'.'.$nota;
        }

        $columnas = array_values(array_unique([$d['metrica'], 'gasto', 'nc', 'cac']));
        $filas = [];
        foreach ($d['creativos'] as $i => $c) {
            $filas[] = [(string) ($i + 1), $c['arte'] ?? $c['nombre'] ?? '—', ucfirst((string) $c['plataforma']), $c['funnel'], ...array_map(fn ($k) => $this->valor($k, $c[$k]), $columnas)];
        }
        $nota = ($d['volumen_minimo'] ?? null) ? "\n\n_Solo creativos con al menos ".$this->minimoTexto($d['volumen_minimo']).' (2% del total o más), para que la comparación sea justa._' : '';

        return $cabeza." De {$d['creativos_considerados']} creativos con dato.\n\n"
            .$this->tabla(['#', 'Arte', 'Plataforma', 'Funnel', ...array_map(fn ($k) => Str::ucfirst(self::ETIQUETA_METRICA[$k] ?? $k), $columnas)], $filas).$nota;
    }

    private function fResumen(array $d): string
    {
        $a = $d['actual'];
        $t = $a['total'];
        $p = $d['mes_anterior']['total'] ?? null;
        $cambio = fn (string $k) => $p && $p[$k] ? ' ('.$this->pct($t[$k], $p[$k]).' vs '.$this->mesLegible($d['mes_anterior']['mes']).')' : '';

        $texto = "**{$d['pais']}, {$this->mesLegible($a['mes'])}**\n\n"
            ."- Gasto: {$this->valor('gasto', $t['gasto'])}{$cambio('gasto')}\n"
            ."- NC: {$this->valor('nc', $t['nc'])}{$cambio('nc')}\n"
            ."- CAC: {$this->valor('cac', $t['cac'])}{$cambio('cac')}\n"
            ."- Órdenes: {$this->valor('ordenes', $t['ordenes'])} · CPO: {$this->valor('cpo', $t['cpo'])}\n"
            ."- Creativos con datos: {$t['creativos']}\n";

        $bloque = fn (string $titulo, array $grupos) => "\n**{$titulo}**\n\n".$this->tabla(
            [$titulo === 'Por plataforma' ? 'Plataforma' : 'Etapa', 'Gasto', 'NC', 'CAC', 'Órdenes', 'Creativos'],
            array_map(fn ($k, $g) => [ucfirst((string) $k), $this->valor('gasto', $g['gasto']), $this->valor('nc', $g['nc']), $this->valor('cac', $g['cac']), $this->valor('ordenes', $g['ordenes']), (string) $g['creativos']], array_keys($grupos), $grupos),
        );

        return $texto.$bloque('Por plataforma', $a['por_plataforma'])."\n".$bloque('Por funnel', $a['por_funnel']);
    }

    /** Dos meses lado a lado ("¿cuál fue el gasto de septiembre vs octubre?"). */
    private function fComparacionMeses(array $d, ?string $destacar): string
    {
        $b = $d['actual'];
        $a = $d['mes_anterior'];
        [$ma, $mb] = [$this->mesLegible($a['mes']), $this->mesLegible($b['mes'])];
        $metricas = ['gasto' => 'Gasto', 'nc' => 'NC', 'cac' => 'CAC', 'ordenes' => 'Órdenes', 'cpo' => 'CPO', 'installs' => 'Installs', 'creativos' => 'Creativos con datos'];
        $cambio = fn ($x, $y) => $x !== null && $y !== null && (float) $x != 0.0 ? $this->pct($y, $x) : '—';

        $texto = "**{$d['pais']}: {$mb} vs {$ma}**\n\n";
        if ($destacar && isset($metricas[$destacar]) && array_key_exists($destacar, $b['total'])) {
            $texto .= "{$metricas[$destacar]} de {$mb}: **{$this->valor($destacar, $b['total'][$destacar])}** contra {$this->valor($destacar, $a['total'][$destacar])} en {$ma} ({$cambio($a['total'][$destacar], $b['total'][$destacar])}).\n\n";
        }
        $texto .= $this->tabla(
            ['Métrica', Str::ucfirst($ma), Str::ucfirst($mb), 'Cambio'],
            array_map(fn ($k, $etiqueta) => [$etiqueta, $this->valor($k, $a['total'][$k]), $this->valor($k, $b['total'][$k]), $cambio($a['total'][$k], $b['total'][$k])], array_keys($metricas), $metricas),
        );

        $porGrupo = function (string $titulo, string $clave) use ($a, $b, $cambio) {
            $grupos = array_values(array_unique([...array_keys($a[$clave]), ...array_keys($b[$clave])]));
            $celda = fn (string $k, ?array $x, ?array $y) => $this->valor($k, $x[$k] ?? null).' → '.$this->valor($k, $y[$k] ?? null).' ('.$cambio($x[$k] ?? null, $y[$k] ?? null).')';

            return "\n\n**{$titulo}**\n\n".$this->tabla(
                [$titulo === 'Por plataforma' ? 'Plataforma' : 'Etapa', 'Gasto', 'NC', 'CAC'],
                array_map(fn ($g) => [Str::ucfirst((string) $g), $celda('gasto', $a[$clave][$g] ?? null, $b[$clave][$g] ?? null), $celda('nc', $a[$clave][$g] ?? null, $b[$clave][$g] ?? null), $celda('cac', $a[$clave][$g] ?? null, $b[$clave][$g] ?? null)], $grupos),
            );
        };

        return $texto.$porGrupo('Por plataforma', 'por_plataforma').$porGrupo('Por funnel', 'por_funnel');
    }

    private function fBuscar(array $d): string
    {
        if ($d['creativos'] === []) {
            return "No encontré creativos con ese nombre en **{$d['pais']}** (revisé ".implode(', ', array_map(fn ($m) => $this->mesLegible($m), $d['meses_revisados'])).'). Prueba con otra parte del nombre.';
        }

        $partes = ["Encontré **{$d['encontrados']}** ".($d['encontrados'] === 1 ? 'creativo' : 'creativos')." en **{$d['pais']}**."];
        foreach (array_slice($d['creativos'], 0, 5) as $c) {
            $filas = [];
            foreach ($c['por_mes'] as $mes => $m) {
                $filas[] = [$this->mesLegible($mes), $this->valor('gasto', $m['gasto']), $this->valor('nc', $m['nc']), $this->valor('cac', $m['cac']), $this->valor('ordenes', $m['ordenes']), $this->valor('cpo', $m['cpo'])];
            }
            $partes[] = "**{$c['arte']}** · ".ucfirst((string) $c['plataforma'])." · {$c['funnel']}\n\n".$this->tabla(['Mes', 'Gasto', 'NC', 'CAC', 'Órdenes', 'CPO'], $filas);
        }
        if ($d['encontrados'] > 5) {
            $partes[] = '_Muestro los 5 con más gasto; escribe un nombre más específico para ver otros._';
        }

        return implode("\n\n", $partes);
    }

    private function fComparar(array $d): string
    {
        [$mesA, $mesB] = [$d['mes_a'], $d['mes_b']];
        $quien = $d['posicion'] === 1 ? 'el mejor creativo' : "el creativo #{$d['posicion']}";
        $partes = [];

        if ($d['por_funnel']) {
            $partes[] = 'Comparo '.$quien.' de cada etapa en **'.$this->mesLegible($mesA).'** contra **'.$this->mesLegible($mesB)."** ({$d['pais']}"
                .($d['plataforma'] ? ', '.ucfirst($d['plataforma']) : '').').';
        }

        foreach ($d['grupos'] as $g) {
            $m = $g['metrica'];
            $etiqueta = self::ETIQUETA_METRICA[$m] ?? $m;
            $criterio = (in_array($m, ['cac', 'cpo', 'cpi', 'cpm'], true) ? 'menor ' : 'mayor ').$etiqueta;
            $A = $g['meses'][$mesA];
            $B = $g['meses'][$mesB];
            $minimo = ($A['minimo'] ?? $B['minimo'] ?? null);
            $regla = $criterio.($minimo ? ', con al menos '.number_format($A['minimo']['valor'] ?? $minimo['valor']).' '.self::ETIQUETA_BASE[$minimo['base']] : '');

            $titulo = $d['por_funnel']
                ? "**{$g['grupo']}** (gana el {$regla})"
                : 'Comparo '.$quien.' de **'.$this->mesLegible($mesA).'** contra **'.$this->mesLegible($mesB)."** en {$d['pais']}".($d['plataforma'] ? ' ('.ucfirst($d['plataforma']).')' : '')." (gana el {$regla}).";

            $describe = function (array $lado, string $mes) use ($m) {
                $c = $lado['creativo'];
                if (! $c) {
                    return 'En '.$this->mesLegible($mes).' ningún creativo llegó al volumen mínimo ('.$lado['considerados'].' candidatos).';
                }
                $claves = array_values(array_unique([$m, 'gasto', 'nc', 'ordenes', 'ctr', 'cpm']));

                return 'En '.$this->mesLegible($mes)." fue **{$c['arte']}** (".ucfirst((string) $c['plataforma']).($c['formato'] ? ", {$c['formato']}" : '').'): '
                    .implode(', ', array_map(fn ($k) => (self::ETIQUETA_METRICA[$k] ?? $k).' '.$this->valor($k, $c[$k]), $claves)).'.';
            };

            $lineas = [$titulo, '- '.$describe($A, $mesA), '- '.$describe($B, $mesB)];

            if ($A['creativo'] && $B['creativo']) {
                $mismo = $A['creativo']['arte'] === $B['creativo']['arte'] && $A['creativo']['plataforma'] === $B['creativo']['plataforma'];
                $diferencias = $this->diferencias($A['creativo'], $B['creativo'], $m);
                $lineas[] = '- '.($mismo ? 'Repite el mismo creativo. ' : '')
                    .($diferencias ? 'Principal diferencia ('.$this->mesLegible($mesB).' vs '.$this->mesLegible($mesA).'): '.implode('; ', $diferencias).'.' : '');
            }
            foreach ([$mesA => $A, $mesB => $B] as $mes => $lado) {
                $vsGrupo = $lado['creativo'] ? $this->vsPromedio($lado['creativo'], $lado['total'], $m) : null;
                if ($vsGrupo) {
                    $lineas[] = "- {$lado['creativo']['arte']} destaca en ".$this->mesLegible($mes).": {$vsGrupo}.";
                }
            }

            $partes[] = implode("\n", array_filter($lineas, fn ($l) => trim($l, '- ') !== ''));
        }

        return $d['grupos'] === [] ? "No hay creativos para comparar en esos meses en **{$d['pais']}**." : implode("\n\n", $partes);
    }

    /**
     * Las 3 métricas que más cambian entre los dos creativos.
     *
     * @return list<string>
     */
    private function diferencias(array $a, array $b, string $principal): array
    {
        $cambios = [];
        foreach (array_unique([$principal, 'cac', 'cpo', 'cpi', 'cpm', 'ctr', 'nc', 'ordenes', 'gasto']) as $k) {
            if ($a[$k] === null || $b[$k] === null || (float) $a[$k] == 0.0) {
                continue;
            }
            $pct = ($b[$k] - $a[$k]) / $a[$k] * 100;
            if (abs($pct) >= 5) {
                $cambios[$k] = $pct;
            }
        }
        // La métrica que decide al ganador va primero; luego las que más cambian.
        uksort($cambios, fn ($x, $y) => [$y === $principal, abs($cambios[$y])] <=> [$x === $principal, abs($cambios[$x])]);

        return array_map(
            fn ($k) => (self::ETIQUETA_METRICA[$k] ?? $k).' '.$this->valor($k, $b[$k]).' vs '.$this->valor($k, $a[$k]).' ('.($cambios[$k] >= 0 ? '+' : '').number_format($cambios[$k], 0).'%)',
            array_slice(array_keys($cambios), 0, 3),
        );
    }

    /** En qué le gana el creativo al promedio de su grupo (ej. "CAC 45% más bajo que el promedio"). */
    private function vsPromedio(array $c, array $total, string $principal): ?string
    {
        $frases = [];
        foreach (array_unique([$principal, 'cac', 'ctr', 'cpm']) as $k) {
            if (($c[$k] ?? null) === null || ($total[$k] ?? null) === null || (float) $total[$k] == 0.0) {
                continue;
            }
            $pct = ($c[$k] - $total[$k]) / $total[$k] * 100;
            $mejor = in_array($k, ['cac', 'cpo', 'cpi', 'cpm'], true) ? $pct < -10 : $pct > 10;
            if ($mejor) {
                $frases[] = (self::ETIQUETA_METRICA[$k] ?? $k).' '.number_format(abs($pct), 0).'% '.($pct < 0 ? 'más bajo' : 'más alto').' que el promedio ('.$this->valor($k, $total[$k]).')';
            }
        }

        return $frases ? implode(', ', array_slice($frases, 0, 2)) : null;
    }

    private function fCargas(array $d): string
    {
        if ($d['cargas'] === []) {
            return "**{$d['pais']}** no tiene cargas registradas.";
        }
        $lineas = ["Últimas cargas de **{$d['pais']}**:"];
        foreach ($d['cargas'] as $c) {
            $estado = ['completado' => 'completa', 'error' => 'con error', 'procesando' => 'en proceso'][$c['estado']] ?? $c['estado'];
            $lineas[] = "- **{$c['desde']} a {$c['hasta']}** ({$c['origen']}".($c['archivo'] ? ", {$c['archivo']}" : '')."): {$estado}"
                .($c['cargada_en'] ? ', '.CarbonImmutable::parse($c['cargada_en'])->setTimezone('America/Mexico_City')->format('d/m H:i') : '')
                .($c['error'] ? ". {$c['error']['titulo']}: {$c['error']['mensaje']}".($c['error']['que_hacer'] ? " **Qué hacer:** {$c['error']['que_hacer']}" : '') : '');
        }

        return implode("\n", $lineas);
    }

    private function fVentaReal(array $d): string
    {
        $texto = "**Venta real de {$d['pais']}, {$this->mesLegible($d['mes'])}**\n\n";
        $texto .= $d['venta_real_capturada'] === []
            ? "No hay venta real capturada para ese mes.\n"
            : $this->tabla(['Plataforma', 'Desde', 'Hasta', 'NC', 'Órdenes'], array_map(fn ($v) => [ucfirst((string) $v['plataforma']), (string) $v['desde'], (string) $v['hasta'], $this->valor('nc', $v['nc']), $this->valor('ordenes', $v['ordenes'])], $d['venta_real_capturada']))."\n";

        return $texto."\n**Lo que suman los creativos en el dashboard**\n\n".$this->tabla(
            ['Plataforma', 'NC', 'Órdenes', 'Gasto', 'CAC general', 'NC en anuncios con gasto'],
            array_map(fn ($f) => [ucfirst((string) $f['plataforma']), $this->valor('nc', $f['nc']), $this->valor('ordenes', $f['ordenes']), $this->valor('gasto', $f['gasto']), $this->valor('cac', $f['cac_general']), $this->valor('nc', $f['nc_en_anuncios_con_gasto'])], $d['suma_en_dashboard']),
        );
    }

    private function fControl(array $d): string
    {
        $texto = "**Control de gasto de {$d['pais']}** al {$this->fechaLegible($d['corte'])}.\n\n".$this->alertasAgrupadas($d, 5)."\n";

        $filas = array_map(fn ($c) => [
            $this->corto($c['nombre'], $c['campania']), (string) $c['medio'],
            $this->valor('gasto', $c['ultimos_7_dias']['gasto']), $this->valor('gasto', $c['mes_al_corte']['gasto']),
            $this->valor('nc', $c['mes_al_corte']['nc']), $this->valor('cac', $c['mes_al_corte']['cac']),
            $c['budget'] ? $this->valor('gasto', $c['budget']) : '—',
        ], array_slice($d['campanias'], 0, 10));

        // El mes va del día 1 al corte: puede ser menos que los últimos 7 días.
        $corte = CarbonImmutable::parse($d['corte']);
        $mes = mb_substr(self::NOMBRE_MES[$corte->month], 0, 3)." (al {$corte->day})";

        return $texto."\n**Campañas con más gasto en el mes**\n\n".$this->tabla(['Campaña', 'Medio', 'Gasto 7 días', "Gasto {$mes}", 'NC mes', 'CAC mes', 'Budget'], $filas);
    }

    /** Una campaña: gasto contra su budget, últimos 7 días, resultados y alertas. */
    private function fCampania(array $d): string
    {
        $buscada = $d['campania_buscada'];
        if ($d['campanias'] === []) {
            return "No encontré en Control de gasto de **{$d['pais']}** una campaña con \"{$buscada}\". Revisa el nombre: puede ser el corto o el completo.";
        }
        if (count($d['campanias']) > 1) {
            $filas = array_map(fn ($c) => [$c['nombre'] ?: $c['campania'], (string) $c['medio'], $this->valor('gasto', $c['mes_al_corte']['gasto']), $c['budget'] ? $this->valor('gasto', $c['budget']) : '—'], array_slice($d['campanias'], 0, 10));

            return 'Hay '.count($d['campanias'])." campañas con \"{$buscada}\" en **{$d['pais']}** (mes al {$this->fechaLegible($d['corte'])}). Escribe el nombre completo para ver una.\n\n"
                .$this->tabla(['Campaña', 'Medio', 'Gasto mes', 'Budget'], $filas);
        }

        $c = $d['campanias'][0];
        $mes = $c['mes_al_corte'];
        $corte = $this->fechaLegible($d['corte']);
        $nombre = $c['nombre'] ?: $c['campania'];

        $etapa = ['AWA' => 'Awareness', 'CON' => 'Consideration', 'CONS' => 'Consideration', 'CNV' => 'Conversion', 'LOY' => 'Loyalty'][$c['funnel'] ?? ''] ?? $c['funnel'];
        $lineas = ["**{$nombre}** (".ucfirst((string) $c['medio']).($etapa ? " · {$etapa}" : '').'), al '.$corte.':'];
        $lineas[] = '- Gasto del mes: **'.$this->valor('gasto', $mes['gasto']).'**'
            .($c['budget'] ? ' de un budget de '.$this->valor('gasto', $c['budget']).' ('.number_format($mes['gasto'] / $c['budget'] * 100, 0).'% usado)' : ' (sin budget en el Daily)');
        if ($c['daily']) {
            $lineas[] = '- Daily planeado: '.$this->valor('gasto', $c['daily']);
        }
        $lineas[] = '- Últimos 7 días: '.$this->valor('gasto', $c['ultimos_7_dias']['gasto']);
        $lineas[] = '- Resultados del mes: '.number_format($mes['installs']).' installs, '.number_format($mes['nc']).' NC, '.number_format($mes['ordenes']).' órdenes'.($mes['cac'] ? ' · CAC '.$this->valor('cac', $mes['cac']) : '');
        if ($c['responsable'] || $c['status']) {
            $lineas[] = '- '.implode(' · ', array_filter([$c['status'] ? "Status: {$c['status']}" : null, $c['responsable'] ? "Responsable: {$c['responsable']}" : null]));
        }
        if ($d['alertas']) {
            $lineas[] = "\n**Alertas (".count($d['alertas']).')**';
            foreach (array_slice($d['alertas'], 0, 5) as $a) {
                $lineas[] = "- {$a['titulo']}".($a['revisada_por'] ? " · revisada por {$a['revisada_por']}" : '');
            }
        }
        $lineas[] = "\n_Para el gasto de hoy pregunta: \"gasto de hoy de {$buscada}\"._";

        return implode("\n", $lineas);
    }

    /** "El gasto de hoy" (o de ayer), de todo el país o de una campaña. */
    private function fGastoHoy(array $d): string
    {
        $cuando = $d['dia'] === 'ayer' ? 'ayer' : 'hoy';
        $fecha = $this->fechaLegible($d['fecha']);
        $hora = $d['actualizado'] ? CarbonImmutable::parse($d['actualizado'])->format('H:i') : null;
        $alCorte = $hora ? " (datos de las plataformas al {$fecha}, {$hora} hora CDMX)" : " ({$fecha})";
        $una = $d['campania_buscada'] && count($d['campanias']) === 1;

        if ($d['campania_buscada'] && $d['campanias'] === []) {
            return "No encontré gasto {$cuando} en **{$d['pais']}** para una campaña con \"{$d['campania_buscada']}\"."
                .($d['sugerencias'] ? "\n\nCampañas con más gasto {$cuando}:\n- ".implode("\n- ", $d['sugerencias']) : '');
        }
        if ($d['total']['gasto'] == 0) {
            return ($cuando === 'hoy' ? 'Todavía no hay gasto hoy' : 'No hay gasto registrado ayer')." en **{$d['pais']}**{$alCorte}.";
        }

        if (($d['conjuntos'] ?? []) !== []) {
            $c = $d['conjuntos'];
            $filas = array_map(fn ($x) => [$x['conjunto'], $this->corto(null, $x['campania']), ucfirst($x['plataforma']), $this->valor('gasto', $x['ultima_actualizacion']), $this->valor('gasto', $x['gasto'])], $c);

            return ($c[0]['ultima_actualizacion'] > 0
                ? "El conjunto que más gastó desde la actualización anterior es **{$c[0]['conjunto']}** ({$this->valor('gasto', $c[0]['ultima_actualizacion'])}){$alCorte}."
                : "Ningún conjunto cambió su gasto desde la actualización anterior{$alCorte}; te dejo los de más gasto de hoy.")
                ."\n\n".$this->tabla(['Conjunto', 'Campaña', 'Plataforma', 'Última actualización', 'Hoy'], $filas)
                ."\n\n_Las plataformas se consultan cada hora, así que \"desde la actualización anterior\" es aproximadamente la última hora._";
        }

        $t = $d['total'];
        $sujeto = $una
            ? "**{$d['campanias'][0]['campania']}** (".ucfirst($d['campanias'][0]['plataforma']).')'
            : ($d['campania_buscada'] ? 'las '.count($d['campanias'])." campañas con \"{$d['campania_buscada']}\"" : "**{$d['pais']}**");
        $texto = "Gasto de {$cuando} de {$sujeto}: **{$this->valor('gasto', $t['gasto'])}**{$alCorte}. "
            .number_format($t['impresiones']).' impresiones y '.number_format($t['clicks']).' clicks'
            .($t['impresiones'] > 0 ? ' (CTR '.number_format($t['clicks'] / $t['impresiones'] * 100, 2).'%)' : '').'.';

        if ($c = $d['contra_ayer_misma_hora'] ?? null) {
            $texto .= "\n\nAyer a la misma hora (hasta las {$c['hasta_hora']}:59) iban {$this->valor('gasto', $c['ayer'])}"
                .($c['ayer'] > 0 ? ' ('.$this->pct($c['hoy'], $c['ayer']).' hoy)' : '')
                ."; ayer cerró en {$this->valor('gasto', $c['ayer_completo'])}.";
        }

        if (! $una) {
            if (! $d['campania_buscada'] && count($d['por_plataforma']) > 1) {
                $texto .= "\n\n".implode(' · ', array_map(fn ($p, $g) => ucfirst($p).' '.$this->valor('gasto', $g), array_keys($d['por_plataforma']), $d['por_plataforma']));
            }
            $conGasto = array_values(array_filter($d['campanias'], fn ($c) => $c['gasto'] > 0));
            $filas = array_map(fn ($c) => [$c['campania'], ucfirst($c['plataforma']), $this->valor('gasto', $c['gasto']), $this->valor('ctr', $c['ctr'])], array_slice($conGasto, 0, 8));
            if ($filas) {
                $texto .= "\n\n**Campañas con más gasto {$cuando}**\n\n".$this->tabla(['Campaña', 'Plataforma', 'Gasto', 'CTR'], $filas);
            }
        }

        return $texto;
    }

    private function fCompararDias(array $d, array $input = []): string
    {
        $dias = $d['dias'];
        $legible = fn (string $f) => $this->fechaLegible($f);
        $sinGasto = array_filter($dias, fn ($x) => $x['gasto'] == 0);
        $sinAf = array_filter($dias, fn ($x) => ! $x['con_appsflyer']);
        if (count($sinGasto) === count($dias) && count($sinAf) === count($dias)) {
            return 'No hay gasto ni datos de AppsFlyer para '.implode(', ', array_map($legible, array_column($dias, 'fecha')))." en **{$d['pais']}**."
                .($d['ultimo_dia_appsflyer'] ? " AppsFlyer llega hasta el {$legible($d['ultimo_dia_appsflyer'])}." : '');
        }

        $partes = [];
        if (count($dias) === 1) {
            $x = $dias[0];
            $partes[] = "Así nos fue el **{$legible($x['fecha'])}** en **{$d['pais']}**: gasto **{$this->valor('gasto', $x['gasto'])}**"
                .($x['gasto_performance'] != $x['gasto'] ? " ({$this->valor('gasto', $x['gasto_performance'])} de performance, sin BRD)" : '')
                .($x['con_appsflyer'] ? ", **{$x['nc']} NC**, {$x['ordenes']} órdenes y {$x['installs']} installs Paid; CAC {$this->valor('cac', $x['cac'])}, CPO {$this->valor('cpo', $x['cpo'])}." : '. Ese día todavía no tiene datos de AppsFlyer.');
        } else {
            $filas = array_map(fn ($x) => [
                $legible($x['fecha']), $this->valor('gasto', $x['gasto']), $this->valor('gasto', $x['gasto_performance']),
                $x['con_appsflyer'] ? $this->valor('nc', $x['nc']) : '—', $x['con_appsflyer'] ? $this->valor('ordenes', $x['ordenes']) : '—',
                $this->valor('cac', $x['cac']), $this->valor('cpo', $x['cpo']),
            ], $dias);
            if (($input['enfoque'] ?? null) === 'gasto') {
                $total = array_sum(array_column($dias, 'gasto'));
                $perf = array_sum(array_column($dias, 'gasto_performance'));
                $desde = $legible($dias[0]['fecha']);
                $hasta = $legible(end($dias)['fecha']);
                $cuando = ($input['fin_de_semana'] ?? false)
                    ? 'el fin de semana ('.$this->diaSemana($dias[0]['fecha'])." {$desde} al ".$this->diaSemana(end($dias)['fecha'])." {$hasta})"
                    : "del {$desde} al {$hasta}";
                $partes[] = "Gastamos **{$this->valor('gasto', $total)}** USD en **{$d['pais']}** {$cuando}"
                    .($perf != $total ? " ({$this->valor('gasto', $perf)} de performance, sin BRD)" : '').'.';
            } elseif ($d['mejor_por_cac']) {
                $m = collect($dias)->firstWhere('fecha', $d['mejor_por_cac']);
                $frase = "El mejor día fue el **{$legible($m['fecha'])}**: el CAC más bajo ({$this->valor('cac', $m['cac'])}) con {$m['nc']} NC.";
                if ($d['mas_nc'] && $d['mas_nc'] !== $d['mejor_por_cac']) {
                    $v = collect($dias)->firstWhere('fecha', $d['mas_nc']);
                    $frase .= " El que trajo más NC fue el {$legible($v['fecha'])} ({$v['nc']}), pero más caro (CAC {$this->valor('cac', $v['cac'])}).";
                }
                $partes[] = $frase;
            } else {
                $partes[] = 'Todavía no puedo decir cuál fue el mejor: ninguno de esos días tiene NC de AppsFlyer.';
            }
            $partes[] = "Comparación por día en **{$d['pais']}**:\n\n".$this->tabla(['Día', 'Gasto', 'Performance', 'NC', 'Órdenes', 'CAC', 'CPO'], $filas);
        }

        if ($sinAf && count($dias) > 1) {
            $partes[] = 'Sin datos de AppsFlyer todavía: '.implode(', ', array_map($legible, array_column($sinAf, 'fecha'))).'.'
                .($d['ultimo_dia_appsflyer'] ? " AppsFlyer llega hasta el {$legible($d['ultimo_dia_appsflyer'])}." : '');
        }
        $fuentes = array_values(array_unique(array_merge(...array_column($dias, 'fuentes'))));
        $partes[] = '_NC, órdenes e installs son Paid de AppsFlyer; el CAC y el CPO usan el gasto de performance (sin BRD).'
            .($fuentes ? ' Gasto de: '.implode(', ', $fuentes).'.' : '').'_';

        return implode("\n\n", $partes);
    }

    private function fGastoDia(array $d): string
    {
        $fecha = $this->fechaLegible($d['fecha']);
        $t = $d['total'];
        if ($t['gasto'] == 0) {
            $sujeto = $d['campania_buscada'] ? "para una campaña con \"{$d['campania_buscada']}\"" : '';

            return "No hay gasto registrado el **{$fecha}** en **{$d['pais']}** {$sujeto}."
                .($d['ultimo_dia_con_gasto'] ? " El último día con gasto es el {$this->fechaLegible($d['ultimo_dia_con_gasto'])}." : '')
                ."\n\n_Si acabas de subir el CSV de data.medios, la importación puede tardar unos minutos en terminar._";
        }

        $sujeto = $d['campania_buscada'] ? "las campañas con \"{$d['campania_buscada']}\"" : "**{$d['pais']}**";
        $texto = "Gasto total del **{$fecha}** en {$sujeto}: **{$this->valor('gasto', $t['gasto'])}** USD. "
            .number_format($t['impresiones']).' impresiones y '.number_format($t['clicks']).' clicks.';
        if (count($d['por_medio']) > 1) {
            $texto .= "\n\n".implode(' · ', array_map(fn ($m, $g) => "{$m} {$this->valor('gasto', $g)}", array_keys($d['por_medio']), $d['por_medio']));
        }
        if ($d['de_eso_brd'] > 0) {
            $texto .= "\n\nDe eso, {$this->valor('gasto', $d['de_eso_brd'])} son campañas BRD.";
        }
        if ($d['fuente_por_medio']) {
            $texto .= "\n\n_Fuente por medio: ".implode(' · ', array_map(fn ($m, $f) => "{$m}: {$f}", array_keys($d['fuente_por_medio']), $d['fuente_por_medio'])).'._';
        }
        $filas = array_map(fn ($c) => [$c['campania'], (string) $c['medio'], $this->valor('gasto', $c['gasto'])], array_slice($d['campanias'], 0, 8));
        if ($filas && ! ($d['campania_buscada'] && count($d['campanias']) === 1)) {
            $texto .= "\n\n**Campañas con más gasto ese día**\n\n".$this->tabla(['Campaña', 'Medio', 'Gasto'], $filas);
        }

        return $texto;
    }

    /** Nombre de campaña en la pregunta: entre comillas, en MAYÚSCULAS con guiones, o después de "campaña". */
    private function campania(string $pregunta): ?string
    {
        if (preg_match('/["“\'«]([^"”\'»]{3,120})["”\'»]/u', $pregunta, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\b[A-Z0-9]{2,}[_-][A-Z0-9_-]{3,}\b/', $pregunta, $m)) {
            return $m[0];
        }
        if (preg_match('/\bcampa(?:ñ|n)a\s+(?:de\s+|llamada\s+)?([\p{L}0-9_-]{4,})/iu', $pregunta, $m)) {
            return $m[1];
        }

        return null;
    }

    /** "¿Alguna campaña se apagó o encendió?": según su gasto día por día de la última semana. */
    private function fCambiosCampanias(array $d): string
    {
        $dias = $d['dias_de_gasto_por_dia'] ?? [];
        if (count($dias) < 3) {
            return "No hay suficiente gasto diario en **{$d['pais']}** para ver cambios.";
        }
        $corteIdx = count($dias) - 2; // los últimos 2 días contra los anteriores
        $apagadas = [];
        $encendidas = [];
        foreach ($d['campanias'] as $c) {
            $serie = $c['gasto_por_dia'] ?? [];
            $antes = array_sum(array_slice($serie, 0, $corteIdx));
            $despues = array_sum(array_slice($serie, $corteIdx));
            $nombre = ($c['nombre'] ?: $c['campania']).' ('.$c['medio'].')';
            if ($antes > 0 && $despues == 0) {
                $ultimoConGasto = max(array_keys(array_filter(array_slice($serie, 0, $corteIdx), fn ($g) => $g > 0)));
                $apagadas[] = "- {$nombre}: último gasto el {$this->fechaLegible($dias[$ultimoConGasto])}";
            } elseif ($antes == 0 && $despues > 0) {
                $primero = $corteIdx + min(array_keys(array_filter(array_slice($serie, $corteIdx), fn ($g) => $g > 0)));
                $encendidas[] = "- {$nombre}: empezó a gastar el {$this->fechaLegible($dias[$primero])}";
            }
        }

        $rango = $this->fechaLegible($dias[0]).' al '.$this->fechaLegible(end($dias));
        if (! $apagadas && ! $encendidas) {
            return "En **{$d['pais']}** ninguna campaña se apagó ni se encendió del {$rango}, según su gasto diario.";
        }
        $partes = ["Cambios en **{$d['pais']}** del {$rango}, según el gasto diario:"];
        if ($apagadas) {
            $partes[] = '**Dejaron de gastar ('.count($apagadas).")**\n".implode("\n", $apagadas);
        }
        if ($encendidas) {
            $partes[] = '**Empezaron a gastar ('.count($encendidas).")**\n".implode("\n", $encendidas);
        }
        $partes[] = '_Se ve por el gasto, no por el estado en la plataforma: una campaña sin gasto puede estar activa sin entregar._';

        return implode("\n\n", $partes);
    }

    /**
     * "El martes 9 de diciembre" cuando el 9 fue miércoles: se responde por el
     * número y se avisa cuál fue el martes, para que no pase desapercibido.
     */
    private function avisoDiaSemana(string $pregunta): string
    {
        $t = ' '.Str::lower(Str::ascii($pregunta)).' ';
        $dias = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6, 'domingo' => 7];
        if (! preg_match('/\b('.implode('|', array_keys($dias)).') (\d{1,2})\b/', $t, $m) || ! ($fecha = $this->fecha($t))) {
            return '';
        }
        $dicho = $dias[$m[1]];
        $f = CarbonImmutable::parse($fecha);
        if ((int) $m[2] !== $f->day || $f->dayOfWeekIso === $dicho) {
            return '';
        }
        // El día con ese nombre más cercano a la fecha pedida (máximo 3 días antes o después).
        $delta = $dicho - $f->dayOfWeekIso;
        $delta = $delta > 3 ? $delta - 7 : ($delta < -3 ? $delta + 7 : $delta);
        $otro = $f->addDays($delta);

        return "_Ojo: el {$this->fechaLegible($fecha)} fue {$this->diaSemana($fecha)}; el {$m[1]} fue el {$this->fechaLegible($otro->toDateString())}. "
            .'Te respondo por el '.$f->day.'; pregúntame por el '.$otro->day.' si era ese._'."\n\n";
    }

    private function diaSemana(string $fecha): string
    {
        return ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'][CarbonImmutable::parse($fecha)->dayOfWeekIso - 1];
    }

    private function fechaLegible(string $fecha): string
    {
        $f = CarbonImmutable::parse($fecha);

        return $f->day.' de '.self::NOMBRE_MES[$f->month];
    }

    /** "Mejor/peor" por volumen y por costo según la etapa. */
    private function rankingDoble(string $t, array $base, array $extra = []): array
    {
        $funnel = $this->funnel($t);
        [$volumen, $costo] = self::CRITERIOS[$funnel ?? ''];
        $comun = array_filter([...$base, ...$extra, 'orden' => preg_match('/\bpeor/', $t) ? 'peores' : 'mejores', 'plataforma' => $this->plataforma($t), 'funnel' => $funnel, 'limite' => $this->cuantos($t) ?? 5]);

        return ['__varias', [
            ['ranking_creativos', [...$comun, 'metrica' => $volumen, 'criterio' => 'volumen']],
            ['ranking_creativos', [...$comun, 'metrica' => $costo, 'criterio' => 'costo']],
        ]];
    }

    /** @return list<string> slugs de los países mencionados */
    private function paisesEn(string $t): array
    {
        return array_values(array_filter(array_keys(config('paises')), fn ($slug) => preg_match('/\b('.preg_quote($slug, '/').'|'.preg_quote(Str::lower(Str::ascii(config("paises.{$slug}.nombre"))), '/').')\b/', $t)));
    }

    /** "Compara A contra B": los dos nombres. */
    private function dosNombres(string $pregunta): ?array
    {
        if (! preg_match('/(.+?)\s+(?:contra|vs\.?|versus|y)\s+(.+)/iu', $pregunta, $m)) {
            return null;
        }
        $limpiar = fn (string $x) => trim(preg_replace('/^.*\b(?:compara(?:r)?|comparame|creativo|arte|anuncio)\s+(?:el\s+|la\s+|los\s+)?(?:creativo\s+|arte\s+|anuncio\s+)?/iu', '', $x), " ¿?.,\"'«»“”");
        $a = $limpiar($m[1]);
        $b = trim(preg_replace('/^(?:el|la)\s+(?:creativo|arte|anuncio)?\s*/iu', '', $limpiar($m[2])));
        $b = trim(preg_replace('/\s+(?:en|de)\s+(?:enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre).*$/iu', '', $b));

        return mb_strlen($a) >= 3 && mb_strlen($b) >= 3 && mb_strlen($a) <= 80 ? [$a, $b] : null;
    }

    private function glosario(string $t): ?string
    {
        $terminos = [
            'nc' => ['/\bnc\b|new customer|clientes? nuevos?/', '**NC (new customers)**: clientes que hicieron su primer pedido.'],
            'cac' => ['/\bcac\b/', '**CAC**: lo que cuesta conseguir un cliente nuevo. Gasto ÷ NC.'],
            'cpo' => ['/\bcpo\b/', '**CPO**: costo por orden. Gasto ÷ órdenes (NC + recompras).'],
            'cpi' => ['/\bcpi\b/', '**CPI**: costo por instalación de la app. Gasto ÷ installs.'],
            'ctr' => ['/\bctr\b/', '**CTR**: de cada 100 personas que vieron el anuncio, cuántas le dieron clic. Clicks ÷ impresiones.'],
            'cpm' => ['/\bcpm\b/', '**CPM**: lo que cuesta mostrar el anuncio mil veces.'],
            'ordenes' => ['/ordenes|recompras/', '**Órdenes**: todos los pedidos atribuidos al anuncio, de clientes nuevos (NC) y de los que ya compraban (recompras).'],
            'catalogo' => ['/catalogo/', '**Catálogo dinámico**: un anuncio que muestra a cada persona los productos que más le pueden interesar, por eso no tiene una sola imagen fija ("la imagen varía por usuario").'],
            'funnel' => ['/funnel|awareness|consideration|conversion|loyalty|etapa/', '**Etapas del funnel**: Awareness (que te conozcan; se mide por CPM e impresiones), Consideration (que instalen; CPI e installs), Conversion (que compren por primera vez; CAC y NC) y Loyalty (que vuelvan a comprar; CPO y órdenes).'],
            'media' => ['/media|sobre la media|bajo la media/', '**Sobre / bajo la media**: el creativo comparado con el promedio de su grupo (misma plataforma, tipo de cuenta y etapa) en la métrica principal de esa etapa.'],
        ];
        $encontrados = array_values(array_filter(array_map(fn ($x) => preg_match($x[0], $t) ? $x[1] : null, $terminos)));

        return $encontrados ? implode("\n\n", $encontrados) : null;
    }

    private function fPlataformas(array $d): string
    {
        $a = $d['actual'];
        $grupos = $a['por_plataforma'];
        if (count($grupos) < 2) {
            return "En **{$d['pais']}**, {$this->mesLegible($a['mes'])}, solo hay creativos de una plataforma.";
        }
        $total = max(0.01, $a['total']['gasto']);
        $filas = array_map(fn ($p, $g) => [ucfirst($p), $this->valor('gasto', $g['gasto']).' ('.number_format($g['gasto'] / $total * 100, 0).'%)', $this->valor('nc', $g['nc']), $this->valor('cac', $g['cac']), $this->valor('ordenes', $g['ordenes']), $this->valor('cpo', $g['cpo']), (string) $g['creativos']], array_keys($grupos), $grupos);
        $conCac = array_filter($grupos, fn ($g) => $g['cac']);
        $mejor = $conCac ? array_search(min(array_column($conCac, 'cac')), array_column($conCac, 'cac', null), true) : null;
        $nombreMejor = $mejor !== null ? ucfirst(array_keys($conCac)[$mejor]) : null;

        return "**Plataformas en {$d['pais']}, {$this->mesLegible($a['mes'])}**".($nombreMejor ? ": el CAC más bajo es el de **{$nombreMejor}**." : '.')."\n\n"
            .$this->tabla(['Plataforma', 'Gasto', 'NC', 'CAC', 'Órdenes', 'CPO', 'Creativos'], $filas);
    }

    private function fDosCreativos(array $p1, array $p2): string
    {
        $primero = fn (array $p) => $p['datos']['creativos'][0] ?? null;
        [$a, $b] = [$primero($p1), $primero($p2)];
        if (! $a || ! $b) {
            $falta = ! $a ? $p1['input']['texto'] : $p2['input']['texto'];

            return "No encontré el creativo \"{$falta}\" en **{$p1['datos']['pais']}**. Prueba con otra parte del nombre.";
        }
        $mesA = array_key_last($a['por_mes']);
        $mesB = array_key_last($b['por_mes']);
        $mes = $mesA === $mesB ? $mesA : max($mesA, $mesB);
        $ma = $a['por_mes'][$mes] ?? null;
        $mb = $b['por_mes'][$mes] ?? null;
        $fila = fn (string $k, string $et) => [$et, $ma ? $this->valor($k, $ma[$k]) : '—', $mb ? $this->valor($k, $mb[$k]) : '—'];
        $mejor = ($ma['cac'] ?? null) && ($mb['cac'] ?? null) ? ($ma['cac'] < $mb['cac'] ? $a['arte'] : $b['arte']) : null;

        return "**{$a['arte']}** contra **{$b['arte']}**, {$this->mesLegible($mes)}".($mejor ? ": el CAC más bajo es el de **{$mejor}**." : '.')."\n\n"
            .$this->tabla(['Métrica', $a['arte'], $b['arte']], [$fila('gasto', 'Gasto'), $fila('nc', 'NC'), $fila('cac', 'CAC'), $fila('ordenes', 'Órdenes'), $fila('cpo', 'CPO'), $fila('ctr', 'CTR'), $fila('cpm', 'CPM')])
            .(($ma && $mb) ? '' : "\n\n_Uno de los dos no tuvo actividad en ese mes._");
    }

    private function fCortes(array $d): string
    {
        $costos = $d['ultimo_dia_con_costos'] ? $this->fechaLegible($d['ultimo_dia_con_costos']) : 'sin datos';
        $af = $d['ultimo_dia_con_appsflyer'] ? $this->fechaLegible($d['ultimo_dia_con_appsflyer']) : 'sin datos';

        return "En **{$d['pais']}** hay **costos** hasta el {$costos} y **AppsFlyer** hasta el {$af}.\n\n"
            ."Control de gasto usa el último día que tiene los dos: el **{$this->fechaLegible($d['corte'])}**. El gasto de hoy por hora se actualiza aparte, directo de las plataformas.";
    }

    private function fMesContraPlan(array $d): string
    {
        $t = $d['totales_mes'];
        $corte = CarbonImmutable::parse($d['corte']);
        $mes = self::NOMBRE_MES[$corte->month];
        $medio = ($d['medio'] ?? null) ? ' · '.ucfirst($d['medio']) : '';
        $lineas = ["**{$d['pais']}{$medio}, {$mes}** (al {$corte->day}, día {$t['dias_corridos']} de {$t['dias_plan']} del plan):"];
        if ($t['budget_mes'] > 0) {
            $queda = max(0, $t['budget_mes'] - $t['gasto_mes']);
            $diasRestantes = max(1, $t['dias_plan'] - $t['dias_corridos']);
            $lineas[] = "- Gastado: **{$this->valor('gasto', $t['gasto_mes'])}** de un budget de {$this->valor('gasto', $t['budget_mes'])} (".number_format($t['gasto_mes'] / $t['budget_mes'] * 100, 0).'%; lo ideal a hoy sería '.number_format($t['dias_corridos'] / $t['dias_plan'] * 100, 0).'%).';
            $lineas[] = "- Queda: **{$this->valor('gasto', $queda)}**, unos **{$this->valor('gasto', $queda / $diasRestantes)} por día** en los {$diasRestantes} días que faltan."
                .($t['daily_planeado'] > 0 ? " El daily planeado en el Daily suma {$this->valor('gasto', $t['daily_planeado'])}." : '');
        } else {
            $lineas[] = "- Gastado: **{$this->valor('gasto', $t['gasto_mes'])}**. El Daily no tiene budgets cargados para comparar.";
        }
        $metas = $d['plan']['metas'] ?? null;
        $contra = fn (string $etq, int|float $real, $meta) => "- {$etq}: ".number_format($real).($meta ? ' de una meta de '.number_format($meta).' ('.number_format($real / $meta * 100, 0).'%)' : '');
        $lineas[] = $contra('Installs', $t['installs'], $metas[1] ?? null);
        $lineas[] = $contra('NC', $t['nc'], $metas[2] ?? null);
        $lineas[] = $contra('Órdenes', $t['ordenes'], $metas[4] ?? null);
        $lineas[] = "\n_Datos de Control de gasto al {$this->fechaLegible($d['corte'])} (último día con costos y AppsFlyer)._";

        return implode("\n", $lineas);
    }

    private function fRitmo(array $d): string
    {
        $r = $d['fuera_de_ritmo'];
        if (! $r['arriba'] && ! $r['abajo']) {
            return "En **{$d['pais']}** todas las campañas con budget van dentro de su ritmo (±15%) al {$this->fechaLegible($d['corte'])}.";
        }
        $linea = fn ($x) => '- **'.$this->corto($x['nombre'], $x['campania'])."** ({$x['medio']}): {$this->valor('gasto', $x['gastado'])} contra {$this->valor('gasto', $x['esperado'])} esperados (".($x['desviacion_pct'] > 0 ? '+' : '').number_format($x['desviacion_pct'], 0).'%)';
        $partes = ["Ritmo de gasto contra el budget del Daily en **{$d['pais']}** al {$this->fechaLegible($d['corte'])} (lo esperado es el budget repartido parejo en los días del plan):"];
        if ($r['arriba']) {
            $partes[] = "**Sobregiradas**\n".implode("\n", array_map($linea, $r['arriba']));
        }
        if ($r['abajo']) {
            $partes[] = "**Subgiradas**\n".implode("\n", array_map($linea, $r['abajo']));
        }

        return implode("\n\n", $partes);
    }

    private function fStatus(array $d): string
    {
        if ($d['no_activas'] === []) {
            return "En el Daily de **{$d['pais']}** todas las campañas están activas.";
        }
        $porStatus = collect($d['no_activas'])->groupBy(fn ($c) => Str::ucfirst(Str::lower($c['status'])));
        $partes = ["Campañas no activas en el Daily de **{$d['pais']}**:"];
        foreach ($porStatus as $status => $lista) {
            $partes[] = "**{$status} ({$lista->count()})**\n".$lista->map(fn ($c) => '- '.$this->corto($c['nombre'], $c['campania'])." ({$c['medio']})".($c['responsable'] ? " · {$c['responsable']}" : ''))->implode("\n");
        }

        return implode("\n\n", $partes);
    }

    private function fOptimizaciones(array $d, array $input): string
    {
        $mes = $this->mesLegible($d['mes']);
        if ($d['total'] === 0) {
            return "No hay optimizaciones registradas en **{$d['pais']}** en {$mes}.";
        }
        $lista = fn (array $conteo) => implode(', ', array_map(fn ($k, $n) => "{$k} ({$n})", array_keys($conteo), $conteo));
        $quien = array_key_first($d['por_responsable']);
        $texto = ($input['vista'] ?? null) === 'quien'
            ? "Quien hizo más optimizaciones en **{$d['pais']}**, {$mes}: **{$quien}** ({$d['por_responsable'][$quien]} de {$d['total']}).\n\nPor persona: ".$lista($d['por_responsable']).'.'
            : "**{$d['total']} optimizaciones** en **{$d['pais']}**, {$mes}.\n\n- Por tipo: ".$lista($d['por_tipo'])."\n- Por medio: ".$lista($d['por_medio'])."\n- Por persona: ".$lista($d['por_responsable']);
        $ultimas = array_map(fn ($o) => '- '.$this->fechaLegible($o['fecha'])." · {$o['medio']} · ".str_replace('_', ' ', (string) $o['tipo']).': '.$o['descripcion'].($o['responsable'] ? " ({$o['responsable']})" : ''), array_slice($d['optimizaciones'], 0, 8));

        return $texto."\n\n**Las más recientes**\n".implode("\n", $ultimas);
    }

    private function fPaises(array $d): string
    {
        if (count($d['paises']) < 2) {
            return 'Solo tienes acceso a un país con datos, así que no hay con qué comparar.';
        }
        $filas = array_map(fn ($p) => [$p['pais'], $this->mesLegible($p['mes']), $this->valor('gasto', $p['gasto']), $this->valor('nc', $p['nc']), $this->valor('cac', $p['cac']), $this->valor('ordenes', $p['ordenes']), $this->valor('cpo', $p['cpo'])], $d['paises']);
        $conCac = array_filter($d['paises'], fn ($p) => $p['cac']);
        $mejor = $conCac ? collect($conCac)->sortBy('cac')->first() : null;
        $meses = array_unique(array_column($d['paises'], 'mes'));

        return 'Comparación entre países'.($mejor ? ": el CAC más bajo es el de **{$mejor['pais']}** ({$this->valor('cac', $mejor['cac'])})." : '.')."\n\n"
            .$this->tabla(['País', 'Mes', 'Gasto', 'NC', 'CAC', 'Órdenes', 'CPO'], $filas)
            .(count($meses) > 1 ? "\n\n_Cada país con su último mes cargado; no todos tienen el mismo mes._" : '');
    }

    private function fMedia(array $d, array $input): string
    {
        $mes = $this->mesLegible($d['mes']);
        $c = $d['creativos'];
        if ($input['nombre'] ?? null) {
            if ($c === []) {
                return "No encontré un creativo con \"{$input['nombre']}\" en **{$d['pais']}**, {$mes}.";
            }

            return implode("\n\n", array_map(fn ($x) => "**{$x['arte']}** (".ucfirst((string) $x['plataforma'])." · {$x['funnel']}) está **{$x['etiqueta']}** en {$mes}, comparado con {$x['comparables']} creativos de su grupo (misma plataforma, tipo de cuenta y etapa).\n\n{$x['explicacion']}", array_slice($c, 0, 3)));
        }
        $etiqueta = ['bueno' => 'sobre la media', 'promedio' => 'en la media', 'malo' => 'bajo la media'][$input['calificacion'] ?? ''] ?? null;
        if ($c === []) {
            return "No hay creativos {$etiqueta} en **{$d['pais']}**, {$mes}.";
        }
        $cabeza = ($input['vista'] ?? null) === 'apagar'
            ? "**Candidatos a apagar o renovar** en **{$d['pais']}**, {$mes}: {$d['total']} creativos están bajo la media de su grupo. Primero los que más gastan:"
            : ($etiqueta ? "**{$d['total']} creativos {$etiqueta}** en **{$d['pais']}**, {$mes}. Los de más gasto:" : "Creativos de **{$d['pais']}**, {$mes}, contra la media de su grupo:");
        $lineas = array_map(fn ($x) => "- **{$x['arte']}** (".ucfirst((string) $x['plataforma'])." · {$x['funnel']}, gasto {$this->valor('gasto', $x['gasto'])})".($etiqueta ? '' : " — {$x['etiqueta']}").": {$x['explicacion']}", array_slice($c, 0, 8));

        return $cabeza."\n\n".implode("\n", $lineas)."\n\n_{$d['grupo']}_";
    }

    private function fWeekly(array $d): string
    {
        [$a, $b] = [$d['semana_anterior'], $d['semana']];
        $rango = fn ($s) => $this->fechaLegible($s['desde']).' al '.$this->fechaLegible($s['hasta']);
        $cambio = fn ($x, $y) => $x && $y !== null ? $this->pct($y, $x) : '—';
        $met = ['gasto' => 'Gasto', 'nc' => 'NC', 'ordenes' => 'Órdenes', 'installs' => 'Installs', 'cac' => 'CAC', 'cpo' => 'CPO', 'cpi' => 'CPI'];
        $filas = array_map(fn ($k, $et) => [$et, $this->valor($k, $a[$k]), $this->valor($k, $b[$k]), $cambio($a[$k], $b[$k])], array_keys($met), $met);
        $filas[] = ['Onboarding (NC/installs)', $a['onboarding_pct'] !== null ? $a['onboarding_pct'].'%' : '—', $b['onboarding_pct'] !== null ? $b['onboarding_pct'].'%' : '—', '—'];

        return "**Weekly de {$d['pais']}**: semana del {$rango($b)} contra la del {$rango($a)}.\n\n"
            .$this->tabla(['Métrica', 'Semana anterior', 'Última semana', 'Cambio'], $filas)
            ."\n\n_{$d['fuente']}, datos al {$this->fechaLegible($d['corte'])}._";
    }

    private function fMejorDia(array $d): string
    {
        if ($d['mejor_dia_por_campania'] === []) {
            return "No hay NC por campaña en **{$d['pais']}**, {$this->mesLegible($d['mes'])}.";
        }
        $filas = array_map(fn ($x) => [$x['campania'], (string) $x['medio'], $this->fechaLegible($x['fecha']), $this->valor('nc', $x['nc']), $this->valor('gasto', $x['gasto'])], $d['mejor_dia_por_campania']);
        $top = $d['mejor_dia_por_campania'][0];

        return "Mejor día de NC por campaña en **{$d['pais']}**, {$this->mesLegible($d['mes'])}. El más alto fue **{$top['campania']}** el {$this->fechaLegible($top['fecha'])} con {$top['nc']} NC.\n\n"
            .$this->tabla(['Campaña', 'Medio', 'Mejor día', 'NC', 'Gasto ese día'], $filas);
    }

    private function fFuentes(array $d, array $input): string
    {
        $mes = $this->mesLegible($d['mes']).($d['parcial'] ? " (al {$this->fechaLegible($d['hasta'])})" : '');
        if (($input['vista'] ?? null) === 'funnel') {
            $f = $d['funnel_paid'];

            return "**Funnel paid de {$d['pais']}, {$mes}** (AppsFlyer):\n\n"
                .'- Installs: **'.number_format($f['installs'])."**\n"
                .'- NC: **'.number_format($f['nc']).'**'.($f['install_a_nc_pct'] !== null ? " ({$f['install_a_nc_pct']}% de los installs)" : '')."\n"
                .'- Órdenes: **'.number_format($f['ordenes']).'**'.($f['ordenes_por_nc'] !== null ? " ({$f['ordenes_por_nc']} por cada NC)" : '');
        }
        $tipos = $d['por_tipo'];
        $total = max(1, $tipos['paid']['nc'] + $tipos['organico']['nc'] + $tipos['otro']['nc']);
        $linea = fn (string $et, array $x) => "- {$et}: **".number_format($x['nc']).' NC** ('.number_format($x['nc'] / $total * 100, 0).'%), '.number_format($x['installs']).' installs, '.number_format($x['ordenes']).' órdenes';
        $gana = $tipos['paid']['nc'] >= $tipos['organico']['nc'] ? 'paid' : 'orgánico';
        $filas = array_map(fn ($c) => [$c['canal'], $c['tipo'] === 'organico' ? 'orgánico' : $c['tipo'], number_format($c['installs']), number_format($c['nc']), number_format($c['ordenes'])], array_slice($d['canales'], 0, 8));
        $nota = ($input['vista'] ?? null) === 'af_medios' ? "_Aquí están los installs de AppsFlyer por canal; los que reporta cada plataforma todavía no los tengo para compararlos._\n\n" : '';

        return $nota."**Canales en {$d['pais']}, {$mes}** (AppsFlyer): trae más nuevos clientes el **{$gana}**.\n\n"
            .$linea('Paid', $tipos['paid'])."\n".$linea('Orgánico', $tipos['organico'])."\n".$linea('Otros (CRM, BI, referidos…)', $tipos['otro'])
            ."\n\n".$this->tabla(['Canal', 'Tipo', 'Installs', 'NC', 'Órdenes'], $filas);
    }

    /** Una o varias consultas: las de dos partes se juntan en una respuesta. */
    private function combinar(array $partes): string
    {
        foreach ($partes as $p) {
            if ($p['error']) {
                return $p['error'];
            }
        }
        if (count($partes) === 1) {
            return $this->formatear($partes[0]['nombre'], $partes[0]['input'], $partes[0]['datos']);
        }

        $nombres = array_column($partes, 'nombre');
        if ($nombres === ['buscar_creativos', 'buscar_creativos']) {
            return $this->fDosCreativos($partes[0], $partes[1]);
        }
        if ($nombres === ['ranking_creativos', 'ranking_creativos']) {
            $nota = ($partes[0]['input']['nota_dia'] ?? false)
                ? "_Los resultados por creativo se cargan por mes, así que no hay un \"mejor de ayer\"; te muestro el último mes._\n\n" : '';
            $seccion = fn (array $p) => '**Por '.($p['input']['criterio'] ?? '').' ('.(self::ETIQUETA_METRICA[$p['datos']['metrica']] ?? $p['datos']['metrica']).")**\n\n".$this->fRanking($p['datos'], $p['input']);

            return $nota.'Hay dos formas de verlo: por volumen y por costo.'."\n\n".$seccion($partes[0])."\n\n".$seccion($partes[1]);
        }
        if ($nombres === ['control_gasto', 'gasto_hoy']) {
            return $this->fPlanHoy($partes[0]['datos'], $partes[1]['datos']);
        }

        return implode("\n\n", array_map(fn ($p) => $this->formatear($p['nombre'], $p['input'], $p['datos']), $partes));
    }

    /** "¿Cuánto debe gastar hoy FB-AWARENESS-INT?": el plan del día contra lo que lleva. */
    private function fPlanHoy(array $plan, array $hoy): string
    {
        if (count($plan['campanias']) !== 1) {
            return $this->fCampania($plan);
        }
        $c = $plan['campanias'][0];
        $nombre = $this->corto($c['nombre'], $c['campania']);
        $gastado = $c['mes_al_corte']['gasto'];

        // Lo que debe gastar hoy: el daily del Daily; si no hay, lo que le
        // falta del budget repartido en los días que quedan del plan.
        $debe = null;
        $porque = '';
        if ($c['daily']) {
            $debe = (float) $c['daily'];
            $porque = 'daily planeado en el Daily';
        } elseif ($c['budget']) {
            $fin = CarbonImmutable::parse($plan['plan']['fin'] ?? CarbonImmutable::parse($plan['corte'])->endOfMonth());
            $dias = (int) CarbonImmutable::parse($plan['corte'])->diffInDays($fin);
            if ($dias > 0) {
                $restante = max(0, $c['budget'] - $gastado);
                $debe = $restante / $dias;
                $porque = 'para cerrar su budget de '.$this->valor('gasto', $c['budget']).': le quedan '.$this->valor('gasto', $restante)." en {$dias} días";
            }
        }

        $texto = $debe !== null
            ? "**{$nombre}** (".ucfirst((string) $c['medio']).") debería gastar **{$this->valor('gasto', $debe)}** hoy ({$porque})."
            : "**{$nombre}** no tiene daily ni budget en el Daily, así que no hay un presupuesto del día para compararla.";

        $lleva = $hoy['total']['gasto'] ?? 0;
        $hora = ($hoy['actualizado'] ?? null) ? CarbonImmutable::parse($hoy['actualizado'])->format('H:i').' hora CDMX' : null;
        if ($lleva > 0) {
            $texto .= "\n\nHoy lleva **{$this->valor('gasto', $lleva)}**".($hora ? " (al {$hora})" : '')
                .($debe ? ', '.number_format($lleva / $debe * 100, 0).'% de lo del día.' : '.');
        } else {
            $texto .= "\n\nHoy no ha gastado".($hora ? " (al {$hora})" : '')
                .(($hoy['ultimo_dia_con_gasto'] ?? null) ? "; su último gasto fue el {$this->fechaLegible($hoy['ultimo_dia_con_gasto'])}." : '.');
        }

        return $texto."\n\nEn el mes lleva {$this->valor('gasto', $gastado)} al {$this->fechaLegible($plan['corte'])}.";
    }

    /** "¿Qué alertas hay?": agrupadas por campaña, sin la tabla de campañas. */
    private function fAlertas(array $d): string
    {
        return "**Alertas de control de gasto de {$d['pais']}** al {$this->fechaLegible($d['corte'])}.\n\n".$this->alertasAgrupadas($d, 10);
    }

    private function alertasAgrupadas(array $d, int $maximo): string
    {
        if ($d['alertas'] === []) {
            return 'Sin alertas abiertas.';
        }
        $grupos = collect($d['alertas'])->groupBy(fn ($a) => $a['campania'] ?? $a['titulo'])
            ->map(function ($g) {
                // La más fuerte: el porcentaje más alto del título.
                $fuerte = $g->sortByDesc(fn ($a) => preg_match('/([+-]?\d+)%/', $a['titulo'], $m) ? abs((int) $m[1]) : 0)->first();

                return [
                    'nombre' => $this->corto($fuerte['nombre'] ?? null, $fuerte['campania'] ?? $fuerte['titulo']),
                    'responsable' => $fuerte['responsable'] ?? null,
                    'medio' => $fuerte['medio'] ?? null,
                    'titulo' => $fuerte['titulo'],
                    'cuantas' => $g->count(),
                    'sin_revisar' => $g->whereNull('revisada_por')->count(),
                ];
            })
            ->sortByDesc(fn ($g) => [$g['sin_revisar'] > 0, $g['cuantas']])->values();

        $sinRevisar = collect($d['alertas'])->whereNull('revisada_por')->count();
        $lineas = [count($d['alertas']).' alertas en '.$grupos->count().' campañas'.($sinRevisar < count($d['alertas']) ? " ({$sinRevisar} sin revisar)" : '').':'];
        foreach ($grupos->take($maximo) as $g) {
            $lineas[] = "- **{$g['nombre']}**".($g['medio'] ? " ({$g['medio']})" : '').": {$g['titulo']}".($g['responsable'] ? " · responsable: {$g['responsable']}" : '').($g['cuantas'] > 1 ? " · {$g['cuantas']} alertas" : '').($g['sin_revisar'] === 0 ? ' · revisadas' : '');
        }
        if ($grupos->count() > $maximo) {
            $lineas[] = '- y '.($grupos->count() - $maximo).' campañas más (en Control de gasto).';
        }

        return implode("\n", $lineas);
    }

    /** Nombre corto: el del Daily, o lo que va después del último "_" (TKT-CONVERSION-…). */
    private function corto(?string $nombre, ?string $campania): string
    {
        if ($nombre) {
            return $nombre;
        }
        $campania = (string) $campania;

        return str_contains($campania, '_') ? substr($campania, strrpos($campania, '_') + 1) : $campania;
    }

    private function minimoTexto(array $vm): string
    {
        return $vm['base'] === 'gasto'
            ? $this->valor('gasto', $vm['valor']).' de gasto'
            : number_format($vm['valor']).' '.(self::ETIQUETA_BASE[$vm['base']] ?? $vm['base']);
    }

    private function fHistorial(array $d, array $input = []): string
    {
        $eventos = $d['eventos'];
        $filtro = [];
        if ($medio = $input['medio'] ?? null) {
            $eventos = array_values(array_filter($eventos, fn ($e) => str_contains(Str::lower($e['texto']), $medio === 'meta' ? 'fb' : $medio) || str_contains(Str::lower($e['texto']), $medio)));
            $filtro[] = ucfirst($medio);
        }
        if ($dias = $input['dias'] ?? null) {
            $desde = CarbonImmutable::now()->subDays($dias);
            $eventos = array_values(array_filter($eventos, fn ($e) => $e['en'] && CarbonImmutable::parse($e['en'])->gte($desde)));
            $filtro[] = "últimos {$dias} días";
        }
        $de = $filtro ? ' ('.implode(', ', $filtro).')' : '';
        if ($eventos === []) {
            return "No hay cambios registrados en **{$d['pais']}**{$de}.";
        }
        $lineas = ["Últimos cambios en **{$d['pais']}**{$de}:"];
        foreach (array_slice($eventos, 0, 15) as $e) {
            $lineas[] = '- '.($e['en'] ? CarbonImmutable::parse($e['en'])->setTimezone('America/Mexico_City')->format('d/m H:i').' · ' : '')."**{$e['quien']}**: {$e['texto']}";
        }

        return implode("\n", $lineas);
    }

    private function ayuda(bool $esEpa): string
    {
        $ejemplos = [
            '"¿Cuáles son los 5 mejores creativos por CAC de noviembre?"',
            '"Peores creativos de Conversion en Meta por CPO"',
            '"Resumen del mes pasado" o "¿Cómo nos fue en octubre?"',
            '"¿Cómo le fue a CHIELERA?" (el nombre del arte en mayúsculas o entre comillas)',
        ];
        if ($esEpa) {
            array_push($ejemplos, '"¿Cómo quedaron las últimas cargas?"', '"¿Qué alertas de control de gasto hay?"', '"Venta real de noviembre"', '"Historial de cambios"');
        }

        return "Por ahora respondo en modo básico (sin IA), así que entiendo preguntas como estas:\n\n- ".implode("\n- ", $ejemplos)
            ."\n\nPuedes agregar el país (\"en Ecuador\"), el mes (\"de octubre\"), la plataforma (Meta, TikTok) o la etapa (Awareness, Conversion…).";
    }

    // ------------------------------------------------------------ apoyo

    private function texto(string $texto, callable $alTexto): array
    {
        $alTexto($texto);

        return ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $texto]], 'usage' => []];
    }

    private function tabla(array $cabeza, array $filas): string
    {
        $limpiar = fn ($v) => str_replace('|', '/', (string) $v);
        $md = '| '.implode(' | ', $cabeza)." |\n|".str_repeat(' --- |', count($cabeza));
        foreach ($filas as $f) {
            $md .= "\n| ".implode(' | ', array_map($limpiar, $f)).' |';
        }

        return $md;
    }

    private function valor(string $metrica, mixed $v): string
    {
        if ($v === null) {
            return '—';
        }

        return match ($metrica) {
            'gasto', 'cac', 'cpo', 'cpi', 'cpm' => '$'.number_format((float) $v, 2),
            'ctr' => number_format((float) $v, 2).'%',
            default => number_format((float) $v, 0),
        };
    }

    private function pct(float|int $actual, float|int $anterior): string
    {
        $p = ($actual - $anterior) / $anterior * 100;

        return ($p >= 0 ? '+' : '').number_format($p, 1).'%';
    }

    private function mesLegible(string $mes): string
    {
        [$a, $m] = explode('-', $mes);

        return self::NOMBRE_MES[(int) $m].' '.$a;
    }
}
