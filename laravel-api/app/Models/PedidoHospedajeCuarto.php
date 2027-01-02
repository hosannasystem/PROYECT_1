<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una habitación del hotel, con su número, asignada a un pedido de hospedaje. */
class PedidoHospedajeCuarto extends Model
{
    public $timestamps = false;

    protected $table = 'pedido_hospedaje_cuartos';

    protected $guarded = ['*'];
}
