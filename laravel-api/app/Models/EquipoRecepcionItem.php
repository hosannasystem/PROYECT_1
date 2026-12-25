<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Accesorio revisado al recibir el equipo y al entregarlo. */
class EquipoRecepcionItem extends Model
{
    protected $fillable = [
        'orden', 'descripcion', 'cantidad', 'recibe', 'recibe_condicion', 'recibe_comentario',
        'entrega', 'entrega_condicion', 'entrega_comentario',
    ];

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'recibe' => 'boolean', 'entrega' => 'boolean'];
    }
}
