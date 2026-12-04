<?php

namespace App\Services\Asistente;

use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Claude con respaldo en el modo básico (2026-12-04): el Asistente nunca se
 * queda sin responder porque falle la IA.
 *
 * - Llave rechazada, sin permiso o sin saldo: responde el modo básico y no
 *   se vuelve a intentar con Claude por 30 minutos (reintentar con una llave
 *   mala solo genera errores).
 * - Caída momentánea (sin conexión, saturado, 5xx): el modo básico contesta
 *   el resto de esa pregunta; la siguiente vuelve a intentar con Claude.
 */
class ClienteChatConRespaldo implements ClienteChat
{
    public const CLAVE_PAUSA = 'asistente:ia-pausada';

    private const MINUTOS_PAUSA = 30;

    /** Ya falló en esta pregunta: el resto la contesta el modo básico. */
    private bool $soloBasico = false;

    public function __construct(
        private readonly ClienteChatAnthropic $ia,
        private readonly ClienteChatSinIa $basico,
    ) {}

    /** ¿Responde Claude? (hay llave y no está en pausa por un rechazo). */
    public static function iaDisponible(): bool
    {
        return (bool) config('services.anthropic.api_key') && ! Cache::has(self::CLAVE_PAUSA);
    }

    public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array
    {
        if ($this->soloBasico || ! self::iaDisponible()) {
            return $this->basico->responder($system, $mensajes, $herramientas, $alTexto);
        }

        try {
            return $this->ia->responder($system, $mensajes, $herramientas, $alTexto);
        } catch (AuthenticationException|PermissionDeniedException|PaymentRequiredException $e) {
            Cache::put(self::CLAVE_PAUSA, class_basename($e), now()->addMinutes(self::MINUTOS_PAUSA));
            Log::warning('Asistente: Anthropic rechazó la llave; modo básico por '.self::MINUTOS_PAUSA.' min', ['error' => class_basename($e)]);
        } catch (APIException|RuntimeException $e) {
            $this->soloBasico = true;
            Log::warning('Asistente: Anthropic no respondió; esta vez responde el modo básico', ['error' => $e->getMessage()]);
        }

        return $this->basico->responder($system, $mensajes, $herramientas, $alTexto);
    }
}
