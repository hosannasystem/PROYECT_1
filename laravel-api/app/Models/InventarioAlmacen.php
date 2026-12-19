<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\ReglasInventario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Una subida de inventario inicial desde Excel (hoja «2.3 Importar
 * materiales desde Excel para inventario inicial»). El responsable del
 * almacén puede subir varias veces: cada subida suma al stock. Una subida
 * se anula completa mientras no se haya movido nada de ella (ni cambio de
 * ubicación ni salida).
 */
class InventarioAlmacen extends Model
{
    use PerteneceAEmpresa;

    public const VIGENTE = 'vigente';

    public const ANULADO = 'anulado';

    protected $table = 'inventarios_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'anulado_en' => 'datetime',
        ];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventarioAlmacenItem::class)->orderBy('item');
    }

    /**
     * Guarda una subida con sus filas ya revisadas (ReglasInventario::revisar)
     * y las pone en el stock. Vuelve a revisar los códigos con el almacén
     * bloqueado (por si otra subida usó el mismo código mientras tanto).
     *
     * @param  array<int, array{descripcion: string, cantidad: float, unidad_medida_id: int, estado_material: string, condicion: string, codigo_inventario: string, motivo: ?string, guia: ?string, referencia: ?string, ubicacion: ?string}>  $filas
     */
    public static function registrar(Almacen $almacen, array $filas, Empleado $quien, ?string $archivo = null): self
    {
        if ($filas === []) {
            throw ValidationException::withMessages(['archivo' => 'El archivo no tiene materiales.']);
        }

        return DB::transaction(function () use ($almacen, $filas, $quien, $archivo) {
            Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            $usados = ReglasInventario::codigosUsados($almacen->id, array_column($filas, 'codigo_inventario'));
            if ($usados) {
                throw ValidationException::withMessages(['archivo' => 'Estos códigos de inventario ya están en el almacén: '.implode(', ', $usados).'.']);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $inv = new self;
            $inv->forceFill([
                'empresa_id' => $almacen->empresa_id,
                'almacen_id' => $almacen->id,
                'numero' => (int) self::where('almacen_id', $almacen->id)->max('numero') + 1,
                'fecha' => $hoy,
                'archivo' => $archivo === null ? null : mb_substr($archivo, 0, 200),
                'empleado_id' => $quien->id,
                'empleado_nombre' => mb_strtoupper($quien->nombre_completo),
                'estado' => self::VIGENTE,
            ])->save();

            foreach (array_values($filas) as $n => $f) {
                $it = new InventarioAlmacenItem;
                $it->forceFill([
                    'inventario_almacen_id' => $inv->id,
                    'almacen_id' => $almacen->id,
                    'item' => $n + 1,
                    'descripcion' => $f['descripcion'],
                    'cantidad' => $f['cantidad'],
                    'unidad_medida_id' => $f['unidad_medida_id'],
                    'estado_material' => $f['estado_material'],
                    'condicion' => $f['condicion'],
                    'codigo_inventario' => $f['codigo_inventario'],
                    'motivo' => $f['motivo'],
                    'guia' => $f['guia'],
                    'referencia' => $f['referencia'],
                    'ubicacion' => $f['ubicacion'],
                ])->save();

                $m = new MovimientoAlmacen;
                $m->forceFill([
                    'empresa_id' => $almacen->empresa_id,
                    'almacen_id' => $almacen->id,
                    'tipo' => MovimientoAlmacen::ENTRADA,
                    'origen' => MovimientoAlmacen::ORIGEN_INVENTARIO,
                    'inventario_item_id' => $it->id,
                    'codigo_inventario' => $it->codigo_inventario,
                    'descripcion' => $it->descripcion,
                    'unidad_medida_id' => $it->unidad_medida_id,
                    'cantidad' => $it->cantidad,
                    'fecha' => $hoy,
                    'estado_material' => $it->estado_material,
                    'ubicacion' => $it->ubicacion,
                    'guia' => $it->guia,
                    'empleado_id' => $quien->id,
                ])->save();
            }

            return $inv;
        });
    }

    /**
     * Códigos de esta subida que ya se movieron (cambio de ubicación o
     * cualquier otro movimiento que no sea su entrada).
     *
     * @return array<int, string>
     */
    public function codigosMovidos(): array
    {
        $codigos = $this->items()->pluck('codigo_inventario')->all();

        return DB::table('movimientos_almacen')
            ->where('almacen_id', $this->almacen_id)
            ->whereIn('codigo_inventario', $codigos)
            ->where('origen', '<>', MovimientoAlmacen::ORIGEN_INVENTARIO)
            ->distinct()->orderBy('codigo_inventario')->pluck('codigo_inventario')->all();
    }

    /** Anula la subida completa: sus materiales salen del stock y sus códigos quedan libres. */
    public function anular(Empleado $quien): void
    {
        DB::transaction(function () use ($quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($this->almacen_id);
            $this->refresh();
            if ($this->estado !== self::VIGENTE) {
                throw ValidationException::withMessages(['estado' => 'Esta subida ya está anulada.']);
            }
            if ($movidos = $this->codigosMovidos()) {
                throw ValidationException::withMessages(['estado' => 'No se puede anular: ya se movieron materiales de esta subida ('.implode(', ', $movidos).').']);
            }
            $ids = $this->items()->pluck('id');
            MovimientoAlmacen::whereIn('inventario_item_id', $ids)->delete();
            InventarioAlmacenItem::whereIn('id', $ids)->update(['vigente' => false]);
            $this->forceFill([
                'estado' => self::ANULADO,
                'anulado_en' => now(),
                'anulado_por' => mb_strtoupper($quien->nombre_completo),
            ])->save();
        });
    }
}
