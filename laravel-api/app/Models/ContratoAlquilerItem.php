<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un equipo del contrato de alquiler: horas máquina, tarifa sin IGV y horas mínimas al mes. */
class ContratoAlquilerItem extends Model
{
    public const UNIDAD = 'HM';

    protected $fillable = ['orden', 'equipo_id', 'concepto', 'cantidad', 'precio', 'horas_minimas'];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:2', 'precio' => 'decimal:2', 'horas_minimas' => 'decimal:2'];
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function total(): float
    {
        return (float) Apu::redondear(bcmul((string) $this->cantidad, (string) $this->precio, 6), 2);
    }
}
