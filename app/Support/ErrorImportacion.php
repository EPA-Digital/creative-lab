<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Traduce el error técnico de una carga (Meta, TikTok, AppsFlyer, base de
 * datos...) a algo que cualquiera entienda: qué pasó, qué hacer y si
 * conviene reintentar (2026-12-02, pedido explícito: "una persona normal
 * intenta muchas veces").
 *
 * El texto técnico se sigue guardando tal cual en importaciones.error_mensaje
 * (sirve para depurar); esto se aplica al leerlo, así que también explica
 * errores viejos.
 *
 * Cuando una plataforma pide una pausa (límite de llamadas), se recuerda en
 * cache y las cargas nuevas se frenan hasta esa hora -- reintentar antes
 * solo alarga el bloqueo.
 */
final class ErrorImportacion
{
    private const CLAVE_PAUSA = 'pausa-api:';

    private const PLATAFORMAS = ['meta' => 'Meta', 'tiktok' => 'TikTok', 'appsflyer' => 'AppsFlyer'];

    private const NOTA_DATOS = 'Lo que ya estaba cargado no se borró. Si la carga se cortó a medias, al volver a cargarla se completa sin duplicar nada.';

    /**
     * @return array{titulo: string, mensaje: string, accion: string, reintentable: bool, pausaMinutos: int|null, plataforma: string|null, detalle: string|null}
     */
    public static function explicar(?string $tecnico): array
    {
        $tecnico = trim((string) $tecnico);
        $plataforma = self::plataforma($tecnico);
        $nombre = self::PLATAFORMAS[$plataforma] ?? 'la plataforma';

        $e = fn (string $titulo, string $mensaje, string $accion, bool $reintentable, ?int $pausa = null) => [
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'accion' => $accion,
            'reintentable' => $reintentable,
            'pausaMinutos' => $pausa,
            'plataforma' => $plataforma,
            'detalle' => $tecnico !== '' ? $tecnico : null,
        ];

        // 1. Límite de llamadas: la plataforma frena por un rato.
        if (self::esLimiteDeLlamadas($tecnico, $plataforma)) {
            $minutos = ['meta' => 30, 'tiktok' => 10, 'appsflyer' => 60][$plataforma] ?? 30;

            return $e(
                "{$nombre} pidió una pausa",
                "Hicimos demasiadas consultas a {$nombre} en poco tiempo y bloqueó las nuevas por un rato. No es un problema de tu archivo ni de tus datos. ".self::NOTA_DATOS,
                'Espera a la hora indicada y reintenta una sola vez. Intentar antes hace que la pausa dure más.',
                true,
                $minutos,
            );
        }

        // 2. Acceso vencido o revocado: reintentar no lo arregla.
        if (preg_match('/Error validating access token|Session has expired|OAuthException|\(#190\)|code 4010[2-5]|access.?token (is )?(invalid|expired)|refresh token/i', $tecnico)) {
            return $e(
                "Venció el acceso del dashboard a {$nombre}",
                "{$nombre} ya no acepta la llave con la que el dashboard se conecta.",
                'Avísale al equipo de desarrollo para renovarla. Reintentar no lo arregla.',
                false,
            );
        }

        // 3. Sin permiso sobre una cuenta publicitaria.
        if (preg_match('/does not have permission|not authorized|permission|\(#10\)|\(#200\)|code 4000[12]|respondió 40[13]/i', $tecnico)) {
            if ($plataforma === 'appsflyer') {
                return $e(
                    'AppsFlyer rechazó el acceso',
                    'AppsFlyer no aceptó el token de esta cuenta o no tiene acceso a una de las apps.',
                    'Revisa el token y las apps en Cuentas → editar → Medición. Reintentar no lo arregla.',
                    false,
                );
            }
            $cuenta = preg_match('/(act_\d+)/', $tecnico, $m) ? " ({$m[1]})" : '';

            return $e(
                "Sin acceso a una cuenta de {$nombre}",
                "{$nombre} no dejó leer una de las cuentas publicitarias{$cuenta}.",
                'Revisa en Ajustes que el ID de la cuenta sea correcto y sigue activa. Si lo es, avísale al equipo de desarrollo para darle acceso.',
                false,
            );
        }

        // 4. Sin conexión o la plataforma está caída: suele ser momentáneo.
        if (preg_match('/cURL error|timed out|Connection (refused|reset)|Could not resolve|sin respuesta|respondió 5\d\d|Service Unavailable|Bad Gateway/i', $tecnico)) {
            return $e(
                "{$nombre} no respondió",
                "No logramos hablar con {$nombre}; suele ser algo momentáneo de su lado. ".self::NOTA_DATOS,
                'Reintenta en unos minutos. Si sigue fallando después de 2 o 3 intentos, avísale al equipo de desarrollo.',
                true,
            );
        }

        // 5. Errores al guardar.
        if (str_contains($tecnico, 'SQLSTATE[22001]')) {
            return $e(
                'Un dato no cabe al guardarlo',
                'Un nombre o texto del archivo es más largo de lo que el dashboard puede guardar.',
                'Avísale al equipo de desarrollo con el nombre del archivo. Reintentar no lo arregla.',
                false,
            );
        }
        if (str_contains($tecnico, 'SQLSTATE')) {
            return $e(
                'No se pudo guardar la información',
                'La base de datos rechazó parte de la carga. '.self::NOTA_DATOS,
                'Reintenta una vez. Si se repite, avísale al equipo de desarrollo.',
                true,
            );
        }
        if (preg_match('/Allowed memory size/i', $tecnico)) {
            return $e(
                'El archivo es demasiado grande',
                'El archivo trae más datos de los que se pueden procesar de una vez.',
                'Exporta el CSV por un rango más corto (por ejemplo, por quincena) y cárgalo por partes.',
                false,
            );
        }
        if (preg_match('/tardó más de \d+ minutos/', $tecnico, $m)) {
            return [...$e(
                'La carga tardó demasiado',
                "La carga se detuvo: {$m[0]}. ".self::NOTA_DATOS,
                'Reintenta una vez. Si se repite, avísale al equipo de desarrollo.',
                true,
            ), 'detalle' => null];
        }

        // 6. Mensajes que ya escribimos para personas: se muestran tal cual.
        if ($tecnico !== '' && ! self::esTecnico($tecnico)) {
            return [...$e('No se pudo completar la carga', $tecnico, '', false), 'detalle' => null];
        }

        return $e(
            'Algo falló en la carga',
            'Ocurrió un error inesperado. '.self::NOTA_DATOS,
            'Reintenta una vez. Si se repite, avísale al equipo de desarrollo y comparte el detalle técnico.',
            true,
        );
    }

    /**
     * Recuerda la pausa que pidió la plataforma, para frenar las cargas
     * nuevas hasta esa hora.
     */
    public static function registrarPausa(array $explicacion): void
    {
        if (! $explicacion['pausaMinutos'] || ! $explicacion['plataforma']) {
            return;
        }

        $hasta = CarbonImmutable::now()->addMinutes($explicacion['pausaMinutos']);
        Cache::put(self::CLAVE_PAUSA.$explicacion['plataforma'], $hasta->toIso8601String(), $hasta);
    }

    /**
     * La pausa vigente más larga, si alguna plataforma pidió una.
     *
     * @return array{plataforma: string, nombre: string, hasta: string}|null
     */
    public static function pausaActiva(): ?array
    {
        $activa = null;
        foreach (self::PLATAFORMAS as $clave => $nombre) {
            $hasta = Cache::get(self::CLAVE_PAUSA.$clave);
            if ($hasta && CarbonImmutable::parse($hasta)->isFuture() && (! $activa || $hasta > $activa['hasta'])) {
                $activa = ['plataforma' => $clave, 'nombre' => $nombre, 'hasta' => $hasta];
            }
        }

        return $activa;
    }

    /**
     * Respuesta para cuando alguien intenta cargar durante una pausa.
     *
     * @return array<string, mixed>
     */
    public static function respuestaPausa(array $pausa): array
    {
        $explicacion = [
            'titulo' => "{$pausa['nombre']} sigue en pausa",
            'mensaje' => "{$pausa['nombre']} bloqueó las consultas por un rato porque se hicieron demasiadas. No se envió nada y tu archivo sigue listo.",
            'accion' => 'Podrás cargar de nuevo a la hora indicada.',
            'reintentable' => true,
            'pausaMinutos' => null,
            'plataforma' => $pausa['plataforma'],
            'detalle' => null,
        ];

        return ['error' => $explicacion['mensaje'], 'explicacion' => $explicacion, 'pausaHasta' => $pausa['hasta']];
    }

    private static function esLimiteDeLlamadas(string $tecnico, ?string $plataforma): bool
    {
        if (preg_match('/request limit reached|too many (calls|requests)|too frequent|rate.?limit|\(#(4|17|32|613)\)|code 40100|respondió 429|limit reached/i', $tecnico)) {
            return $plataforma !== null;
        }

        return false;
    }

    private static function plataforma(string $tecnico): ?string
    {
        return match (true) {
            str_contains($tecnico, 'Meta') || str_contains($tecnico, 'graph.facebook') => 'meta',
            str_contains($tecnico, 'TikTok') || str_contains($tecnico, 'tiktok') => 'tiktok',
            str_contains($tecnico, 'AppsFlyer') || str_contains($tecnico, 'appsflyer') => 'appsflyer',
            default => null,
        };
    }

    private static function esTecnico(string $texto): bool
    {
        return (bool) preg_match('/SQLSTATE|Exception|respondió|cURL|https?:\/\/|[{}\[\]]|Call to|Undefined|on null|Stack trace|\.php/i', $texto);
    }
}
