<?php

namespace App\Models;

use App\Models\Concerns\PerteneceACuenta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Evento del Timeline de un país (2026-12-07): feriado, ley seca, promo,
 * cambio de presupuesto… Lo sugerido (feriados) no cuenta hasta que alguien
 * de EPA lo confirma.
 */
class TimelineEvento extends Model
{
    use PerteneceACuenta, SoftDeletes;

    protected $table = 'timeline_eventos';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    const DELETED_AT = 'borrado_en';

    protected $fillable = [
        'pais_id', 'region', 'desde', 'hasta', 'titulo', 'descripcion', 'categoria', 'impacto', 'plataformas',
        'visible_cliente', 'origen', 'estado', 'fuente_url', 'deteccion_id', 'creado_por', 'actualizado_por',
    ];

    // desde/hasta quedan como texto Y-m-d (sin cast de fecha) para que las
    // comparaciones y el índice único funcionen igual en MySQL y SQLite.
    protected function casts(): array
    {
        return [
            'plataformas' => 'array',
            'visible_cliente' => 'boolean',
        ];
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /** Lo que puede ver un cliente: confirmado y marcado como visible. */
    public function scopeParaCliente(Builder $q): Builder
    {
        return $q->where('estado', 'confirmado')->where('visible_cliente', true);
    }

    /** Eventos que tocan el rango [desde, hasta]. */
    public function scopeEntre(Builder $q, string $desde, string $hasta): Builder
    {
        return $q->where('desde', '<=', $hasta)->where('hasta', '>=', $desde);
    }

    public static function esInterna(string $categoria): bool
    {
        return (bool) (config("timeline.categorias.{$categoria}.interna") ?? false);
    }
}
