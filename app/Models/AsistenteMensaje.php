<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un mensaje del Asistente: la pregunta (user) o la respuesta (assistant),
 * con las consultas que usó la IA y los tokens que costó.
 */
class AsistenteMensaje extends Model
{
    protected $table = 'asistente_mensajes';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = null;

    protected $fillable = ['conversacion_id', 'rol', 'contenido', 'consultas', 'creativos', 'uso'];

    protected function casts(): array
    {
        return ['consultas' => 'array', 'creativos' => 'array', 'uso' => 'array'];
    }

    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(AsistenteConversacion::class, 'conversacion_id');
    }
}
