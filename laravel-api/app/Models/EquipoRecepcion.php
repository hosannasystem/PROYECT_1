<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una recepción del equipo por su operador y, cuando la hay, su entrega. Reglas en OperadoresEquipos. */
class EquipoRecepcion extends Model
{
    public const MOTIVOS = ['cambio_guardia' => 'Cambio de guardia', 'renuncia' => 'Renuncia', 'otro' => 'Otro'];

    protected $table = 'equipo_recepciones';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'recibido_el' => 'date:Y-m-d', 'entregado_el' => 'date:Y-m-d',
            'recibido_en' => 'datetime', 'entregado_en' => 'datetime', 'confirmado_en' => 'datetime',
        ];
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(EquipoAsignacion::class, 'equipo_asignacion_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(EquipoRecepcionItem::class)->orderBy('orden');
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id,
            'operador' => $this->asignacion->nombre_completo,
            'turno' => EquipoAsignacion::TURNOS[$this->asignacion->turno],
            'recibido_el' => $this->recibido_el->toDateString(),
            'entregado_el' => $this->entregado_el?->toDateString(),
            'entregado_nombre' => $this->entregado_nombre,
            'motivo' => $this->motivo ? self::MOTIVOS[$this->motivo] : null,
            'confirmado_nombre' => $this->confirmado_nombre,
            'confirmado_en' => $this->confirmado_en?->toIso8601String(),
            'items' => $this->items->map->only(['id', 'descripcion', 'cantidad', 'recibe', 'recibe_condicion', 'recibe_comentario', 'entrega', 'entrega_condicion', 'entrega_comentario']),
        ];
    }
}
