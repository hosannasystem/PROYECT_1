<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de comprobante de una empresa (FACTURA, BOLETA, RECIBO POR
 * HONORARIOS, OTROS...). Nombre en mayúsculas, único en la empresa. No se
 * borra: se desactiva (deja de ofrecerse para registros nuevos).
 */
class TipoComprobante extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tipos_comprobante';

    /** Los que trae cada empresa nueva. Se pueden cambiar o desactivar. */
    public const INICIALES = ['FACTURA', 'BOLETA', 'RECIBO POR HONORARIOS', 'OTROS'];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Crea los tipos iniciales en una empresa nueva (no duplica nombres). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre) {
            if (! static::where('empresa_id', $empresaId)->where('nombre', $nombre)->exists()) {
                $tipo = new static(['nombre' => $nombre]);
                $tipo->empresa_id = $empresaId;
                $tipo->save();
            }
        }
    }
}
