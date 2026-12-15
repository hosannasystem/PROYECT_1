<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de cambio de una empresa en una fecha: cuántos soles (PEN) vale
 * 1 dólar (USD). Uno por día, hasta 3 decimales. No se borra: se corrige.
 */
class TipoCambio extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tipos_cambio';

    /** Primera y última fecha que se pueden registrar. */
    public const FECHA_MINIMA = '2000-01-01';

    public const FECHA_MAXIMA = '2100-12-31';

    /** Valor más alto que se puede escribir (10 dígitos, 3 decimales). */
    public const VALOR_MAXIMO = 9999999.999;

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['fecha', 'valor'];

    protected function casts(): array
    {
        // valor como texto con 3 decimales: no se pierden decimales en el camino.
        return ['fecha' => 'date:Y-m-d', 'valor' => 'decimal:3'];
    }

    /**
     * Tipo de cambio que vale para una fecha: el de ese día o, si no hay
     * (fin de semana, feriado), el último registrado antes. Null si no hay
     * ninguno anterior. Lo usarán los reportes para pasar dólares a soles.
     */
    public static function vigente(int $empresaId, string $fecha): ?self
    {
        return static::where('empresa_id', $empresaId)
            ->where('fecha', '<=', $fecha)
            ->orderByDesc('fecha')
            ->first();
    }
}
