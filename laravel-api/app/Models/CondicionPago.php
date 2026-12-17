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
    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre) {
            if (! static::where('empresa_id', $empresaId)->where('nombre', $nombre)->exists()) {
                $condicion = new static(['nombre' => $nombre]);
                $condicion->empresa_id = $empresaId;
                $condicion->save();
            }
        }
    }

    public function enUso(): bool
    {
        return Orden::where('condicion_pago_id', $this->id)->exists();
    }
}
