<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un puesto pedido: cargo, cuántas personas, por cuánto tiempo y desde cuándo. */
class RequerimientoPersonalItem extends Model
{
    protected $table = 'requerimiento_personal_items';

    /** Todo lo limpia App\Services\RequerimientosPersonal antes de guardar. */
    protected $guarded = ['id'];

    public const TIEMPOS = ['dias' => ['DÍA', 'DÍAS'], 'meses' => ['MES', 'MESES'], 'anios' => ['AÑO', 'AÑOS']];

    protected $appends = ['tiempo_texto', 'experiencia_texto', 'regimen_texto'];

    protected function casts(): array
    {
        return ['cantidad' => 'integer', 'tiempo' => 'integer', 'experiencia' => 'integer', 'fase_proyecto_id' => 'integer', 'fecha_inicio' => 'date:Y-m-d'];
    }

    public function fase(): BelongsTo
    {
        return $this->belongsTo(FaseProyecto::class, 'fase_proyecto_id');
    }

    public function getTiempoTextoAttribute(): string
    {
        return self::texto($this->tiempo, $this->tiempo_unidad);
    }

    public function getExperienciaTextoAttribute(): string
    {
        return $this->experiencia ? self::texto($this->experiencia, $this->experiencia_unidad) : 'SIN EXPERIENCIA';
    }

    public function getRegimenTextoAttribute(): string
    {
        return FichaTrabajador::REGIMENES[$this->regimen] ?? '';
    }

    private static function texto(int $n, string $unidad): string
    {
        return $n.' '.self::TIEMPOS[$unidad][$n === 1 ? 0 : 1];
    }
}
