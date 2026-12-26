<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Cronograma de mantenimiento de un equipo: el borrador y lo enviado al operador. Reglas en MantenimientosEquipos. */
class EquipoCronograma extends Model
{
    use PerteneceAEmpresa;

    public const CLASES = ['preventivo' => 'PREVENTIVO', 'correctivo' => 'CORRECTIVO'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['borrador' => 'array', 'enviado' => 'array', 'enviado_en' => 'datetime', 'version' => 'integer'];
    }
}
