<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** La conformidad de una noche para un tipo de habitación de un pedido de hospedaje. */
class PedidoHospedajeNoche extends Model
{
    public $timestamps = false;

    protected $table = 'pedido_hospedaje_noches';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'cantidad' => 'integer', 'conforme' => 'integer', 'valorizar' => 'boolean', 'no_conformes' => 'array', 'conforme_en' => 'datetime'];
    }
}
