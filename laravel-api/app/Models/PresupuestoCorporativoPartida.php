<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un grupo (sin grupo_id) o una partida de un presupuesto corporativo. El ítem (1.2) sale del orden. */
class PresupuestoCorporativoPartida extends Model
{
    protected $table = 'presupuesto_corporativo_partidas';

    /** La mano de obra por persona dice de qué tipo es. */
    public const TIPOS = ['MAESTRO', 'OFICIAL', 'PEÓN'];

    protected $appends = ['descripcion'];

    /** Todo lo limpia App\Services\PresupuestosCorporativos antes de guardar. */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'grupo_id' => 'integer', 'unidad_medida_id' => 'integer', 'cantidad' => 'float', 'precio' => 'float', 'total' => 'float'];
    }

    public function partidas(): HasMany
    {
        return $this->hasMany(self::class, 'grupo_id')->orderBy('orden');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'grupo_id');
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(PresupuestoCorporativo::class, 'presupuesto_corporativo_id');
    }

    /** «MANO DE OBRA - OFICIAL»: el nombre con su tipo, si lleva. */
    public function getDescripcionAttribute(): string
    {
        return $this->nombre.($this->tipo_personal ? ' - '.$this->tipo_personal : '');
    }

    /** «1.2»: el orden de su grupo y el suyo. */
    public function getItemAttribute(): string
    {
        return ($this->grupo ? $this->grupo->orden.'.' : '').$this->orden;
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_medida_id');
    }
}
