<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lo que digitó quien elabora la valorización, por equipo. Null: se usa lo que dice el sistema. */
class ValorizacionProveedorItem extends Model
{
    public const CAMPOS = ['dias_no_disponibles', 'calentamiento', 'mantenimiento', 'horas_pagadas', 'horas_minimas_pagar', 'anterior_horas', 'anterior_monto', 'observacion'];

    protected $fillable = ['contrato_alquiler_item_id', ...self::CAMPOS];

    protected function casts(): array
    {
        return array_fill_keys(array_diff(self::CAMPOS, ['observacion']), 'float');
    }
}
