<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comentario del gerente (user_id) o del administrador corporativo
 * (empleado_id) sobre un requerimiento, ej. «CAMBIAR DE PROVEEDOR POR LA
 * DEMORA». Puede haber varios; el logístico los ve.
 */
class RequerimientoComentario extends Model
{
    protected $table = 'requerimiento_comentarios';

    /** Todo lo llena el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'requerimiento_id' => 'integer',
            'user_id' => 'integer',
            'empleado_id' => 'integer',
        ];
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }
}
