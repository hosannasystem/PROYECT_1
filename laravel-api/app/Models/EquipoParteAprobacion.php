<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Decisión de quien aprueba un parte diario: lo aprobó o lo devolvió con un motivo. */
class EquipoParteAprobacion extends Model
{
    protected $table = 'equipo_parte_aprobaciones';

    protected $fillable = ['rol', 'decision', 'nombre', 'cuenta_empleado_id', 'motivo'];

    protected function casts(): array
    {
        return ['anulada' => 'boolean'];
    }
}
