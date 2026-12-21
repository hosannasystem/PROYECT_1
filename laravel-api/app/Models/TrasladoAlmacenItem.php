<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un material de un movimiento entre almacenes y su camino:
 * solicitado → aprobado | rechazado → en_ruta → conforme | observado.
 * El logístico lo anula mientras no salió. Aprueba, rechaza y envía el
 * responsable del almacén de origen; recibe el del almacén de destino.
 */
class TrasladoAlmacenItem extends Model
{
    public const SOLICITADO = 'solicitado';

    public const APROBADO = 'aprobado';

    public const RECHAZADO = 'rechazado';

    public const EN_RUTA = 'en_ruta';

    public const CONFORME = 'conforme';

    public const OBSERVADO = 'observado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::SOLICITADO => 'Solicitado',
        self::APROBADO => 'Aprobado',
        self::RECHAZADO => 'Rechazado',
        self::EN_RUTA => 'En ruta',
        self::CONFORME => 'Conforme',
        self::OBSERVADO => 'Observado',
        self::ANULADO => 'Anulado',
    ];

    protected $table = 'traslado_almacen_items';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $attributes = ['estado' => self::SOLICITADO];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'cantidad' => 'decimal:3',
            'cantidad_recibida' => 'decimal:3',
            'agregar_almacen' => 'boolean',
            'fecha_salida' => 'date:Y-m-d',
            'fecha_recepcion' => 'date:Y-m-d',
            'revisado_en' => 'datetime',
            'enviado_en' => 'datetime',
            'recibido_en' => 'datetime',
            'anulado_en' => 'datetime',
        ];
    }

    public function traslado(): BelongsTo
    {
        return $this->belongsTo(TrasladoAlmacen::class, 'traslado_almacen_id');
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function requerimientoItem(): BelongsTo
    {
        return $this->belongsTo(RequerimientoItem::class);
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

    public function salidas(): HasMany
    {
        return $this->hasMany(TrasladoAlmacenSalida::class)->orderBy('id');
    }

    /** Devoluciones de este préstamo (salida de material entre almacenes). */
    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionAlmacenItem::class, 'traslado_almacen_item_id')->orderBy('id');
    }

    public const DEVUELTO = 'devuelto';

    public const DEVUELTO_PARCIAL = 'devuelto_parcial';

    /**
     * Cuánto volvió de cada préstamo: prestado (lo que entró al stock del
     * almacén que lo recibió), en_ruta (devoluciones enviadas sin recibir),
     * devuelto (devoluciones ya recibidas por el almacén que prestó) y
     * estado_devolucion: null, «devuelto_parcial» o «devuelto»; robado y
     * extraviado: lo que se robó o extravió en el almacén que lo recibió.
     *
     * @param  iterable<int>  $ids
     * @return array<int, array{prestado: float, en_ruta: float, devuelto: float, robado: float, extraviado: float, usado_vale: float, estado_devolucion: ?string}>
     */
    public static function devolucionDe(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($i) => (int) $i)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $prestado = DB::table('traslado_almacen_items AS i')->join('traslado_almacen_salidas AS s', 's.traslado_almacen_item_id', '=', 'i.id')
            ->whereIn('i.id', $ids)->where('i.agregar_almacen', true)
            ->groupBy('i.id')->selectRaw('i.id, SUM(COALESCE(s.cantidad_recibida, 0)) AS c')->pluck('c', 'i.id');
        $dev = DB::table('devolucion_almacen_items')->whereIn('traslado_almacen_item_id', $ids)
            ->groupBy('traslado_almacen_item_id')
            ->selectRaw("traslado_almacen_item_id AS id,
                SUM(CASE WHEN estado = 'en_ruta' THEN cantidad ELSE 0 END) AS en_ruta,
                SUM(CASE WHEN estado IN ('conforme', 'observado') THEN cantidad ELSE 0 END) AS devuelto")
            ->get()->keyBy('id');
        // Lo prestado que se robó o extravió en el almacén que lo recibió (sin anular).
        $robo = DB::table('salida_robo_prestamos AS rp')->join('salidas_robo_almacen AS r', 'r.id', '=', 'rp.salida_robo_id')
            ->whereIn('rp.traslado_almacen_item_id', $ids)->where('r.estado', SalidaRoboAlmacen::REGISTRADO)
            ->groupBy('rp.traslado_almacen_item_id')
            ->selectRaw("rp.traslado_almacen_item_id AS id,
                SUM(CASE WHEN r.motivo = 'robo' THEN rp.cantidad ELSE 0 END) AS robado,
                SUM(CASE WHEN r.motivo = 'extravio' THEN rp.cantidad ELSE 0 END) AS extraviado")
            ->get()->keyBy('id');
        // Lo prestado que salió con un vale en el almacén que lo recibió (se usó en obra).
        $vale = DB::table('vale_despacho_prestamos')->whereIn('traslado_almacen_item_id', $ids)
            ->groupBy('traslado_almacen_item_id')->selectRaw('traslado_almacen_item_id AS id, SUM(cantidad) AS c')->pluck('c', 'id');
        $res = [];
        foreach ($ids as $id) {
            $p = (float) ($prestado[$id] ?? 0);
            $d = (float) ($dev[$id]->devuelto ?? 0);
            $res[$id] = [
                'prestado' => $p,
                'en_ruta' => (float) ($dev[$id]->en_ruta ?? 0),
                'devuelto' => $d,
                'robado' => (float) ($robo[$id]->robado ?? 0),
                'extraviado' => (float) ($robo[$id]->extraviado ?? 0),
                'usado_vale' => (float) ($vale[$id] ?? 0),
                'estado_devolucion' => $d <= 0 ? null : ($d >= $p - 1e-9 ? self::DEVUELTO : self::DEVUELTO_PARCIAL),
            ];
        }

        return $res;
    }

    // ───────────────────────── Aprobación ─────────────────────────

    /** El responsable del almacén de origen aprueba; «tiempo de uso» es un dato opcional. */
    public function aprobar(Empleado $quien, ?string $tiempoUso): void
    {
        DB::transaction(function () use ($quien, $tiempoUso) {
            $this->bloquear();
            $this->exigirEstado([self::SOLICITADO], 'Solo se aprueba lo que está solicitado.');
            $this->exigirResponsable($quien, $this->traslado->almacen_origen_id);
            $tiempo = self::mayus($tiempoUso);
            if ($tiempo !== null && mb_strlen($tiempo) > 300) {
                throw ValidationException::withMessages(['tiempo_uso' => 'El tiempo de uso puede tener hasta 300 letras.']);
            }
            $this->forceFill([
                'estado' => self::APROBADO,
                'tiempo_uso' => $tiempo,
                'revisado_en' => now(),
                'revisado_por' => $quien->id,
                'revisado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
            ])->save();
        });
    }

    /** El responsable del almacén de origen rechaza con un motivo (obligatorio). */
    public function rechazar(Empleado $quien, ?string $motivo, ?string $tiempoUso = null): void
    {
        DB::transaction(function () use ($quien, $motivo, $tiempoUso) {
            $this->bloquear();
            $this->exigirEstado([self::SOLICITADO], 'Solo se rechaza lo que está solicitado.');
            $this->exigirResponsable($quien, $this->traslado->almacen_origen_id);
            $motivo = self::mayus($motivo);
            if ($motivo === null) {
                throw ValidationException::withMessages(['motivo_rechazo' => 'Escribe el motivo del rechazo.']);
            }
            if (mb_strlen($motivo) > 300) {
                throw ValidationException::withMessages(['motivo_rechazo' => 'El motivo puede tener hasta 300 letras.']);
            }
            $this->forceFill([
                'estado' => self::RECHAZADO,
                'motivo_rechazo' => $motivo,
                'tiempo_uso' => mb_substr((string) self::mayus($tiempoUso), 0, 300) ?: null,
                'revisado_en' => now(),
                'revisado_por' => $quien->id,
                'revisado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
            ])->save();
        });
    }

    /** El logístico anula mientras no salió (solicitado o aprobado). */
    public function anular(?string $motivo): void
    {
        DB::transaction(function () use ($motivo) {
            $this->bloquear();
            $this->exigirEstado([self::SOLICITADO, self::APROBADO], 'Solo se anula lo que todavía no salió del almacén.');
            $motivo = self::mayus($motivo);
            if ($motivo === null || mb_strlen($motivo) > 300) {
                throw ValidationException::withMessages(['motivo_anulacion' => 'Escribe el motivo de la anulación (hasta 300 letras).']);
            }
            $this->forceFill(['estado' => self::ANULADO, 'motivo_anulacion' => $motivo, 'anulado_en' => now()])->save();
        });
    }

    // ───────────────────────── Envío ─────────────────────────

    /**
     * El responsable del origen envía lo aprobado con la guía. $salidas
     * dice de qué filas del stock sale (área, ubicación, código de
     * inventario), cuánto de cada una, y su estado y condición; deben sumar
     * la cantidad pedida. Baja el stock del origen y pone la fecha de
     * salida (hoy). Errores con claves «guia», «salidas», «salidas.N.*».
     *
     * @param  array<int, array{area_id: ?int, ubicacion: ?string, codigo_inventario: ?string, cantidad: float|string, estado_material: string, condicion: string}>  $salidas
     */
    public function enviar(Empleado $quien, ?string $guia, array $salidas): void
    {
        DB::transaction(function () use ($quien, $guia, $salidas) {
            $this->bloquear();
            $this->exigirEstado([self::APROBADO], 'Solo se envía lo que está aprobado.');
            $origen = $this->traslado->almacen_origen_id;
            $this->exigirResponsable($quien, $origen);
            Almacen::whereKey($origen)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($origen);

            $errores = [];
            $guia = self::mayus($guia);
            if ($guia === null) {
                $errores['guia'] = 'Escribe el número de guía.';
            } elseif (mb_strlen($guia) > 30) {
                $errores['guia'] = 'La guía puede tener hasta 30 letras.';
            }
            if ($salidas === []) {
                $errores['salidas'] = 'Elige de qué filas del stock sale el material.';
            }
            $total = 0.0;
            $usado = []; // lo tomado de cada fila en este envío
            $listas = [];
            foreach (array_values($salidas) as $n => $s) {
                $cant = $s['cantidad'] ?? null;
                if (! is_numeric($cant) || (float) $cant <= 0 || round((float) $cant, 3) != (float) $cant) {
                    $errores["salidas.$n.cantidad"] = 'Escribe la cantidad (mayor que 0, hasta 3 decimales).';

                    continue;
                }
                if (! array_key_exists($s['estado_material'] ?? '', TrasladoAlmacenSalida::ESTADOS_MATERIAL)) {
                    $errores["salidas.$n.estado_material"] = 'Elige el estado del material.';
                }
                if (! array_key_exists($s['condicion'] ?? '', TrasladoAlmacenSalida::CONDICIONES)) {
                    $errores["salidas.$n.condicion"] = 'Elige la condición del material.';
                }
                $clave = [
                    'material_id' => $this->material_id,
                    'descripcion' => $this->descripcion,
                    'unidad_medida_id' => $this->unidad_medida_id,
                    'area_id' => empty($s['area_id']) ? null : (int) $s['area_id'],
                    'ubicacion' => MovimientoAlmacen::normalizarUbicacion($s['ubicacion'] ?? null),
                    'codigo_inventario' => empty($s['codigo_inventario']) ? null : mb_strtoupper(trim($s['codigo_inventario'])),
                ];
                $llave = json_encode($clave);
                $saldo = CambioUbicacionAlmacen::saldoDe($origen, $clave) - ($usado[$llave] ?? 0);
                if ((float) $cant > $saldo + 1e-9) {
                    $errores["salidas.$n.cantidad"] = $saldo > 0
                        ? 'En esa fila del stock solo hay '.TrasladoAlmacen::texto($saldo).'.'
                        : 'Esa fila del stock no tiene ese material.';

                    continue;
                }
                $usado[$llave] = ($usado[$llave] ?? 0) + (float) $cant;
                $total += (float) $cant;
                $listas[] = [$clave, (float) $cant, $s['estado_material'] ?? null, $s['condicion'] ?? null];
            }
            if (! $errores && abs($total - (float) $this->cantidad) > 1e-9) {
                $errores['salidas'] = 'Lo enviado debe sumar '.TrasladoAlmacen::texto((float) $this->cantidad).' (la cantidad aprobada); ahora suma '.TrasladoAlmacen::texto($total).'.';
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            foreach ($listas as [$clave, $cant, $estado, $condicion]) {
                $guias = MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $origen, $clave)
                    ->selectRaw("string_agg(DISTINCT guia, ', ') FILTER (WHERE tipo = 'entrada' AND guia IS NOT NULL) AS g")->value('g');
                $sal = new TrasladoAlmacenSalida;
                $sal->forceFill([
                    'traslado_almacen_item_id' => $this->id,
                    'area_id' => $clave['area_id'],
                    'ubicacion' => $clave['ubicacion'],
                    'codigo_inventario' => $clave['codigo_inventario'],
                    'cantidad' => $cant,
                    'estado_material' => $estado,
                    'condicion' => $condicion,
                    'guias' => mb_substr((string) $guias, 0, 200) ?: null,
                ])->save();
                $this->movimiento($sal, MovimientoAlmacen::SALIDA, $origen, $cant, $hoy, $clave['area_id'], $clave['ubicacion'], null, $quien);
            }
            $this->forceFill([
                'estado' => self::EN_RUTA,
                'guia' => $guia,
                'fecha_salida' => $hoy,
                'enviado_en' => now(),
                'enviado_por' => $quien->id,
            ])->save();
        });
    }

    // ───────────────────────── Recepción ─────────────────────────

    /**
     * El responsable del destino recibe: cantidad recibida, ubicación (va al
     * stock), ubicación del material ingresante (dato), conforme «ok» u
     * «observado», «agregar almacén» y comentario. Si llegó menos de lo
     * enviado queda OBSERVADO. Con «agregar almacén» lo recibido entra al
     * stock del destino a nombre del área del requerimiento, con su código
     * de inventario y su estado. La fecha de recepción es hoy.
     *
     * @param  array{cantidad_recibida: float|string, ubicacion?: ?string, ubicacion_ingresante?: ?string, conforme: string, agregar_almacen: bool, comentario?: ?string}  $datos
     */
    public function recibir(Empleado $quien, array $datos): void
    {
        DB::transaction(function () use ($quien, $datos) {
            $this->bloquear();
            $this->exigirEstado([self::EN_RUTA], 'Solo se recibe lo que está en ruta.');
            $destino = $this->traslado->almacen_destino_id;
            $this->exigirResponsable($quien, $destino);
            Almacen::whereKey($destino)->lockForUpdate()->first();

            $errores = [];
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
            $ubic = MovimientoAlmacen::normalizarUbicacion($datos['ubicacion'] ?? null);
            $ingresante = MovimientoAlmacen::normalizarUbicacion($datos['ubicacion_ingresante'] ?? null);
            foreach (['ubicacion' => $ubic, 'ubicacion_ingresante' => $ingresante] as $k => $v) {
                if ($v !== null && mb_strlen($v) > 50) {
                    $errores[$k] = 'La ubicación puede tener hasta 50 letras.';
                }
            }
            $comentario = self::mayus($datos['comentario'] ?? null);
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
            if ($agregar) {
                InventarioFinal::exigirMovible($destino);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            // Reparte lo recibido entre las salidas, en orden.
            $resta = $agregar ? $cant : 0.0;
            foreach ($this->salidas as $sal) {
                $toma = min((float) $sal->cantidad, $resta);
                $resta = round($resta - $toma, 3);
                $sal->forceFill(['cantidad_recibida' => $toma])->save();
                if ($toma <= 0) {
                    continue;
                }
                if ($sal->codigo_inventario !== null && self::codigoOcupado($destino, $sal->codigo_inventario)) {
                    throw ValidationException::withMessages(['agregar_almacen' => 'El código de inventario '.$sal->codigo_inventario.' ya existe en este almacén.']);
                }
                $this->movimiento($sal, MovimientoAlmacen::ENTRADA, $destino, $toma, $hoy, $this->area_id, $ubic, $sal->codigo_inventario, $quien, $sal->estado_material);
            }
            $this->forceFill([
                'estado' => $conforme === 'ok' ? self::CONFORME : self::OBSERVADO,
                'cantidad_recibida' => $cant,
                'fecha_recepcion' => $hoy,
                'ubicacion' => $ubic,
                'ubicacion_ingresante' => $ingresante,
                'agregar_almacen' => $agregar,
                'comentario' => $comentario,
                'recibido_en' => now(),
                'recibido_por' => $quien->id,
            ])->save();
        });
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /**
     * ¿El código ya está en uso en el almacén? Lo codificado y lo del
     * inventario inicial siempre tiene movimientos con su código, así que
     * basta con ver si queda saldo con ese código.
     */
    public static function codigoOcupado(int $almacenId, string $codigo): bool
    {
        // Con stock en el almacén, o de material robado o extraviado ahí (no se reusa).
        return SalidaRoboAlmacen::codigoConSaldo($almacenId, $codigo)
            || SalidaRoboAlmacen::codigosRobados($almacenId, [$codigo]) !== [];
    }

    private function movimiento(TrasladoAlmacenSalida $sal, string $tipo, int $almacenId, float $cant, string $fecha,
        ?int $areaId, ?string $ubicacion, ?string $codigo, Empleado $quien, ?string $estado = null): void
    {
        $m = new MovimientoAlmacen;
        $m->forceFill([
            'empresa_id' => $quien->empresa_id,
            'almacen_id' => $almacenId,
            'tipo' => $tipo,
            'origen' => MovimientoAlmacen::ORIGEN_TRASLADO,
            'traslado_salida_id' => $sal->id,
            'material_id' => $this->material_id,
            'descripcion' => $this->descripcion,
            'unidad_medida_id' => $this->unidad_medida_id,
            'cantidad' => $cant,
            'fecha' => $fecha,
            'estado_material' => $estado,
            'ubicacion' => $ubicacion,
            'area_id' => $areaId,
            'codigo_inventario' => $tipo === MovimientoAlmacen::SALIDA ? $sal->codigo_inventario : $codigo,
            'requerimiento_id' => $tipo === MovimientoAlmacen::ENTRADA ? $this->requerimiento_id : null,
            // La entrada lleva la guía del movimiento entre almacenes.
            'guia' => $tipo === MovimientoAlmacen::ENTRADA ? $this->guia : null,
            'empleado_id' => $quien->id,
        ])->save();
    }

    /** Relee el ítem bloqueado, para que dos acciones a la vez no choquen. */
    private function bloquear(): void
    {
        $fresco = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
        $this->setRawAttributes($fresco->getAttributes(), true);
        $this->unsetRelation('salidas');
        $this->loadMissing('traslado');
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

    private static function mayus(?string $texto): ?string
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $texto)));

        return $t === '' ? null : $t;
    }
}
