<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * El trabajador justifica una falta (dentro del plazo de días hábiles).
 * Conversación corta con RRHH hasta que la ACEPTA (luego RRHH cambia la
 * letra a mano) o la declara IMPROCEDENTE (la casilla queda bloqueada).
 */
class TareoJustificacion extends Model
{
    protected $table = 'tareo_justificaciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['respondido_en' => 'datetime'];
    }

    public function dia(): BelongsTo
    {
        return $this->belongsTo(TareoDia::class, 'tareo_dia_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(TareoJustificacionMensaje::class)->orderBy('id');
    }
}
