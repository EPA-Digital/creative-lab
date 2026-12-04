<?php

namespace App\Services\Asistente;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use RuntimeException;

/**
 * ClienteChat con el SDK oficial de Anthropic: streaming (el texto llega a
 * la pantalla mientras se escribe) y, si el modelo declina por política, la
 * API reintenta sola en el modelo de respaldo (fallbacks "default").
 */
class ClienteChatAnthropic implements ClienteChat
{
    public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array
    {
        $key = config('services.anthropic.api_key');
        if (! $key) {
            throw new RuntimeException('Falta ANTHROPIC_API_KEY en el entorno.');
        }

        $stream = (new Client(apiKey: $key))->beta->messages->createStream(
            maxTokens: 16000,
            messages: $mensajes,
            model: config('services.anthropic.modelo_asistente'),
            system: $system,
            tools: $herramientas,
            thinking: ['type' => 'adaptive'],
            outputConfig: ['effort' => config('services.anthropic.esfuerzo_asistente')],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        $acumulado = MessageAccumulator::forBetaMessages();
        foreach ($stream as $evento) {
            $acumulado->accumulate($evento);
            if ($evento instanceof BetaRawContentBlockDeltaEvent && $evento->delta instanceof BetaTextDelta) {
                $alTexto($evento->delta->text);
            }
        }

        return json_decode(json_encode($acumulado->message()), true);
    }
}
