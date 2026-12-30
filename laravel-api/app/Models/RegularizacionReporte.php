<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Permiso para llenar o corregir los reportes diarios de unas fechas pasadas. Reglas en App\Services\RegularizacionReportes. */
class RegularizacionReporte extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'regularizaciones_reportes';

    /** Todo lo fija RegularizacionReportes. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'cerrado_en' => 'datetime'];
    }

    public function incluye(string $fecha): bool
    {
        return $this->desde->toDateString() <= $fecha && $fecha <= $this->hasta->toDateString();
    }

    public function fechas(): string
    {
        return "{$this->desde->format('d/m/Y')} al {$this->hasta->format('d/m/Y')}";
    }
}
