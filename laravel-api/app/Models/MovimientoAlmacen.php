<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Movimiento de almacén: entradas por recepción de un envío o reingreso,
 * por inventario inicial (Excel), y el par salida/entrada de un cambio de
 * ubicación o de una codificación para inventario, y la salida/entrada de
 * un movimiento entre almacenes y de su devolución, y la salida por robo o
 * extravío (con su entrada de vuelta si se anula), y la salida con vale
 * (lo que entrega el almacenero). El stock de un almacén es
 * entradas − salidas; cada fila del stock es material + área que lo pidió
 * + ubicación (+ código de inventario, si vino del inventario inicial).
 */
class MovimientoAlmacen extends Model
{
    use PerteneceAEmpresa;

    public const ENTRADA = 'entrada';

    public const SALIDA = 'salida';

    public const ORIGEN_RECEPCION = 'recepcion';

    public const ORIGEN_REINGRESO = 'reingreso';

    public const ORIGEN_UBICACION = 'ubicacion';

    public const ORIGEN_INVENTARIO = 'inventario';

    public const ORIGEN_CODIFICACION = 'codificacion';

    public const ORIGEN_TRASLADO = 'traslado';

    public const ORIGEN_DEVOLUCION = 'devolucion';

    public const ORIGEN_ROBO = 'robo';

    public const ORIGEN_VALE_SALIDA = 'vale_salida';

    public const ORIGEN_VALE_ENTRADA = 'vale_entrada';

    public const ORIGENES = [
        self::ORIGEN_RECEPCION => 'Recepción de material',
        self::ORIGEN_REINGRESO => 'Reingreso de material',
        self::ORIGEN_UBICACION => 'Cambio de ubicación',
        self::ORIGEN_INVENTARIO => 'Inventario inicial',
        self::ORIGEN_CODIFICACION => 'Codificación para inventario',
        self::ORIGEN_TRASLADO => 'Movimiento entre almacenes',
        self::ORIGEN_DEVOLUCION => 'Devolución entre almacenes',
        self::ORIGEN_ROBO => 'Salida por robo o extravío',
        self::ORIGEN_VALE_SALIDA => 'Salida con vale',
        self::ORIGEN_VALE_ENTRADA => 'Devolución con vale de entrada',
    ];

    /** Saldo de un grupo de movimientos (entradas − salidas). */
    public const SQL_SALDO = "SUM(CASE WHEN tipo = 'entrada' THEN cantidad ELSE -cantidad END)";

    protected $table = 'movimientos_almacen';

    /** Mientras un inventario final está en revisión, el almacén no se mueve. */
    protected static function booted(): void
    {
        foreach (['creating', 'updating', 'deleting'] as $evento) {
            static::$evento(fn (MovimientoAlmacen $m) => InventarioFinal::exigirMovible($m->almacen_id));
        }
    }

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

    /** Área que pidió el material (del requerimiento). */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function cambioUbicacion(): BelongsTo
    {
        return $this->belongsTo(CambioUbicacionAlmacen::class);
    }

    public function codificacion(): BelongsTo
    {
        return $this->belongsTo(CodificacionAlmacen::class);
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function trasladoSalida(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenSalida::class, 'traslado_salida_id');
    }

    public function devolucionItem(): BelongsTo
    {
        return $this->belongsTo(DevolucionAlmacenItem::class, 'devolucion_item_id');
    }

    public function salidaRobo(): BelongsTo
    {
        return $this->belongsTo(SalidaRoboAlmacen::class, 'salida_robo_id');
    }

    public function valeDespachoItem(): BelongsTo
    {
        return $this->belongsTo(ValeSalidaDespachoItem::class, 'vale_despacho_item_id');
    }

    public function valeEntradaItem(): BelongsTo
    {
        return $this->belongsTo(ValeEntradaItem::class, 'vale_entrada_item_id');
    }

    public function inventarioItem(): BelongsTo
    {
        return $this->belongsTo(InventarioAlmacenItem::class, 'inventario_item_id');
    }

    /**
     * Lo que llegó al almacén con un requerimiento y todavía se puede
     * codificar: recepciones y reingresos del proveedor, y lo que entró por
     * un movimiento entre almacenes sin código de inventario (lo que ya
     * traía código llega con su propio código).
     */
    public static function recibidoParaCodificar(Builder|\Illuminate\Database\Eloquent\Builder $q)
    {
        return $q->where('tipo', self::ENTRADA)->where(fn ($w) => $w->whereIn('origen', [self::ORIGEN_RECEPCION, self::ORIGEN_REINGRESO])
            ->orWhere(fn ($t) => $t->where('origen', self::ORIGEN_TRASLADO)->whereNull('codigo_inventario')));
    }

    /** «R1», « r1 » → «R1»; vacío → null (sin ubicación). */
    public static function normalizarUbicacion(?string $ubicacion): ?string
    {
        $u = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $ubicacion)));

        return $u === '' ? null : $u;
    }

    /** Crea una entrada al stock del producto de un envío (por su recepción o un reingreso). */
    public static function entrada(EnvioAlmacenItem $item, int $almacenId, string $origen, Model $fuente, float $cantidad,
        string $fecha, ?string $estadoMaterial, ?string $ubicacion, Empleado $empleado): self
    {
        $envio = $item->envio()->with('requerimiento:id,area_id')->first();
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
            'ubicacion' => self::normalizarUbicacion($ubicacion),
            'empleado_id' => $empleado->id,
            // Para el stock: área que lo pidió y guía con que llegó.
            'area_id' => $envio?->requerimiento?->area_id,
            'requerimiento_id' => $envio?->requerimiento_id,
            'guia' => $origen === self::ORIGEN_RECEPCION
                ? ($envio?->guia_serie ? $envio->guia_serie.'-'.$envio->guia_numero : null)
                : ($fuente->guia ?? null),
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
        $saldo = self::SQL_SALDO;

        return DB::table('movimientos_almacen')
            ->where('almacen_id', $almacenId)
            ->selectRaw("material_id, MIN(descripcion) AS descripcion, unidad_medida_id, $saldo AS stock")
            ->groupByRaw('material_id, CASE WHEN material_id IS NULL THEN descripcion END, unidad_medida_id')
            ->havingRaw("$saldo <> 0")
            ->orderBy('descripcion')
            ->get();
    }

    /**
     * Stock por material + área + ubicación (hoja «2.3 Ver stock de
     * materiales»), de uno o varios almacenes. Con $areaIds, solo esas
     * áreas (el área usuaria ve lo suyo). Solo filas con saldo.
     *
     * Lo del inventario inicial no tiene área y se separa por su código.
     *
     * @return Collection<int, object{almacen_id: int, material_id: ?int, codigo_inventario: ?string, descripcion: string, unidad_medida_id: int, area_id: ?int, ubicacion: ?string, stock: string, guias: ?string}>
     */
    public static function stockPorUbicacion(iterable $almacenIds, ?iterable $areaIds = null): Collection
    {
        $saldo = self::SQL_SALDO;
        $almacenIds = collect($almacenIds)->values()->all();
        if ($almacenIds === []) {
            return collect();
        }

        return DB::table('movimientos_almacen')
            ->whereIn('almacen_id', $almacenIds)
            ->when($areaIds !== null, fn ($q) => $q->whereIn('area_id', collect($areaIds)->values()->all()))
            ->selectRaw("almacen_id, material_id, codigo_inventario, MIN(descripcion) AS descripcion, unidad_medida_id, area_id, ubicacion, $saldo AS stock,
                string_agg(DISTINCT guia, ', ') FILTER (WHERE tipo = 'entrada' AND guia IS NOT NULL) AS guias")
            ->groupByRaw('almacen_id, material_id, codigo_inventario, CASE WHEN material_id IS NULL THEN descripcion END, unidad_medida_id, area_id, ubicacion')
            ->havingRaw("$saldo > 0")
            ->orderBy('descripcion')->orderByRaw('area_id NULLS FIRST')->orderByRaw('ubicacion NULLS FIRST')
            ->get();
    }

    /**
     * Movimientos de una fila del stock: mismo almacén, material (o la
     * misma descripción si se escribió a mano), unidad, área, ubicación y
     * código de inventario (null si no vino del inventario inicial).
     *
     * @param  array{material_id: ?int, descripcion?: ?string, unidad_medida_id: int, area_id: ?int, ubicacion: ?string, codigo_inventario?: ?string}  $clave
     */
    public static function deFila(Builder|\Illuminate\Database\Eloquent\Builder $q, int $almacenId, array $clave)
    {
        $q->where('almacen_id', $almacenId)->where('unidad_medida_id', $clave['unidad_medida_id']);
        empty($clave['material_id'])
            ? $q->whereNull('material_id')->where('descripcion', $clave['descripcion'] ?? '')
            : $q->where('material_id', $clave['material_id']);
        empty($clave['area_id']) ? $q->whereNull('area_id') : $q->where('area_id', $clave['area_id']);
        empty($clave['codigo_inventario']) ? $q->whereNull('codigo_inventario') : $q->where('codigo_inventario', mb_strtoupper(trim($clave['codigo_inventario'])));
        ($u = self::normalizarUbicacion($clave['ubicacion'] ?? null)) === null ? $q->whereNull('ubicacion') : $q->where('ubicacion', $u);

        return $q;
    }
}
