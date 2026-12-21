<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Salida de material entre almacenes: el almacenero de obra devuelve lo que
 * le prestaron por un movimiento entre almacenes al almacén que lo prestó.
 * Cada material es un {@see DevolucionAlmacenItem}, que el responsable del
 * almacén que prestó recibe («Entrada de material entre almacenes»).
 */
class DevolucionAlmacen extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'devoluciones_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $appends = ['numero'];

    protected function casts(): array
    {
        return ['anio' => 'integer', 'correlativo' => 'integer', 'fecha_salida' => 'date:Y-m-d'];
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
        return $this->hasMany(DevolucionAlmacenItem::class)->orderBy('item');
    }

    /** «0001-2026». */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null
            : str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    /**
     * Lo prestado a un almacén que todavía puede devolver: cada salida de un
     * movimiento entre almacenes que llegó a $almacenId y entró a su stock,
     * con lo que falta devolver (lo recibido menos lo ya devuelto o en ruta
     * y lo robado o extraviado).
     * `fila_*` es la fila del stock de la obra donde entró (sugerida).
     *
     * @return Collection<int, object>
     */
    public static function prestamos(int $almacenId, ?int $salidaId = null): Collection
    {
        $devuelto = DB::table('devolucion_almacen_items')->where('estado', '<>', DevolucionAlmacenItem::ANULADO)
            ->groupBy('traslado_salida_id')->selectRaw('traslado_salida_id, SUM(cantidad) AS c');
        // Lo prestado que se robó o extravió (sin anular) ya no se devuelve.
        $robado = DB::table('salida_robo_prestamos AS rp')->join('salidas_robo_almacen AS r', 'r.id', '=', 'rp.salida_robo_id')
            ->where('r.estado', SalidaRoboAlmacen::REGISTRADO)
            ->groupBy('rp.traslado_salida_id')->selectRaw('rp.traslado_salida_id, SUM(rp.cantidad) AS c');
        // Lo prestado que ya salió con un vale (se usó en obra) tampoco se devuelve.
        $vale = DB::table('vale_despacho_prestamos')->groupBy('traslado_salida_id')->selectRaw('traslado_salida_id, SUM(cantidad) AS c');

        return DB::table('traslado_almacen_salidas AS s')
            ->join('traslado_almacen_items AS i', 'i.id', '=', 's.traslado_almacen_item_id')
            ->join('traslados_almacen AS t', 't.id', '=', 'i.traslado_almacen_id')
            ->leftJoinSub($devuelto, 'd', 'd.traslado_salida_id', '=', 's.id')
            ->leftJoinSub($robado, 'rb', 'rb.traslado_salida_id', '=', 's.id')
            ->leftJoinSub($vale, 'vl', 'vl.traslado_salida_id', '=', 's.id')
            ->where('t.almacen_destino_id', $almacenId)
            ->whereIn('i.estado', [TrasladoAlmacenItem::CONFORME, TrasladoAlmacenItem::OBSERVADO])
            ->where('i.agregar_almacen', true)
            ->where('s.cantidad_recibida', '>', 0)
            ->when($salidaId, fn ($q) => $q->where('s.id', $salidaId))
            ->selectRaw('s.id AS traslado_salida_id, i.id AS traslado_almacen_item_id, t.id AS traslado_almacen_id, t.anio, t.correlativo, i.item,
                t.almacen_origen_id AS almacen_destino_id, i.material_id, i.descripcion, i.unidad_medida_id, i.tiempo_uso, i.guia AS guia_traslado,
                i.fecha_recepcion, s.codigo_inventario, s.estado_material, s.condicion, s.guias AS guias_compra,
                s.cantidad_recibida AS prestado, COALESCE(d.c, 0) AS devuelto, COALESCE(rb.c, 0) AS robado, COALESCE(vl.c, 0) AS usado_vale,
                s.cantidad_recibida - COALESCE(d.c, 0) - COALESCE(rb.c, 0) - COALESCE(vl.c, 0) AS pendiente,
                i.area_id AS fila_area_id, i.ubicacion AS fila_ubicacion, s.codigo_inventario AS fila_codigo')
            ->orderBy('t.anio')->orderBy('t.correlativo')->orderBy('i.item')->orderBy('s.id')
            ->get()
            ->filter(fn ($p) => (float) $p->pendiente > 0)
            ->values();
    }

    /**
     * El responsable de la obra devuelve lo prestado. Cada ítem:
     * traslado_salida_id (el préstamo), cantidad (no más de lo que falta
     * devolver), la fila del stock de la obra de donde sale (area_id,
     * ubicacion, codigo_inventario; si no se da, la sugerida), estado_material,
     * condicion y guia_salida. El destino es el almacén que prestó; si los
     * préstamos son de varios almacenes se crea una devolución por cada uno.
     * Baja el stock de la obra y pone la fecha de salida (hoy). Errores con
     * claves «almacen», «items», «items.N.*».
     *
     * @param  array<int, array{traslado_salida_id: int, cantidad: float|string, area_id?: ?int, ubicacion?: ?string, codigo_inventario?: ?string, estado_material: string, condicion: string, guia_salida: ?string}>  $items
     * @return Collection<int, self>
     */
    public static function enviar(Empleado $quien, Almacen $obra, array $items): Collection
    {
        $empresa = $quien->empresa_id;
        if ($obra->empresa_id !== $empresa) {
            throw ValidationException::withMessages(['almacen' => 'Ese almacén no es de tu empresa.']);
        }
        if ((int) $obra->responsable_id !== $quien->id) {
            throw ValidationException::withMessages(['almacen' => 'Solo el responsable de ese almacén puede hacerlo.']);
        }
        if ($obra->estado !== 'activo') {
            throw ValidationException::withMessages(['almacen' => 'El almacén '.$obra->codigo.' no está activo.']);
        }
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Elige al menos un material para devolver.']);
        }

        return DB::transaction(function () use ($quien, $obra, $items, $empresa) {
            Almacen::whereKey($obra->id)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($obra->id);
            $errores = [];
            $filas = [];
            $porSalida = []; // lo devuelto en este envío, por préstamo
            $porFila = [];   // lo sacado en este envío, por fila del stock
            foreach (array_values($items) as $n => $it) {
                $p = self::prestamos($obra->id, (int) ($it['traslado_salida_id'] ?? 0))->first();
                if (! $p) {
                    $errores["items.$n.traslado_salida_id"] = 'Elige un material prestado a este almacén que falte devolver.';

                    continue;
                }
                $destino = Almacen::find($p->almacen_destino_id);
                if ($destino->estado !== 'activo') {
                    $errores["items.$n.traslado_salida_id"] = 'El almacén que lo prestó ('.$destino->codigo.') no está activo.';
                }
                $guia = self::mayus($it['guia_salida'] ?? null);
                if ($guia === null) {
                    $errores["items.$n.guia_salida"] = 'Escribe el número de guía de salida.';
                } elseif (mb_strlen($guia) > 30) {
                    $errores["items.$n.guia_salida"] = 'La guía puede tener hasta 30 letras.';
                }
                if (! array_key_exists($it['estado_material'] ?? '', TrasladoAlmacenSalida::ESTADOS_MATERIAL)) {
                    $errores["items.$n.estado_material"] = 'Elige el estado del material.';
                }
                if (! array_key_exists($it['condicion'] ?? '', TrasladoAlmacenSalida::CONDICIONES)) {
                    $errores["items.$n.condicion"] = 'Elige la condición del material.';
                }
                $cant = $it['cantidad'] ?? null;
                if (! is_numeric($cant) || (float) $cant <= 0 || round((float) $cant, 3) != (float) $cant) {
                    $errores["items.$n.cantidad"] = 'Escribe la cantidad (mayor que 0, hasta 3 decimales).';

                    continue;
                }
                $cant = (float) $cant;
                $falta = (float) $p->pendiente - ($porSalida[$p->traslado_salida_id] ?? 0);
                if ($cant > $falta + 1e-9) {
                    $errores["items.$n.cantidad"] = 'De ese préstamo solo falta devolver '.TrasladoAlmacen::texto(max($falta, 0)).'.';

                    continue;
                }
                $dada = array_key_exists('area_id', $it) || array_key_exists('ubicacion', $it) || array_key_exists('codigo_inventario', $it);
                $clave = [
                    'material_id' => $p->material_id,
                    'descripcion' => $p->descripcion,
                    'unidad_medida_id' => $p->unidad_medida_id,
                    'area_id' => $dada ? (empty($it['area_id']) ? null : (int) $it['area_id']) : $p->fila_area_id,
                    'ubicacion' => MovimientoAlmacen::normalizarUbicacion($dada ? ($it['ubicacion'] ?? null) : $p->fila_ubicacion),
                    'codigo_inventario' => ($c = $dada ? ($it['codigo_inventario'] ?? null) : $p->fila_codigo) === null || trim($c) === '' ? null : mb_strtoupper(trim($c)),
                ];
                $llave = json_encode($clave);
                $saldo = CambioUbicacionAlmacen::saldoDe($obra->id, $clave) - ($porFila[$llave] ?? 0);
                if ($cant > $saldo + 1e-9) {
                    $errores["items.$n.cantidad"] = $saldo > 0
                        ? 'En esa fila del stock solo hay '.TrasladoAlmacen::texto($saldo).'.'
                        : 'Esa fila del stock ya no tiene ese material.';

                    continue;
                }
                $porSalida[$p->traslado_salida_id] = ($porSalida[$p->traslado_salida_id] ?? 0) + $cant;
                $porFila[$llave] = ($porFila[$llave] ?? 0) + $cant;
                $filas[] = [$p, $clave, $cant, $it['estado_material'] ?? null, $it['condicion'] ?? null, $guia];
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $anio = (int) substr($hoy, 0, 4);
            Empresa::whereKey($empresa)->lockForUpdate()->firstOrFail();
            $hechas = collect();
            foreach (collect($filas)->groupBy(fn ($f) => $f[0]->almacen_destino_id) as $destinoId => $grupo) {
                $d = new self;
                $d->forceFill([
                    'empresa_id' => $empresa,
                    'anio' => $anio,
                    'correlativo' => ((int) self::where('empresa_id', $empresa)->where('anio', $anio)->max('correlativo')) + 1,
                    'almacen_origen_id' => $obra->id,
                    'almacen_destino_id' => $destinoId,
                    'empleado_id' => $quien->id,
                    'empleado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                    'fecha_salida' => $hoy,
                ])->save();
                foreach ($grupo->values() as $i => [$p, $clave, $cant, $estado, $condicion, $guia]) {
                    $item = new DevolucionAlmacenItem;
                    $item->forceFill([
                        'devolucion_almacen_id' => $d->id,
                        'item' => $i + 1,
                        'traslado_salida_id' => $p->traslado_salida_id,
                        'traslado_almacen_item_id' => $p->traslado_almacen_item_id,
                        'material_id' => $p->material_id,
                        'descripcion' => $p->descripcion,
                        'unidad_medida_id' => $p->unidad_medida_id,
                        'area_id' => $clave['area_id'],
                        'ubicacion' => $clave['ubicacion'],
                        'codigo_inventario' => $clave['codigo_inventario'],
                        'cantidad' => $cant,
                        'estado_material' => $estado,
                        'condicion' => $condicion,
                        'guias_compra' => $p->guias_compra,
                        'guia_salida' => $guia,
                    ])->save();
                    $item->setRelation('devolucion', $d);
                    $item->movimiento(MovimientoAlmacen::SALIDA, $obra->id, $cant, $hoy, $clave['area_id'], $clave['ubicacion'], $clave['codigo_inventario'], null, $quien, null);
                }
                $hechas->push($d->load('items'));
            }

            return $hechas;
        });
    }

    public static function mayus(?string $texto): ?string
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $texto)));

        return $t === '' ? null : $t;
    }
}
