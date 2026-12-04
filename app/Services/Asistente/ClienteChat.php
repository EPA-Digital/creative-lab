<?php

namespace App\Services\Asistente;

/**
 * Un turno del modelo. Separado para poder probar el Asistente sin llamar
 * a la API (en tests se reemplaza por uno falso).
 */
interface ClienteChat
{
    /**
     * @param  list<array<string, mixed>>  $system
     * @param  list<array<string, mixed>>  $mensajes
     * @param  list<array<string, mixed>>  $herramientas
     * @param  callable(string): void  $alTexto  recibe el texto a medida que llega
     * @return array<string, mixed> el mensaje completo, con la forma de la API (content, stop_reason, usage)
     */
    public function responder(array $system, array $mensajes, array $herramientas, callable $alTexto): array;
}
