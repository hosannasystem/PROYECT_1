<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lo que digitó quien elabora la valorización, por equipo. Null: se usa lo que dice el sistema. */
class ValorizacionProveedorItem extends Model
{
    public const CAMPOS = ['dias_no_disponibles', 'calentamiento', 'mantenimiento', 'horas_pagadas', 'horas_minimas_pagar', 'anterior_horas', 'anterior_monto', 'observacion', 'consideraciones'];

    /** Otras consideraciones: tipo => [sobre qué, signo]. Las horas cambian las trabajadas; los montos van sin IGV y sin penalidad. */
    public const CONSIDERACIONES = ['menos_horas' => ['horas', -1], 'mas_horas' => ['horas', 1], 'menos_monto' => ['monto', -1], 'mas_monto' => ['monto', 1]];

    public const MAX_CONSIDERACIONES = 10;

    protected $fillable = ['contrato_alquiler_item_id', ...self::CAMPOS];

    protected function casts(): array
    {
        return array_fill_keys(array_diff(self::CAMPOS, ['observacion', 'consideraciones']), 'float') + ['consideraciones' => 'array'];
    }
}
