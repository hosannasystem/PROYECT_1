<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de una parada: qué dato corrigió Recursos Humanos (o si la anuló), quién y cuándo. */
class EstadoPersonalCambio extends Model
{
    public const UPDATED_AT = null;

    public const CAMPOS = ['estado' => 'Estado', 'inicio' => 'Inicia', 'fin' => 'Fin', 'motivo' => 'Motivo', 'anulado' => 'Anuló el registro'];

    protected $table = 'estados_personal_cambios';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
