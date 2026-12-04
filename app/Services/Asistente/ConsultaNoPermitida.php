<?php

namespace App\Services\Asistente;

use RuntimeException;

/**
 * Una consulta que el usuario no puede hacer (país ajeno, dato solo para
 * EPA) o con datos inválidos. El mensaje se le devuelve a la IA tal cual
 * para que se lo explique a la persona.
 */
class ConsultaNoPermitida extends RuntimeException {}
