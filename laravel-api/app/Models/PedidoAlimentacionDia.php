<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Los platos de una comida en un día de un pedido de alimentación. */
class PedidoAlimentacionDia extends Model
{
    public $timestamps = false;

    protected $table = 'pedido_alimentacion_dias';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'cantidad' => 'integer', 'conforme' => 'integer', 'valorizar' => 'boolean', 'conforme_en' => 'datetime'];
    }
}
