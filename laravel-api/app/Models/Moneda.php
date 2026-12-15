<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Moneda de una empresa (PEN, USD...). Código de 3 letras y nombre en
 * mayúsculas, únicos en la empresa; el símbolo puede repetirse. No se
 * borra: se desactiva (deja de ofrecerse para registros nuevos).
 */
class Moneda extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'monedas';

    /** Las que trae cada empresa nueva: código => [nombre, símbolo]. Se pueden cambiar. */
    public const INICIALES = [
        'PEN' => ['SOL PERUANO', 'S/'],
        'USD' => ['DÓLAR ESTADOUNIDENSE', '$'],
    ];

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['codigo', 'nombre', 'simbolo', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Crea las monedas iniciales en una empresa nueva (no duplica códigos ni nombres). */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $codigo => [$nombre, $simbolo]) {
            $existe = static::where('empresa_id', $empresaId)
                ->where(fn ($q) => $q->where('codigo', $codigo)->orWhere('nombre', $nombre))
                ->exists();
            if (! $existe) {
                $moneda = new static(['codigo' => $codigo, 'nombre' => $nombre, 'simbolo' => $simbolo]);
                $moneda->empresa_id = $empresaId;
                $moneda->save();
            }
        }
    }
}
