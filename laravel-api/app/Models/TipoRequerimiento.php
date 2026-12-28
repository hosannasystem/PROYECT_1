<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tipo de requerimiento de una empresa (SERVICIOS, MATERIALES...).
 * Nombre en mayúsculas y código numérico, únicos en la empresa. Cada uno
 * dice qué tipo de orden genera. No se borra: se desactiva (deja de
 * ofrecerse para requerimientos nuevos).
 */
class TipoRequerimiento extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tipos_requerimiento';

    /**
     * Los que trae cada empresa nueva: nombre => [código, abreviatura y
     * nombre del tipo de orden que genera]. Se pueden cambiar.
     */
    public const INICIALES = [
        'SERVICIOS' => [1, 'OS', 'SERVICIO'],
        'MATERIALES' => [2, 'OC', 'COMPRA'],
    ];

    public const RESTRINGIDO = 'restringido';

    /**
     * Cómo se llena el detalle del requerimiento: material (catálogo o a
     * mano), servicio (a mano) o restringido (ALIMENTACIÓN, HOSPEDAJE: a
     * mano, y solo los pide el administrador corporativo).
     */
    public const CLASES = [
        'material' => 'Materiales (catálogo o a mano)',
        'servicio' => 'Servicios (a mano)',
        self::RESTRINGIDO => 'Restringido (solo administrador corporativo)',
    ];

    public const ORDEN_ANTES = 'antes';

    public const ORDEN_DESPUES = 'despues';

    /** Cuándo se genera la orden (los que no son de materiales: siempre antes). */
    public const ORDEN_MOMENTOS = [
        self::ORDEN_ANTES => 'Antes de recibir en almacén',
        self::ORDEN_DESPUES => 'Después de recibir en almacén',
    ];

    /** Código más alto que se puede escribir. */
    public const CODIGO_MAXIMO = 99999;

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = ['nombre', 'codigo', 'tipo_orden_id', 'clase', 'orden_momento', 'activo'];

    protected $attributes = ['activo' => true, 'clase' => 'servicio', 'orden_momento' => self::ORDEN_ANTES];

    protected function casts(): array
    {
        return ['codigo' => 'integer', 'tipo_orden_id' => 'integer', 'activo' => 'boolean'];
    }

    public function tipoOrden(): BelongsTo
    {
        return $this->belongsTo(TipoOrden::class);
    }

    /**
     * Crea los tipos iniciales en una empresa nueva (después de sus tipos
     * de orden). No duplica nombres ni códigos; si la empresa no tiene el
     * tipo de orden que corresponde, ese inicial no se crea.
     */
    public static function crearIniciales(int $empresaId): void
    {
        foreach (self::INICIALES as $nombre => [$codigo, $abreviatura, $nombreOrden]) {
            $existe = static::where('empresa_id', $empresaId)
                ->where(fn ($q) => $q->where('nombre', $nombre)->orWhere('codigo', $codigo))
                ->exists();
            $tipoOrden = TipoOrden::where('empresa_id', $empresaId)->where('abreviatura', $abreviatura)->first()
                ?? TipoOrden::where('empresa_id', $empresaId)->where('nombre', $nombreOrden)->first();
            if (! $existe && $tipoOrden) {
                $tipo = new static([
                    'nombre' => $nombre, 'codigo' => $codigo, 'tipo_orden_id' => $tipoOrden->id,
                    'clase' => $abreviatura === 'OC' ? 'material' : 'servicio',
                ]);
                $tipo->empresa_id = $empresaId;
                $tipo->save();
            }
        }
    }
}
