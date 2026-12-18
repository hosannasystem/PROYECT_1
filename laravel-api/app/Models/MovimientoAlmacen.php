<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Movimiento de almacén: por ahora solo ENTRADAS (recepción de un envío
 * o reingreso). Más adelante: salidas con vale, inventario inicial… El
 * stock de un almacén es entradas − salidas.
 */
class MovimientoAlmacen extends Model
{
    use PerteneceAEmpresa;

    public const ENTRADA = 'entrada';

    public const SALIDA = 'salida';

    public const ORIGEN_RECEPCION = 'recepcion';

    public const ORIGEN_REINGRESO = 'reingreso';

    public const ORIGENES = [
        self::ORIGEN_RECEPCION => 'Recepción de material',
        self::ORIGEN_REINGRESO => 'Reingreso de material',
    ];

    protected $table = 'movimientos_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'fecha' => 'date:Y-m-d',
        ];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    /** Crea una entrada al stock del producto de un envío (por su recepción o un reingreso). */
    public static function entrada(EnvioAlmacenItem $item, int $almacenId, string $origen, Model $fuente, float $cantidad,
        string $fecha, ?string $estadoMaterial, ?string $ubicacion, Empleado $empleado): self
    {
        $m = new self;
        $m->forceFill([
            'empresa_id' => $empleado->empresa_id,
            'almacen_id' => $almacenId,
            'tipo' => self::ENTRADA,
            'origen' => $origen,
            'envio_almacen_item_id' => $origen === self::ORIGEN_RECEPCION ? $fuente->getKey() : null,
            'reingreso_almacen_id' => $origen === self::ORIGEN_REINGRESO ? $fuente->getKey() : null,
            'material_id' => $item->material_id,
            'descripcion' => $item->descripcion,
            'unidad_medida_id' => $item->unidad_medida_id,
            'cantidad' => $cantidad,
            'fecha' => $fecha,
            'estado_material' => $estadoMaterial,
            'ubicacion' => $ubicacion,
            'empleado_id' => $empleado->id,
        ])->save();

        return $m;
    }

    /**
     * Stock de un almacén: por material del catálogo, o por descripción +
     * unidad cuando el producto se escribió a mano. Solo filas con saldo.
     *
     * @return Collection<int, object{material_id: ?int, descripcion: string, unidad_medida_id: int, stock: string}>
     */
    public static function stock(int $almacenId): Collection
    {
        $saldo = "SUM(CASE WHEN tipo = 'entrada' THEN cantidad ELSE -cantidad END)";

        return DB::table('movimientos_almacen')
            ->where('almacen_id', $almacenId)
            ->selectRaw("material_id, MIN(descripcion) AS descripcion, unidad_medida_id, $saldo AS stock")
            ->groupByRaw('material_id, CASE WHEN material_id IS NULL THEN descripcion END, unidad_medida_id')
            ->havingRaw("$saldo <> 0")
            ->orderBy('descripcion')
            ->get();
    }
}
