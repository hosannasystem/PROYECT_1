<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quién duerme en las habitaciones de un pedido de hospedaje: un trabajador de obra o un empleado. */
class PedidoHospedajePersona extends Model
{
    public $timestamps = false;

    protected $table = 'pedido_hospedaje_personas';

    protected $guarded = ['*'];

    /** «t5» (trabajador) o «e7» (empleado): como la maneja la pantalla. */
    public function getClaveAttribute(): string
    {
        return $this->trabajador_id !== null ? "t{$this->trabajador_id}" : "e{$this->empleado_id}";
    }
}
