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

    public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array
    {
        $ultimo = end($mensajes);

        // Segunda vuelta: ya llegó el resultado de la consulta.
        if (is_array($ultimo['content']) && ($ultimo['content'][0]['type'] ?? null) === 'tool_result') {
            $pedida = collect($mensajes[count($mensajes) - 2]['content'])->firstWhere('type', 'tool_use');
            $resultado = $ultimo['content'][0];
            $datos = json_decode((string) $resultado['content'], true) ?? [];
            $texto = ($resultado['is_error'] ?? false)
                ? ($datos['error'] ?? 'No pude obtener ese dato.')
                : $this->formatear($pedida['name'], (array) ($pedida['input'] ?? []), $datos);

            return $this->texto($texto, $alTexto);
        }

        $pregunta = (string) $ultimo['content'];
        $esEpa = in_array('estado_cargas', array_column($herramientas, 'name'), true);
        $anteriores = collect($mensajes)->slice(0, -1)->where('role', 'user')->pluck('content')->filter(fn ($c) => is_string($c))->reverse()->implode(' ');
        [$nombre, $input] = $this->entender($pregunta, $esEpa, $anteriores);

        if ($nombre === null) {
            return $this->texto($this->ayuda($esEpa), $alTexto);
        }

        return [
            'stop_reason' => 'tool_use',
            'content' => [['type' => 'tool_use', 'id' => 'basico_'.Str::random(8), 'name' => $nombre, 'input' => $input]],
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

        // Lo de EPA se reconoce para todos: si un cliente lo pide, la
        // consulta le responde que no tiene acceso.
        if (preg_match('/\b(carga|cargas|cargue|importacion|importaciones|csv)\b/', $t)) {
            return ['estado_cargas', array_diff_key($base, ['mes' => 1])];
        }
        // Campañas que se apagaron o encendieron, según su gasto diario.
        if (preg_match('/se apag|apago|apagaron|apagada|encendi|encendio|encendieron|prendi|prendieron|pausad|reactiv|dejo de gastar|dejaron de gastar|empezo a gastar|empezaron a gastar/', $t)) {
            return ['control_gasto', [...array_diff_key($base, ['mes' => 1]), 'vista' => 'cambios']];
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
        $campania = $this->campania($pregunta);
        if ($campania && preg_match('/presupuesto|budget|gast|invers|como va|rinde|resultados|alerta/', $t)) {
            return ['control_gasto', [...array_diff_key($base, ['mes' => 1]), 'campania' => $campania, 'vista' => 'campania']];
        }
        if (preg_match('/alerta|control de gasto|presupuesto|budget|ultimos 7|ultima semana/', $t)) {
            return ['control_gasto', array_diff_key($base, ['mes' => 1])];
        }
        if (preg_match('/venta real|conciliacion|cuadra|cuadran/', $t)) {
            return ['venta_real', $base];
        }
        if (preg_match('/historial|quien cambio|quien modifico|cambios/', $t)) {
            return ['historial_cambios', array_diff_key($base, ['mes' => 1])];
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
            'nc' => '/\bnc\b|new customers?|clientes nuevos|nuevos clientes/',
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
        if (preg_match('/\b(creativo|arte|anuncio|ad)\s+(?:de\s+|del\s+|llamado\s+)?([\p{L}0-9_-]{3,})/iu', $pregunta, $m)) {
            return $m[2];
        }

        return null;
    }

    // ------------------------------------------------------------ formatear

    private function formatear(string $consulta, array $input, array $d): string
    {
        return match ($consulta) {
            'ranking_creativos' => $this->fRanking($d, $input),
            'resumen_mes' => ($input['comparar'] ?? false) && $d['mes_anterior'] ? $this->fComparacionMeses($d, $input['destacar'] ?? null) : $this->fResumen($d),
            'buscar_creativos' => $this->fBuscar($d),
            'comparar_meses' => $this->fComparar($d),
            'meses_disponibles' => "Meses con datos en **{$d['pais']}**: ".implode(', ', array_map(fn ($m) => $this->mesLegible($m), $d['meses'])).'.',
            'estado_cargas' => $this->fCargas($d),
            'venta_real' => $this->fVentaReal($d),
            'control_gasto' => match ($input['vista'] ?? null) {
                'cambios' => $this->fCambiosCampanias($d),
                'campania' => $this->fCampania($d),
                default => $this->fControl($d),
            },
            'gasto_hoy' => $this->fGastoHoy($d),
            'historial_cambios' => $this->fHistorial($d),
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
            return $cabeza."\n\nNingún creativo cumple esos filtros.";
        }

        // Pidió uno solo ("el mejor"): una frase, no una tabla.
        if (($input['limite'] ?? null) === 1) {
            $c = $d['creativos'][0];
            $claves = array_values(array_unique([$d['metrica'], 'gasto', 'nc', 'ordenes', 'cac', 'ctr']));
            $quien = $d['orden'] === 'mejores' ? 'mejor' : 'peor';
            $nota = ($d['volumen_minimo'] ?? null) ? "\n\n_Entre {$d['creativos_considerados']} creativos con al menos ".number_format($d['volumen_minimo']['valor']).' '.self::ETIQUETA_BASE[$d['volumen_minimo']['base']].'. Pide "los 5 mejores" para ver más._' : '';

            return "El {$quien} creativo por **{$etiqueta}** en **{$d['pais']}**, {$this->mesLegible($d['mes'])}".($filtros ? ' ('.implode(', ', $filtros).')' : '')
                .", fue **{$c['arte']}** (".ucfirst((string) $c['plataforma'])." · {$c['funnel']}): "
                .implode(', ', array_map(fn ($k) => (self::ETIQUETA_METRICA[$k] ?? $k).' '.$this->valor($k, $c[$k]), $claves)).'.'.$nota;
        }

        $columnas = array_values(array_unique([$d['metrica'], 'gasto', 'nc', 'cac']));
        $filas = [];
        foreach ($d['creativos'] as $i => $c) {
            $filas[] = [(string) ($i + 1), $c['arte'] ?? $c['nombre'] ?? '—', ucfirst((string) $c['plataforma']), $c['funnel'], ...array_map(fn ($k) => $this->valor($k, $c[$k]), $columnas)];
        }
        $nota = ($d['volumen_minimo'] ?? null) ? "\n\n_Solo creativos con al menos ".number_format($d['volumen_minimo']['valor']).' '.self::ETIQUETA_BASE[$d['volumen_minimo']['base']]." (2% del total o más), para que el {$etiqueta} sea confiable._" : '';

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
        $texto = "**Control de gasto de {$d['pais']}** al {$d['corte']}.\n\n";
        if ($d['alertas'] === []) {
            $texto .= "Sin alertas abiertas.\n";
        } else {
            $texto .= '**Alertas ('.count($d['alertas'])."):**\n";
            foreach (array_slice($d['alertas'], 0, 10) as $a) {
                $texto .= "- {$a['titulo']}".(isset($a['campania']) ? " — {$a['campania']}" : '').(isset($a['medio']) ? " ({$a['medio']})" : '').($a['revisada_por'] ? " · revisada por {$a['revisada_por']}" : '')."\n";
            }
        }

        $filas = array_map(fn ($c) => [
            $c['nombre'] ?: $c['campania'], (string) $c['medio'],
            $this->valor('gasto', $c['ultimos_7_dias']['gasto']), $this->valor('gasto', $c['mes_al_corte']['gasto']),
            $this->valor('nc', $c['mes_al_corte']['nc']), $this->valor('cac', $c['mes_al_corte']['cac']),
            $c['budget'] ? $this->valor('gasto', $c['budget']) : '—',
        ], array_slice($d['campanias'], 0, 10));

        return $texto."\n**Campañas con más gasto en el mes**\n\n".$this->tabla(['Campaña', 'Medio', 'Gasto 7 días', 'Gasto mes', 'NC mes', 'CAC mes', 'Budget'], $filas);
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

    private function fechaLegible(string $fecha): string
    {
        $f = CarbonImmutable::parse($fecha);

        return $f->day.' de '.self::NOMBRE_MES[$f->month];
    }

    private function fHistorial(array $d): string
    {
        if ($d['eventos'] === []) {
            return "No hay cambios registrados en **{$d['pais']}**.";
        }
        $lineas = ["Últimos cambios en **{$d['pais']}**:"];
        foreach ($d['eventos'] as $e) {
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
