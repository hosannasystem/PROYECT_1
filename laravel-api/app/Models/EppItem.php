<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un EPP (CASCO, CHALECO…) de un folio del kardex. Lo guarda EppFolio. */
class EppItem extends Model
{
    protected $table = 'epp_items';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['orden' => 'integer'];
    }

    public function folio(): BelongsTo
    {
        return $this->belongsTo(EppFolio::class, 'epp_folio_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(EppEntrega::class, 'epp_item_id')->orderBy('numero');
    }
}
