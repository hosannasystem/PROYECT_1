<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cuántas habitaciones de un tipo lleva un pedido de hospedaje. */
class PedidoHospedajeHabitacion extends Model
{
    public $timestamps = false;

    protected $table = 'pedido_hospedaje_habitaciones';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['cantidad' => 'integer'];
    }
}
