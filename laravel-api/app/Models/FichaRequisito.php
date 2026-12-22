<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un requisito que el trabajador ya entregó en físico (lo marca Recursos Humanos). */
class FichaRequisito extends Model
{
    protected $table = 'ficha_requisitos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['recibido_en' => 'datetime'];
    }

    public function requisito(): BelongsTo
    {
        return $this->belongsTo(RrhhRequisito::class, 'rrhh_requisito_id');
    }
}
