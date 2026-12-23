<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de una acción del trabajador: qué dato se corrigió (o si se borró), quién y cuándo. */
class AccionTrabajadorCambio extends Model
{
    public const UPDATED_AT = null;

    public const CAMPOS = [
        'fecha' => 'Fecha', 'indicador' => 'Indicador', 'puntaje' => 'Puntaje', 'observacion' => 'Observación', 'documento' => 'Doc. referencia', 'borrada' => 'Borró la acción',
    ];

    protected $table = 'acciones_trabajador_cambios';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
