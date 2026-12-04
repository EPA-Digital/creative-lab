<?php

namespace App\Models;

use App\Models\Concerns\PerteneceACuenta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversación del Asistente (2026-12-04). Cada una es de un usuario y una
 * cuenta; nadie más la ve.
 */
class AsistenteConversacion extends Model
{
    use PerteneceACuenta;

    protected $table = 'asistente_conversaciones';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    protected $fillable = ['user_id', 'pais_id', 'titulo'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(AsistenteMensaje::class, 'conversacion_id')->orderBy('id');
    }
}
