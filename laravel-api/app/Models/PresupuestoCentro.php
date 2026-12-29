<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Centro de costo adicional de una obra, o un grupo de ellos (es_titulo). Ver App\Services\CentrosAdicionales. */
class PresupuestoCentro extends Model
{
    protected $table = 'presupuesto_centros';

    /** Todo lo fija CentrosAdicionales::guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['presupuesto_id' => 'integer', 'es_titulo' => 'boolean', 'activo' => 'boolean'];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }
}
