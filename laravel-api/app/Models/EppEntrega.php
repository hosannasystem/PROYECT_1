<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una de las 6 entregas de un EPP del kardex: fecha, condición y N.º de vale. La guarda EppFolio. */
class EppEntrega extends Model
{
    public const CONDICION = 'FIRMADO';

    protected $table = 'epp_entregas';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['numero' => 'integer', 'fecha' => 'date:Y-m-d'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(EppItem::class, 'epp_item_id');
    }

    /** Para el historial: «01/12/2026 · vale 12». */
    public function texto(): string
    {
        return $this->fecha->format('d/m/Y').($this->vale !== null ? " · vale {$this->vale}" : ' · sin vale');
    }
}
