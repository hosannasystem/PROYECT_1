<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Rubro de los proveedores de una empresa: a qué se dedican (un proveedor
 * puede tener varios). Nombre en mayúsculas, único en la empresa. No se
 * borra: se desactiva. Los que tienen `clave` los usan los pedidos de
 * hospedaje y alimentación: se les puede cambiar el nombre, no desactivar.
 */
class RubroProveedor extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rubros_proveedor';

    public const HOSPEDAJE = 'hospedaje';

    public const ALIMENTACION = 'alimentacion';

    /** Los que trae cada empresa nueva: nombre => clave. */
    public const INICIALES = ['HOSPEDAJE' => self::HOSPEDAJE, 'ALIMENTACION' => self::ALIMENTACION, 'FERRETERIA Y MATERIALES' => null, 'ALQUILER DE EQUIPOS' => null, 'SERVICIOS GENERALES' => null];

    /** empresa_id y clave los fija el sistema. */
    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre => $clave) {
            if (! static::where('empresa_id', $empresaId)->where('nombre', $nombre)->exists()) {
                (new static)->forceFill(['empresa_id' => $empresaId, 'nombre' => $nombre, 'clave' => $clave])->save();
            }
        }
    }

    /** Para elegir: los activos. @return Collection<int, static> */
    public static function activos(int $empresaId): Collection
    {
        return static::where('empresa_id', $empresaId)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])->toBase();
    }

    /**
     * Revisa los elegidos: al menos uno, de la empresa y activos (o que ya tenía).
     *
     * @param  array<int, int>  $tenia
     * @return array<int, int>
     */
    public static function elegidos(int $empresaId, array $ids, array $tenia = []): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $validos = static::where('empresa_id', $empresaId)->whereIn('id', $ids)->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $tenia))->count();
        if (! $ids || $validos !== count($ids)) {
            throw ValidationException::withMessages(['rubros' => [$ids ? 'Un rubro ya no existe o está inactivo. Vuelve a cargar la página.' : 'Elige al menos un tipo de proveedor.']]);
        }

        return $ids;
    }
}
