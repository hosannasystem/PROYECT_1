<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Movimiento entre almacenes: solicitud del logístico para llevar material
 * del stock de un almacén (origen) a otro (destino). Cada material pedido
 * es un {@see TrasladoAlmacenItem}, que el responsable del almacén de origen
 * aprueba o rechaza, envía con guía, y el de destino recibe.
 */
class TrasladoAlmacen extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'traslados_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $appends = ['numero'];

    protected function casts(): array
    {
        return ['anio' => 'integer', 'correlativo' => 'integer'];
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_origen_id');
    }

    public function destino(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_destino_id');
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TrasladoAlmacenItem::class)->orderBy('item');
    }

    /** «0001-2026». */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null
            : str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    /**
     * Stock libre de un material en un almacén: su saldo (todas las filas:
     * áreas, ubicaciones, códigos) menos lo ya pedido en traslados que
     * todavía no salen (solicitados o aprobados).
     */
    public static function disponible(int $almacenId, ?int $materialId, string $descripcion, int $unidadId, ?int $sinItemId = null): float
    {
        // Mismo material (o la misma descripción si se escribió a mano) y unidad; $p = prefijo de la tabla.
        $filtro = fn (string $p) => function ($q) use ($p, $materialId, $descripcion, $unidadId) {
            $q->where($p.'unidad_medida_id', $unidadId);
            $materialId ? $q->where($p.'material_id', $materialId)
                : $q->whereNull($p.'material_id')->where($p.'descripcion', $descripcion);
        };
        $saldo = (float) DB::table('movimientos_almacen')->where('almacen_id', $almacenId)->where($filtro(''))
            ->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s');
        $pedido = (float) DB::table('traslado_almacen_items AS i')
            ->join('traslados_almacen AS t', 't.id', '=', 'i.traslado_almacen_id')
            ->where('t.almacen_origen_id', $almacenId)
            ->whereIn('i.estado', [TrasladoAlmacenItem::SOLICITADO, TrasladoAlmacenItem::APROBADO])
            ->when($sinItemId, fn ($q) => $q->where('i.id', '<>', $sinItemId))
            ->where($filtro('i.'))
            ->sum('i.cantidad');

        return round($saldo - $pedido, 3);
    }

    /**
     * El logístico pide llevar materiales de $origen a $destino. Cada ítem:
     * requerimiento_item_id, material_id (o descripcion si se escribió a
     * mano), unidad_medida_id y cantidad (no más que el stock libre).
     * Errores con claves «origen», «destino», «items», «items.N.cantidad»,
     * «items.N.requerimiento_item_id».
     *
     * @param  array<int, array{requerimiento_item_id: int, material_id: ?int, descripcion?: ?string, unidad_medida_id: int, cantidad: float|string}>  $items
     */
    public static function solicitar(Empleado $logistico, Almacen $origen, Almacen $destino, array $items): self
    {
        $empresa = $logistico->empresa_id;
        $errores = [];
        foreach (['origen' => $origen, 'destino' => $destino] as $clave => $a) {
            if ($a->empresa_id !== $empresa) {
                $errores[$clave] = 'Ese almacén no es de tu empresa.';
            } elseif ($a->estado !== 'activo') {
                $errores[$clave] = 'El almacén '.$a->codigo.' no está activo.';
            }
        }
        if ($origen->id === $destino->id) {
            $errores['destino'] = 'El almacén de destino debe ser otro que el de origen.';
        }
        if ($items === []) {
            $errores['items'] = 'Agrega al menos un material.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return DB::transaction(function () use ($logistico, $origen, $destino, $items, $empresa) {
            // Bloquea el origen: dos solicitudes a la vez no piden más de lo que hay.
            Almacen::whereKey($origen->id)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($origen->id);
            $errores = [];
            $filas = [];
            $pedidoAqui = []; // lo pedido en esta misma solicitud, por material
            foreach (array_values($items) as $n => $it) {
                $ri = RequerimientoItem::with('requerimiento:id,empresa_id,area_id,estado')->find($it['requerimiento_item_id'] ?? 0);
                if (! $ri || $ri->requerimiento->empresa_id !== $empresa) {
                    $errores["items.$n.requerimiento_item_id"] = 'Elige el requerimiento de referencia y su ítem.';
                } elseif (! in_array($ri->requerimiento->estado, Requerimiento::ESTADOS_LOGISTICA, true)) {
                    $errores["items.$n.requerimiento_item_id"] = 'Ese requerimiento no está aprobado.';
                }
                $cant = $it['cantidad'] ?? null;
                if (! is_numeric($cant) || (float) $cant <= 0) {
                    $errores["items.$n.cantidad"] = 'Escribe la cantidad (mayor que 0).';

                    continue;
                }
                if (round((float) $cant, 3) != (float) $cant) {
                    $errores["items.$n.cantidad"] = 'La cantidad puede tener hasta 3 decimales.';

                    continue;
                }
                $mat = ! empty($it['material_id']) ? (int) $it['material_id'] : null;
                $um = (int) ($it['unidad_medida_id'] ?? 0);
                $desc = $mat ? Material::where('empresa_id', $empresa)->whereKey($mat)->value('descripcion')
                    : trim((string) ($it['descripcion'] ?? ''));
                if (! $desc || ! $um) {
                    $errores["items.$n.cantidad"] = 'Ese material no está en el almacén de origen.';

                    continue;
                }
                $llave = ($mat ?? 'd:'.$desc).'|'.$um;
                $libre = self::disponible($origen->id, $mat, $desc, $um) - ($pedidoAqui[$llave] ?? 0);
                if ((float) $cant > $libre + 1e-9) {
                    $errores["items.$n.cantidad"] = $libre > 0
                        ? 'Solo hay '.self::texto($libre).' libres en el almacén de origen.'
                        : 'No hay stock libre de ese material en el almacén de origen.';

                    continue;
                }
                $pedidoAqui[$llave] = ($pedidoAqui[$llave] ?? 0) + (float) $cant;
                if ($ri) {
                    $filas[] = [$ri, $mat, $desc, $um, (float) $cant];
                }
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            $anio = (int) now()->setTimezone(Requerimiento::ZONA)->format('Y');
            Empresa::whereKey($empresa)->lockForUpdate()->firstOrFail();
            $t = new self;
            $t->forceFill([
                'empresa_id' => $empresa,
                'anio' => $anio,
                'correlativo' => ((int) self::where('empresa_id', $empresa)->where('anio', $anio)->max('correlativo')) + 1,
                'almacen_origen_id' => $origen->id,
                'almacen_destino_id' => $destino->id,
                'empleado_id' => $logistico->id,
                'empleado_nombre' => mb_strtoupper(trim($logistico->nombre_completo)),
            ])->save();
            foreach ($filas as $i => [$ri, $mat, $desc, $um, $cant]) {
                $item = new TrasladoAlmacenItem;
                $item->forceFill([
                    'traslado_almacen_id' => $t->id,
                    'item' => $i + 1,
                    'requerimiento_id' => $ri->requerimiento_id,
                    'requerimiento_item_id' => $ri->id,
                    'area_id' => $ri->requerimiento->area_id,
                    'material_id' => $mat,
                    'descripcion' => $desc,
                    'unidad_medida_id' => $um,
                    'cantidad' => $cant,
                ])->save();
            }

            return $t->load('items');
        });
    }

    /** 2.500 → «2.5». */
    public static function texto(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }
}
