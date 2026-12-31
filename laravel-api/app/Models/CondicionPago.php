<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Condición de pago de las órdenes (CONTADO, CRÉDITO A 30 DÍAS...). Nombre
 * en mayúsculas, único en la empresa. La administra Logística. No se
 * borra si alguna orden la usa: se desactiva.
 */
class CondicionPago extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'condiciones_pago';

    /** Las que trae cada empresa nueva. Se pueden cambiar. */
    public const INICIALES = ['CONTADO', 'CRÉDITO A 15 DÍAS', 'CRÉDITO A 30 DÍAS'];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'dias', 'activo'];

    protected $attributes = ['activo' => true, 'dias' => 0];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'dias' => 'integer'];
    }

    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre) {
            if (! static::where('empresa_id', $empresaId)->where('nombre', $nombre)->exists()) {
                $condicion = new static(['nombre' => $nombre, 'dias' => self::diasDelNombre($nombre)]);
                $condicion->empresa_id = $empresaId;
                $condicion->save();
            }
        }
    }

    /** «CRÉDITO A 30 DÍAS» → 30; al contado, 0. */
    public static function diasDelNombre(string $nombre): int
    {
        return preg_match('/(\d{1,3})\s*D[IÍ]AS?/u', mb_strtoupper($nombre), $m) ? min(365, (int) $m[1]) : 0;
    }

    public function enUso(): bool
    {
        return Orden::where('condicion_pago_id', $this->id)->exists();
    }
}
