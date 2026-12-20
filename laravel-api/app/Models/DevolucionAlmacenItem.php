<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un material devuelto y su camino: en_ruta → conforme | observado, o
 * anulado (lo anula la obra mientras está en ruta y vuelve a su stock).
 * Recibe el responsable del almacén que lo prestó, con su propia guía de
 * entrada; lo recibido entra a su stock SIN área («INVENTARIO INICIAL»).
 */
class DevolucionAlmacenItem extends Model
{
    public const EN_RUTA = 'en_ruta';

    public const CONFORME = 'conforme';

    public const OBSERVADO = 'observado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::EN_RUTA => 'En ruta',
        self::CONFORME => 'Conforme',
        self::OBSERVADO => 'Observado',
        self::ANULADO => 'Anulado',
    ];

    protected $table = 'devolucion_almacen_items';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $attributes = ['estado' => self::EN_RUTA];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'cantidad' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
            'agregar_almacen' => 'boolean',
            'fecha_recepcion' => 'date:Y-m-d',
            'recibido_en' => 'datetime',
            'anulado_en' => 'datetime',
        ];
    }

    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(DevolucionAlmacen::class, 'devolucion_almacen_id');
    }

    public function trasladoSalida(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenSalida::class, 'traslado_salida_id');
    }

    public function trasladoItem(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacenItem::class, 'traslado_almacen_item_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class, 'devolucion_item_id');
    }

    // ───────────────────────── Recepción ─────────────────────────

    /**
     * El responsable del almacén que prestó recibe: guía de entrada (la
     * suya), cantidad recibida, ubicación en el almacén de sede (va al
     * stock), conforme «ok» u «observado», «agregar almacén» y comentario.
     * Si llegó menos de lo enviado queda OBSERVADO; observado exige
     * comentario. Con «agregar almacén» lo recibido entra al stock sin área,
     * con su código de inventario y su estado. La fecha de recepción es hoy.
     *
     * @param  array{guia_entrada: ?string, cantidad_recibida: float|string, ubicacion_sede?: ?string, conforme: string, agregar_almacen: bool, comentario?: ?string}  $datos
     */
    public function recibir(Empleado $quien, array $datos): void
    {
        DB::transaction(function () use ($quien, $datos) {
            $this->bloquear();
            $this->exigirEstado([self::EN_RUTA], 'Solo se recibe lo que está en ruta.');
            $destino = $this->devolucion->almacen_destino_id;
            $this->exigirResponsable($quien, $destino);
            Almacen::whereKey($destino)->lockForUpdate()->first();

            $errores = [];
            $guia = DevolucionAlmacen::mayus($datos['guia_entrada'] ?? null);
            if ($guia === null) {
                $errores['guia_entrada'] = 'Escribe el número de guía de entrada.';
            } elseif (mb_strlen($guia) > 30) {
                $errores['guia_entrada'] = 'La guía puede tener hasta 30 letras.';
            }
            $cant = $datos['cantidad_recibida'] ?? null;
            if (! is_numeric($cant) || (float) $cant < 0 || round((float) $cant, 3) != (float) $cant) {
                $errores['cantidad_recibida'] = 'Escribe cuánto llegó (0 o más, hasta 3 decimales).';
            } elseif ((float) $cant > (float) $this->cantidad + 1e-9) {
                $errores['cantidad_recibida'] = 'Se enviaron '.TrasladoAlmacen::texto((float) $this->cantidad).': no puede llegar más.';
            }
            $conforme = $datos['conforme'] ?? null;
            if (! in_array($conforme, ['ok', 'observado'], true)) {
                $errores['conforme'] = 'Marca OK u OBSERVADO.';
            }
            $ubic = MovimientoAlmacen::normalizarUbicacion($datos['ubicacion_sede'] ?? null);
            if ($ubic !== null && mb_strlen($ubic) > 50) {
                $errores['ubicacion_sede'] = 'La ubicación puede tener hasta 50 letras.';
            }
            $comentario = DevolucionAlmacen::mayus($datos['comentario'] ?? null);
            if ($comentario !== null && mb_strlen($comentario) > 300) {
                $errores['comentario'] = 'El comentario puede tener hasta 300 letras.';
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            $cant = (float) $cant;
            $agregar = (bool) ($datos['agregar_almacen'] ?? false);
            // Si llegó menos, queda observado aunque marquen OK.
            if ($cant < (float) $this->cantidad - 1e-9) {
                $conforme = 'observado';
            }
            if ($conforme === 'observado' && $comentario === null) {
                throw ValidationException::withMessages(['comentario' => 'Escribe qué se observó (ej. DESOLDADO, LLEGÓ MENOS).']);
            }
            if ($agregar && $cant <= 0) {
                throw ValidationException::withMessages(['agregar_almacen' => 'No llegó nada: no hay qué agregar al almacén.']);
            }
            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            if ($agregar) {
                InventarioFinal::exigirMovible($destino);
                if ($this->codigo_inventario !== null && TrasladoAlmacenItem::codigoOcupado($destino, $this->codigo_inventario)) {
                    throw ValidationException::withMessages(['agregar_almacen' => 'El código de inventario '.$this->codigo_inventario.' ya existe en este almacén.']);
                }
                // Entra sin área: en el stock figura como «INVENTARIO INICIAL».
                $this->movimiento(MovimientoAlmacen::ENTRADA, $destino, $cant, $hoy, null, $ubic, $this->codigo_inventario, $guia, $quien, $this->estado_material);
            }
            $this->forceFill([
                'estado' => $conforme === 'ok' ? self::CONFORME : self::OBSERVADO,
                'guia_entrada' => $guia,
                'cantidad_recibida' => $cant,
                'fecha_recepcion' => $hoy,
                'ubicacion_sede' => $ubic,
                'agregar_almacen' => $agregar,
                'comentario' => $comentario,
                'recibido_en' => now(),
                'recibido_por' => $quien->id,
            ])->save();
        });
    }

    // ───────────────────────── Anulación ─────────────────────────

    /** El responsable de la obra anula mientras está en ruta: el material vuelve a la misma fila de su stock. */
    public function anular(Empleado $quien, ?string $motivo): void
    {
        DB::transaction(function () use ($quien, $motivo) {
            $this->bloquear();
            $this->exigirEstado([self::EN_RUTA], 'Solo se anula lo que está en ruta (todavía no se recibió).');
            $obra = $this->devolucion->almacen_origen_id;
            $this->exigirResponsable($quien, $obra);
            $motivo = DevolucionAlmacen::mayus($motivo);
            if ($motivo === null || mb_strlen($motivo) > 300) {
                throw ValidationException::withMessages(['motivo_anulacion' => 'Escribe el motivo de la anulación (hasta 300 letras).']);
            }
            Almacen::whereKey($obra)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($obra);
            if ($this->codigo_inventario !== null && TrasladoAlmacenItem::codigoOcupado($obra, $this->codigo_inventario)) {
                throw ValidationException::withMessages(['estado' => 'El código de inventario '.$this->codigo_inventario.' ya se usa otra vez en este almacén: no se puede anular.']);
            }
            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $this->movimiento(MovimientoAlmacen::ENTRADA, $obra, (float) $this->cantidad, $hoy, $this->area_id, $this->ubicacion, $this->codigo_inventario, null, $quien, $this->estado_material);
            $this->forceFill(['estado' => self::ANULADO, 'motivo_anulacion' => $motivo, 'anulado_en' => now()])->save();
        });
    }

    // ───────────────────────── Ayudas ─────────────────────────

    public function movimiento(string $tipo, int $almacenId, float $cant, string $fecha, ?int $areaId, ?string $ubicacion,
        ?string $codigo, ?string $guia, Empleado $quien, ?string $estado): void
    {
        $m = new MovimientoAlmacen;
        $m->forceFill([
            'empresa_id' => $quien->empresa_id,
            'almacen_id' => $almacenId,
            'tipo' => $tipo,
            'origen' => MovimientoAlmacen::ORIGEN_DEVOLUCION,
            'devolucion_item_id' => $this->id,
            'material_id' => $this->material_id,
            'descripcion' => $this->descripcion,
            'unidad_medida_id' => $this->unidad_medida_id,
            'cantidad' => $cant,
            'fecha' => $fecha,
            'estado_material' => $estado,
            'ubicacion' => $ubicacion,
            'area_id' => $areaId,
            'codigo_inventario' => $codigo,
            'guia' => $guia,
            'empleado_id' => $quien->id,
        ])->save();
    }

    /** Relee el ítem bloqueado, para que dos acciones a la vez no choquen. */
    private function bloquear(): void
    {
        $fresco = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
        $this->setRawAttributes($fresco->getAttributes(), true);
        $this->loadMissing('devolucion');
    }

    private function exigirEstado(array $estados, string $mensaje): void
    {
        if (! in_array($this->estado, $estados, true)) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }
    }

    private function exigirResponsable(Empleado $quien, int $almacenId): void
    {
        if ((int) Almacen::whereKey($almacenId)->value('responsable_id') !== $quien->id) {
            throw ValidationException::withMessages(['almacen' => 'Solo el responsable de ese almacén puede hacerlo.']);
        }
    }
}
