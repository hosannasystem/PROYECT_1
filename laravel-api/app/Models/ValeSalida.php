<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VALE DE SALIDA de material (por ahora NO RETORNABLE).
 *
 * Lo pide un ÁREA de un proyecto al almacén de ese proyecto; el almacenero
 * solo verifica y despacha. Reglas:
 * - Cada ítem sale de una FILA DEL STOCK de ese almacén. Si la fila es de
 *   un área (llegó con su requerimiento), solo esa área la pide y con el
 *   ítem de SU requerimiento (no más de lo que pidió). Si la fila no tiene
 *   área (inventario inicial), cualquier área la pide sin requerimiento.
 * - No se pide más de lo DISPONIBLE: stock de la fila − lo que otros vales
 *   ya solicitados esperan recibir.
 * - Partida del presupuesto del proyecto (obligatoria si tiene presupuesto).
 * - Un DIGITADOR solo guarda (borrador); lo solicita el jefe de su área.
 * - Al SOLICITAR toma número, la versión/fecha del formato y el área que
 *   autoriza según el «Flujo de vales» (sin área: pasa directo al almacén).
 */
class ValeSalida extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'vales_salida';

    public const NO_RETORNABLE = 'no_retornable';

    public const RETORNABLE = 'retornable';

    public const TIPOS = [self::NO_RETORNABLE => 'Vale de salida no retornable', self::RETORNABLE => 'Vale de salida retornable'];

    public const BORRADOR = 'borrador';

    public const POR_AUTORIZAR = 'por_autorizar';

    public const POR_DESPACHAR = 'por_despachar';

    public const PARCIAL = 'parcial';

    public const ATENDIDO = 'atendido';

    public const CERRADO = 'cerrado';

    public const RECHAZADO = 'rechazado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::BORRADOR => 'Guardado (sin solicitar)',
        self::POR_AUTORIZAR => 'Por autorizar',
        self::POR_DESPACHAR => 'Por despachar',
        self::PARCIAL => 'Entregado en parte',
        self::ATENDIDO => 'Atendido',
        self::CERRADO => 'Cerrado con saldo',
        self::RECHAZADO => 'Rechazado',
        self::ANULADO => 'Anulado',
    ];

    /** Vales que todavía esperan material: lo que falta entregar está apartado del stock. */
    public const ESPERAN = [self::POR_AUTORIZAR, self::POR_DESPACHAR, self::PARCIAL];

    /** Vales que cuentan contra lo pedido en el requerimiento. */
    public const CUENTAN = [self::POR_AUTORIZAR, self::POR_DESPACHAR, self::PARCIAL, self::ATENDIDO, self::CERRADO];

    public const MAXIMO_ITEMS = 100;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'correlativo' => 'integer',
            'formato_fecha' => 'date:Y-m-d',
            'solicitado_en' => 'datetime',
            'autorizado_en' => 'datetime',
            'rechazado_en' => 'datetime',
            'anulado_en' => 'datetime',
            'cerrado_en' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ValeSalidaItem::class)->orderBy('item');
    }

    public function despachos(): HasMany
    {
        return $this->hasMany(ValeSalidaDespacho::class)->orderBy('numero');
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'creado_por');
    }

    public function autorizaArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'autoriza_area_id');
    }

    /** «0007-2026» (sin número mientras es borrador). */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null : str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    // ───────────────────────── Quién ─────────────────────────

    /** Por qué ese lugar de trabajo no puede pedir vales a ese almacén (null si puede). */
    public static function motivoNoPuedePedir(Empleado $lugar, Almacen $almacen): ?string
    {
        $lugar->loadMissing('area');
        if ($almacen->empresa_id !== $lugar->empresa_id) {
            return 'Ese almacén no es de tu empresa.';
        }
        if ($almacen->tipo !== 'proyecto' || $almacen->proyecto_id === null) {
            return 'Los vales se piden al almacén del proyecto.';
        }
        if ($almacen->estado !== 'activo') {
            return "El almacén {$almacen->codigo} no está activo.";
        }
        if (! $lugar->activo) {
            return 'Ese lugar de trabajo no está activo.';
        }
        if ($lugar->proyecto_id !== $almacen->proyecto_id) {
            return 'Solo las áreas de ese proyecto piden vales a su almacén.';
        }
        if ($lugar->area?->tipo !== Area::TIPO_PROYECTO) {
            return 'Los vales los piden las áreas del proyecto.';
        }

        return null;
    }

    /** Almacenes (activos) a los que ese lugar puede pedir vales. */
    public static function almacenesPara(Empleado $lugar): Collection
    {
        $lugar->loadMissing('area');
        if (! $lugar->activo || $lugar->proyecto_id === null || $lugar->area?->tipo !== Area::TIPO_PROYECTO) {
            return collect();
        }

        return Almacen::where('empresa_id', $lugar->empresa_id)->where('tipo', 'proyecto')
            ->where('proyecto_id', $lugar->proyecto_id)->where('estado', 'activo')->orderBy('codigo')->get();
    }

    /** ¿Ese lugar puede corregir el borrador? Quien lo guardó, o un jefe de esa área en ese proyecto. */
    public function puedeCorregir(Empleado $lugar): bool
    {
        return $this->estado === self::BORRADOR && $lugar->activo && $lugar->empresa_id === $this->empresa_id
            && ($lugar->id === $this->creado_por
                || ($lugar->area_id === $this->area_id && $lugar->proyecto_id === $this->proyecto_id && ! $lugar->digitador));
    }

    // ───────────────────────── Stock disponible ─────────────────────────

    /**
     * Lo que los vales que esperan material ya apartaron de una fila del
     * stock (lo que les falta entregar). Sin contar el vale $sinVale.
     */
    public static function apartado(int $almacenId, array $clave, ?int $sinVale = null): float
    {
        $q = ValeSalidaItem::query()->join('vales_salida as v', 'v.id', '=', 'vale_salida_items.vale_salida_id')
            ->where('v.almacen_id', $almacenId)->whereIn('v.estado', self::ESPERAN)
            ->when($sinVale, fn ($q) => $q->where('v.id', '<>', $sinVale))
            ->where('vale_salida_items.unidad_medida_id', $clave['unidad_medida_id']);
        empty($clave['material_id'])
            ? $q->whereNull('vale_salida_items.material_id')->where('vale_salida_items.descripcion', $clave['descripcion'] ?? '')
            : $q->where('vale_salida_items.material_id', $clave['material_id']);
        empty($clave['area_id']) ? $q->whereNull('vale_salida_items.stock_area_id') : $q->where('vale_salida_items.stock_area_id', $clave['area_id']);
        empty($clave['codigo_inventario']) ? $q->whereNull('vale_salida_items.codigo_inventario') : $q->where('vale_salida_items.codigo_inventario', $clave['codigo_inventario']);
        ($clave['ubicacion'] ?? null) === null ? $q->whereNull('vale_salida_items.ubicacion') : $q->where('vale_salida_items.ubicacion', $clave['ubicacion']);

        return (float) $q->sum(DB::raw('vale_salida_items.cantidad - vale_salida_items.cantidad_entregada'));
    }

    /**
     * Cuánto de un ítem de requerimiento ya se pidió en vales (solicitados,
     * entregados o cerrados: de los cerrados, solo lo entregado). Sin contar
     * el vale $sinVale.
     */
    public static function pedidoDeRequerimiento(int $requerimientoItemId, ?int $sinVale = null): float
    {
        return (float) ValeSalidaItem::query()->join('vales_salida as v', 'v.id', '=', 'vale_salida_items.vale_salida_id')
            ->where('vale_salida_items.requerimiento_item_id', $requerimientoItemId)->whereIn('v.estado', self::CUENTAN)
            ->when($sinVale, fn ($q) => $q->where('v.id', '<>', $sinVale))
            ->sum(DB::raw("CASE WHEN v.estado = 'cerrado' THEN vale_salida_items.cantidad_entregada ELSE vale_salida_items.cantidad END"));
    }

    /**
     * Ítems de requerimiento de esa área en ese proyecto con los que se
     * puede pedir esa fila del stock: mismo material (o descripción si es a
     * mano) y unidad, requerimiento aprobado o en logística/almacén, con
     * saldo por pedir.
     *
     * @return Collection<int, array{id: int, requerimiento_id: int, numero: ?string, item: int, cantidad: float, pedido: float, por_pedir: float}>
     */
    public static function requerimientosParaFila(int $areaId, int $proyectoId, array $clave, ?int $sinVale = null): Collection
    {
        $q = RequerimientoItem::query()->join('requerimientos as r', 'r.id', '=', 'requerimiento_items.requerimiento_id')
            ->where('r.area_id', $areaId)->where('r.proyecto_id', $proyectoId)->whereIn('r.estado', Requerimiento::ESTADOS_LOGISTICA)
            ->where('requerimiento_items.unidad_medida_id', $clave['unidad_medida_id'])
            ->select('requerimiento_items.*', 'r.correlativo', 'r.codigo_area', 'r.anio');
        empty($clave['material_id'])
            ? $q->whereNull('requerimiento_items.material_id')->where('requerimiento_items.descripcion', $clave['descripcion'] ?? '')
            : $q->where('requerimiento_items.material_id', $clave['material_id']);

        return $q->orderBy('r.anio')->orderBy('r.correlativo')->orderBy('requerimiento_items.item')->get()
            ->map(function ($i) use ($sinVale) {
                $pedido = self::pedidoDeRequerimiento($i->id, $sinVale);

                return [
                    'id' => $i->id,
                    'requerimiento_id' => $i->requerimiento_id,
                    'numero' => $i->correlativo === null ? null : str_pad((string) $i->correlativo, 4, '0', STR_PAD_LEFT).'-'.Area::formatoCodigo((int) $i->codigo_area).'-'.$i->anio,
                    'item' => (int) $i->item,
                    'cantidad' => (float) $i->cantidad,
                    'pedido' => $pedido,
                    'por_pedir' => max(0, round((float) $i->cantidad - $pedido, 3)),
                ];
            })->values();
    }

    /**
     * Filas del stock de ese almacén que ese lugar puede pedir: las de su
     * área y las que no tienen área; con lo disponible (stock − apartado)
     * y, si son de su área, sus requerimientos con saldo por pedir.
     */
    public static function disponibles(Empleado $lugar, Almacen $almacen, ?int $sinVale = null): Collection
    {
        if (self::motivoNoPuedePedir($lugar, $almacen) !== null) {
            return collect();
        }

        return MovimientoAlmacen::stockPorUbicacion([$almacen->id])
            ->filter(fn ($f) => $f->area_id === null || (int) $f->area_id === $lugar->area_id)
            ->map(function ($f) use ($almacen, $lugar, $sinVale) {
                $clave = self::claveDe((array) $f);
                $disponible = round((float) $f->stock - self::apartado($almacen->id, $clave, $sinVale), 3);
                $reqs = $f->area_id === null ? collect() : self::requerimientosParaFila($lugar->area_id, $almacen->proyecto_id, $clave, $sinVale)->where('por_pedir', '>', 0)->values();

                return $clave + [
                    'stock' => (float) $f->stock,
                    'disponible' => max(0, $disponible),
                    'requerimientos' => $reqs,
                    'sin_requerimiento' => $f->area_id === null,
                ];
            })
            ->filter(fn ($f) => $f['disponible'] > 0 && ($f['sin_requerimiento'] || $f['requerimientos']->isNotEmpty()))
            ->values();
    }

    /** Clave de una fila del stock, limpia. */
    public static function claveDe(array $d): array
    {
        $codigo = $d['codigo_inventario'] ?? null;

        return [
            'material_id' => empty($d['material_id']) ? null : (int) $d['material_id'],
            'descripcion' => trim(preg_replace('/\s+/u', ' ', (string) ($d['descripcion'] ?? ''))),
            'unidad_medida_id' => (int) ($d['unidad_medida_id'] ?? 0),
            'area_id' => empty($d['area_id']) ? null : (int) $d['area_id'],
            'ubicacion' => MovimientoAlmacen::normalizarUbicacion($d['ubicacion'] ?? null),
            'codigo_inventario' => $codigo === null || trim((string) $codigo) === '' ? null : mb_strtoupper(trim((string) $codigo)),
        ];
    }

    // ───────────────────────── Guardar y solicitar ─────────────────────────

    /**
     * Guarda el vale (nuevo o un borrador) y, con $solicitar, lo SOLICITA.
     * $datos: tipo, observaciones, items: [{ material_id, descripcion,
     * unidad_medida_id, area_id (de la fila del stock), ubicacion,
     * codigo_inventario, requerimiento_item_id, presupuesto_partida_id,
     * cantidad, observaciones }]. Errores con claves «items.N.campo».
     */
    public static function guardar(?self $vale, Empleado $lugar, Almacen $almacen, array $datos, bool $solicitar): self
    {
        $lugar->loadMissing('area');
        if ($vale === null) {
            if ($m = self::motivoNoPuedePedir($lugar, $almacen)) {
                throw ValidationException::withMessages(['almacen_id' => $m]);
            }
        } else {
            if ($vale->estado !== self::BORRADOR) {
                throw ValidationException::withMessages(['vale' => 'Este vale ya fue solicitado: no se puede cambiar.']);
            }
            if (! $vale->puedeCorregir($lugar)) {
                throw ValidationException::withMessages(['vale' => 'Solo quien lo guardó o el jefe de esa área puede cambiarlo.']);
            }
            if ($almacen->id !== $vale->almacen_id) {
                throw ValidationException::withMessages(['almacen_id' => 'El almacén del vale no se cambia.']);
            }
        }
        if ($solicitar && $lugar->digitador) {
            throw ValidationException::withMessages(['vale' => 'En este lugar eres DIGITADOR: guarda el vale y el jefe de tu área lo solicitará.']);
        }
        $tipo = $datos['tipo'] ?? self::NO_RETORNABLE;
        if ($tipo !== self::NO_RETORNABLE) {
            throw ValidationException::withMessages(['tipo' => 'Por ahora solo se piden vales NO RETORNABLES.']);
        }
        $observaciones = self::mayus($datos['observaciones'] ?? null);
        if ($observaciones !== null && mb_strlen($observaciones) > 300) {
            throw ValidationException::withMessages(['observaciones' => 'Las observaciones pueden tener hasta 300 letras.']);
        }
        $areaId = $vale?->area_id ?? $lugar->area_id;

        return DB::transaction(function () use ($vale, $lugar, $almacen, $datos, $solicitar, $tipo, $observaciones, $areaId) {
            // Un vale a la vez por almacén: así dos no apartan el mismo stock.
            Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            $items = self::revisarItems($datos['items'] ?? null, $almacen, $areaId, $vale?->id, $solicitar);

            $nuevo = $vale === null;
            $vale ??= new self;
            if ($nuevo) {
                $vale->forceFill([
                    'empresa_id' => $almacen->empresa_id,
                    'proyecto_id' => $almacen->proyecto_id,
                    'almacen_id' => $almacen->id,
                    'area_id' => $areaId,
                    'creado_por' => $lugar->id,
                    'estado' => self::BORRADOR,
                ]);
            }
            $vale->forceFill([
                'tipo' => $tipo,
                'empleado_id' => $lugar->id,
                'solicitante_nombre' => mb_strtoupper(trim($lugar->nombre_completo)),
                'observaciones' => $observaciones,
            ]);
            if ($solicitar) {
                $creador = $nuevo ? $lugar : Empleado::find($vale->creado_por);
                $hoy = now()->setTimezone(Requerimiento::ZONA);
                $anio = (int) $hoy->format('Y');
                Proyecto::whereKey($almacen->proyecto_id)->lockForUpdate()->first();
                $formato = FormatoVale::de($almacen->empresa_id, ValeFlujo::SALIDA);
                $autoriza = ValeFlujo::areaQueAutoriza(Proyecto::findOrFail($almacen->proyecto_id), ValeFlujo::SALIDA);
                $vale->forceFill([
                    'estado' => $autoriza ? self::POR_AUTORIZAR : self::POR_DESPACHAR,
                    'anio' => $anio,
                    'correlativo' => ((int) self::where('proyecto_id', $almacen->proyecto_id)->where('anio', $anio)->max('correlativo')) + 1,
                    'solicitado_en' => now(),
                    'formato_version' => $formato['version'],
                    'formato_fecha' => $formato['fecha_aprobacion'],
                    'autoriza_area_id' => $autoriza?->id,
                    'digitado_por_nombre' => $creador && $creador->id !== $lugar->id && $creador->digitador ? mb_strtoupper(trim($creador->nombre_completo)) : null,
                ]);
            }
            $vale->save();
            $vale->items()->delete();
            foreach ($items as $n => $it) {
                $fila = new ValeSalidaItem;
                $fila->forceFill($it + ['vale_salida_id' => $vale->id, 'item' => $n + 1])->save();
            }

            return $vale->fresh('items');
        });
    }

    /**
     * Revisa los ítems. Siempre: la fila del stock (su área), el ítem del
     * requerimiento, la partida y la cantidad. Al solicitar, además: que
     * haya disponible, que no pase lo que falta pedir del requerimiento y
     * la partida obligatoria si el proyecto tiene presupuesto.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function revisarItems(mixed $items, Almacen $almacen, int $areaId, ?int $valeId, bool $solicitar): array
    {
        if (! is_array($items) || $items === []) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un ítem.']);
        }
        if (count($items) > self::MAXIMO_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Un vale puede tener hasta '.self::MAXIMO_ITEMS.' ítems.']);
        }
        $presupuesto = Presupuesto::where('proyecto_id', $almacen->proyecto_id)->first();
        $partidas = $presupuesto ? PresupuestoPartida::where('presupuesto_id', $presupuesto->id)->get()->keyBy('id') : collect();
        $conPresupuesto = $partidas->contains(fn ($p) => ! $p->es_titulo);
        $errores = [];
        $limpios = [];
        $vistas = [];
        $usadoFila = [];
        $usadoReq = [];
        foreach (array_values($items) as $i => $it) {
            $n = $i + 1;
            $k = "items.$i.";
            $it = is_array($it) ? $it : [];
            $clave = self::claveDe($it);
            if ($clave['unidad_medida_id'] <= 0 || ($clave['material_id'] === null && $clave['descripcion'] === '')) {
                $errores[$k.'fila'] = "Ítem $n: elige el material del stock.";

                continue;
            }
            $entradas = MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacen->id, $clave);
            $stock = (float) (clone $entradas)->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s');
            $descripcion = (clone $entradas)->where('tipo', MovimientoAlmacen::ENTRADA)->orderBy('id')->value('descripcion');
            if ($descripcion === null) {
                $errores[$k.'fila'] = "Ítem $n: ese material no está en el stock del almacén {$almacen->codigo}.";

                continue;
            }
            if ($clave['area_id'] !== null && $clave['area_id'] !== $areaId) {
                $errores[$k.'fila'] = "Ítem $n: ese material lo pidió otra área: solo esa área puede sacarlo.";

                continue;
            }
            $cant = $it['cantidad'] ?? null;
            if (! is_numeric($cant) || (float) $cant <= 0 || round((float) $cant, 3) != (float) $cant) {
                $errores[$k.'cantidad'] = "Ítem $n: escribe la cantidad (mayor que 0, hasta 3 decimales).";

                continue;
            }
            $cant = (float) $cant;

            // Requerimiento: obligatorio si la fila es de su área; ninguno si no tiene área.
            $reqId = empty($it['requerimiento_item_id']) ? null : (int) $it['requerimiento_item_id'];
            $req = null;
            if ($clave['area_id'] === null) {
                if ($reqId !== null) {
                    $errores[$k.'requerimiento_item_id'] = "Ítem $n: el material del inventario inicial se pide sin requerimiento.";

                    continue;
                }
            } else {
                $opciones = self::requerimientosParaFila($areaId, $almacen->proyecto_id, $clave, $valeId)->keyBy('id');
                $req = $reqId ? $opciones->get($reqId) : null;
                if ($req === null) {
                    $errores[$k.'requerimiento_item_id'] = $reqId
                        ? "Ítem $n: ese ítem de requerimiento no es de tu área o no es de este material."
                        : "Ítem $n: elige el requerimiento con que tu área pidió este material.";

                    continue;
                }
            }
            // Partida del presupuesto del proyecto.
            $partidaId = empty($it['presupuesto_partida_id']) ? null : (int) $it['presupuesto_partida_id'];
            $partida = $partidaId ? $partidas->get($partidaId) : null;
            if ($partidaId && ($partida === null || $partida->es_titulo)) {
                $errores[$k.'presupuesto_partida_id'] = $partida ? "Ítem $n: elige una partida, no un título." : "Ítem $n: esa partida no es del presupuesto de este proyecto.";

                continue;
            }
            if ($solicitar && $conPresupuesto && $partida === null) {
                $errores[$k.'presupuesto_partida_id'] = "Ítem $n: elige la partida del presupuesto.";

                continue;
            }

            // Lo disponible y lo que falta pedir del requerimiento (sumando los ítems de este vale).
            if ($solicitar) {
                $fila = json_encode($clave);
                $usadoFila[$fila] = ($usadoFila[$fila] ?? 0) + $cant;
                $disponible = round($stock - self::apartado($almacen->id, $clave, $valeId), 3);
                if ($usadoFila[$fila] > $disponible + 1e-9) {
                    $errores[$k.'cantidad'] = "Ítem $n: solo hay ".TrasladoAlmacen::texto(max(0, $disponible - ($usadoFila[$fila] - $cant))).' disponible en esa fila del stock.';

                    continue;
                }
                if ($req) {
                    $usadoReq[$reqId] = ($usadoReq[$reqId] ?? 0) + $cant;
                    if ($usadoReq[$reqId] > $req['por_pedir'] + 1e-9) {
                        $errores[$k.'cantidad'] = "Ítem $n: del requerimiento {$req['numero']} (ítem {$req['item']}) solo falta pedir ".TrasladoAlmacen::texto(max(0, $req['por_pedir'] - ($usadoReq[$reqId] - $cant))).'.';

                        continue;
                    }
                }
            }
            $firma = json_encode([$clave, $reqId]);
            if (isset($vistas[$firma])) {
                $errores[$k.'fila'] = "Ítem $n: ya está en el ítem {$vistas[$firma]}.";

                continue;
            }
            $vistas[$firma] = $n;
            $obs = self::mayus($it['observaciones'] ?? null);
            if ($obs !== null && mb_strlen($obs) > 300) {
                $errores[$k.'observaciones'] = "Ítem $n: las observaciones pueden tener hasta 300 letras.";

                continue;
            }
            $limpios[] = [
                'material_id' => $clave['material_id'],
                'descripcion' => $descripcion,
                'unidad_medida_id' => $clave['unidad_medida_id'],
                'stock_area_id' => $clave['area_id'],
                'ubicacion' => $clave['ubicacion'],
                'codigo_inventario' => $clave['codigo_inventario'],
                'requerimiento_item_id' => $reqId,
                'presupuesto_partida_id' => $partida?->id,
                'partida_item' => $partida?->item,
                'partida_descripcion' => $partida?->descripcion,
                'centro_costo' => $partida?->centro_costo,
                'cantidad' => $cant,
                'cantidad_entregada' => 0,
                'observaciones' => $obs,
            ];
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $limpios;
    }

    // ───────────────────────── Autorizar ─────────────────────────

    /**
     * ¿Ese lugar autoriza este vale? Es del área que autoriza (la que quedó
     * en el vale al solicitarlo), no es digitador, y es de ese proyecto (o de
     * su proyecto padre, si el vale es de un adicional); si el área es
     * corporativa, de la oficina central.
     */
    public function puedeAutorizar(Empleado $lugar): bool
    {
        if ($this->autoriza_area_id === null || ! $lugar->activo || $lugar->digitador
            || $lugar->empresa_id !== $this->empresa_id || $lugar->area_id !== $this->autoriza_area_id) {
            return false;
        }
        // Se leen completos (las relaciones cargadas pueden venir con pocas columnas).
        $area = Area::find($this->autoriza_area_id);
        $proyecto = Proyecto::find($this->proyecto_id);

        return ValeFlujo::empleadosDelArea($area, $proyecto)->whereKey($lugar->id)->exists();
    }

    /** Vales que esa cuenta puede autorizar (de cualquier estado: luego se filtra). */
    public static function paraAutorizar(CuentaEmpleado $cuenta): Builder
    {
        $lugares = $cuenta->empleadosActivos()->where('digitador', false)->with('area:id,tipo')->get();
        $q = self::where('vales_salida.empresa_id', $cuenta->empresa_id)->whereNotNull('autoriza_area_id');
        if ($lugares->isEmpty()) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(function (Builder $q) use ($lugares) {
            foreach ($lugares as $l) {
                $q->orWhere(function (Builder $w) use ($l) {
                    $w->where('autoriza_area_id', $l->area_id);
                    if ($l->area?->tipo === Area::TIPO_CORPORATIVO) {
                        $l->proyecto_id === null ? $w->whereRaw('1 = 1') : $w->whereRaw('1 = 0');
                    } elseif ($l->proyecto_id === null) {
                        $w->whereRaw('1 = 0');
                    } else {
                        $w->where(fn ($p) => $p->where('proyecto_id', $l->proyecto_id)
                            ->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $l->proyecto_id)->select('id')));
                    }
                });
            }
        });
    }

    /** Autoriza: pasa al almacén. */
    public function autorizar(Empleado $lugar): void
    {
        $this->decidir($lugar, true, null);
    }

    /** Rechaza con motivo: no sale nada y se libera lo apartado del stock. */
    public function rechazar(Empleado $lugar, ?string $motivo): void
    {
        $motivo = self::mayus($motivo);
        if ($motivo === null || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo del rechazo (hasta 300 letras).']);
        }
        $this->decidir($lugar, false, $motivo);
    }

    private function decidir(Empleado $lugar, bool $autoriza, ?string $motivo): void
    {
        DB::transaction(function () use ($lugar, $autoriza, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($v->estado !== self::POR_AUTORIZAR) {
                throw ValidationException::withMessages(['vale' => 'Este vale ya no está por autorizar ('.mb_strtolower(self::ESTADOS[$v->estado] ?? $v->estado).').']);
            }
            if (! $v->puedeAutorizar($lugar)) {
                throw ValidationException::withMessages(['vale' => 'Solo el área que autoriza los vales de este proyecto puede hacerlo.']);
            }
            $nombre = mb_strtoupper(trim($lugar->nombre_completo));
            $v->forceFill($autoriza
                ? ['estado' => self::POR_DESPACHAR, 'autorizado_por' => $lugar->id, 'autorizado_nombre' => $nombre, 'autorizado_en' => now()]
                : ['estado' => self::RECHAZADO, 'rechazado_por' => $lugar->id, 'rechazado_nombre' => $nombre, 'rechazado_en' => now(), 'motivo_rechazo' => $motivo]
            )->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    // ───────────────────────── Almacén: despachar ─────────────────────────

    /** El almacenero es el responsable del almacén del vale, y ese almacén está activo. */
    private function exigirAlmacenero(Empleado $quien): Almacen
    {
        $almacen = Almacen::whereKey($this->almacen_id)->lockForUpdate()->firstOrFail();
        if ($almacen->empresa_id !== $quien->empresa_id || (int) $almacen->responsable_id !== $quien->id || ! $quien->activo) {
            throw ValidationException::withMessages(['vale' => 'Solo el responsable del almacén '.$almacen->codigo.' puede hacerlo.']);
        }
        if ($almacen->estado !== 'activo') {
            throw ValidationException::withMessages(['vale' => 'El almacén '.$almacen->codigo.' no está activo.']);
        }

        return $almacen;
    }

    /**
     * El almacenero ENTREGA (salida 1, salida 2…). $items: [{vale_salida_item_id,
     * cantidad}] (lo que va en 0 o sin cantidad no sale esta vez). Cada ítem:
     * no más de lo que falta entregar ni de lo que hay en su fila del stock.
     * Baja el stock (movimiento «vale_salida»); si era prestado por otro
     * almacén, queda anotado. Todo entregado → ATENDIDO; si falta → PARCIAL.
     * Errores con claves «vale», «items», «items.N.cantidad».
     *
     * @param  array<int, array{vale_salida_item_id: int, cantidad: mixed}>  $items
     */
    public function despachar(Empleado $quien, array $items, ?string $recibe, ?string $observaciones): ValeSalidaDespacho
    {
        $recibe = self::mayus($recibe);
        $observaciones = self::mayus($observaciones);
        if ($recibe !== null && mb_strlen($recibe) > 200) {
            throw ValidationException::withMessages(['recibe_nombre' => 'El nombre de quien recibe puede tener hasta 200 letras.']);
        }
        if ($observaciones !== null && mb_strlen($observaciones) > 300) {
            throw ValidationException::withMessages(['observaciones' => 'Las observaciones pueden tener hasta 300 letras.']);
        }

        return DB::transaction(function () use ($quien, $items, $recibe, $observaciones) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! in_array($v->estado, [self::POR_DESPACHAR, self::PARCIAL], true)) {
                throw ValidationException::withMessages(['vale' => 'Este vale no está por despachar ('.mb_strtolower(self::ESTADOS[$v->estado] ?? $v->estado).').']);
            }
            $v->exigirAlmacenero($quien);
            InventarioFinal::exigirMovible($v->almacen_id);
            $propios = $v->items()->lockForUpdate()->get()->keyBy('id');

            $errores = [];
            $salen = [];
            foreach (array_values($items) as $n => $it) {
                $id = (int) ($it['vale_salida_item_id'] ?? 0);
                $c = $it['cantidad'] ?? null;
                if ($c === null || $c === '' || (is_numeric($c) && (float) $c == 0)) {
                    continue;
                }
                $vi = $propios->get($id);
                if (! $vi) {
                    $errores["items.$n.cantidad"] = 'Ese material no es de este vale.';

                    continue;
                }
                if (! is_numeric($c) || (float) $c < 0 || round((float) $c, 3) != (float) $c) {
                    $errores["items.$n.cantidad"] = 'Escribe una cantidad mayor o igual a 0 (hasta 3 decimales).';

                    continue;
                }
                if (isset($salen[$id])) {
                    $errores["items.$n.cantidad"] = 'Ese material está dos veces.';

                    continue;
                }
                $c = (float) $c;
                $falta = $vi->pendiente();
                if ($c > $falta + 1e-9) {
                    $errores["items.$n.cantidad"] = $falta <= 0 ? 'Este material ya se entregó completo.' : 'Solo falta entregar '.TrasladoAlmacen::texto($falta).'.';

                    continue;
                }
                $saldo = CambioUbicacionAlmacen::saldoDe($v->almacen_id, $vi->clave());
                if ($c > $saldo + 1e-9) {
                    $errores["items.$n.cantidad"] = $saldo <= 0 ? 'En su fila del stock ya no hay este material.' : 'En su fila del stock solo hay '.TrasladoAlmacen::texto($saldo).'.';

                    continue;
                }
                $salen[$id] = ['item' => $vi, 'cantidad' => $c];
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            if ($salen === []) {
                throw ValidationException::withMessages(['items' => 'Escribe cuánto entregas de al menos un material.']);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $d = new ValeSalidaDespacho;
            $d->forceFill([
                'vale_salida_id' => $v->id,
                'numero' => ((int) $v->despachos()->max('numero')) + 1,
                'fecha' => $hoy,
                'empleado_id' => $quien->id,
                'empleado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                'recibe_nombre' => $recibe,
                'observaciones' => $observaciones,
            ])->save();
            foreach ($salen as $s) {
                /** @var ValeSalidaItem $vi */
                $vi = $s['item'];
                $di = new ValeSalidaDespachoItem;
                $di->forceFill(['vale_salida_despacho_id' => $d->id, 'vale_salida_item_id' => $vi->id, 'cantidad' => $s['cantidad']])->save();
                self::anotarPrestamos($di, $vi, $v->almacen_id, $s['cantidad']);
                $m = new MovimientoAlmacen;
                $m->forceFill([
                    'empresa_id' => $v->empresa_id,
                    'almacen_id' => $v->almacen_id,
                    'tipo' => MovimientoAlmacen::SALIDA,
                    'origen' => MovimientoAlmacen::ORIGEN_VALE_SALIDA,
                    'vale_despacho_item_id' => $di->id,
                    'material_id' => $vi->material_id,
                    'descripcion' => $vi->descripcion,
                    'unidad_medida_id' => $vi->unidad_medida_id,
                    'cantidad' => $s['cantidad'],
                    'fecha' => $hoy,
                    'ubicacion' => $vi->ubicacion,
                    'area_id' => $vi->stock_area_id,
                    'codigo_inventario' => $vi->codigo_inventario,
                    'empleado_id' => $quien->id,
                ])->save();
                $vi->forceFill(['cantidad_entregada' => round((float) $vi->cantidad_entregada + $s['cantidad'], 3)])->save();
            }
            $completo = $propios->every(fn (ValeSalidaItem $i) => $i->pendiente() <= 1e-9);
            $v->forceFill(['estado' => $completo ? self::ATENDIDO : self::PARCIAL])->save();
            $this->setRawAttributes($v->getAttributes(), true);

            return $d->load('items');
        });
    }

    /** El almacenero rechaza con motivo un vale del que todavía no entregó nada. */
    public function rechazarEnAlmacen(Empleado $quien, ?string $motivo): void
    {
        $motivo = self::mayus($motivo);
        if ($motivo === null || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo del rechazo (hasta 300 letras).']);
        }
        DB::transaction(function () use ($quien, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $v->exigirAlmacenero($quien);
            if ($v->estado !== self::POR_DESPACHAR || $v->despachos()->exists()) {
                throw ValidationException::withMessages(['vale' => 'Solo se rechaza un vale por despachar del que todavía no se entregó nada.']);
            }
            $v->forceFill(['estado' => self::RECHAZADO, 'rechazado_por' => $quien->id, 'rechazado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                'rechazado_en' => now(), 'motivo_rechazo' => $motivo])->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    /**
     * El almacenero CIERRA con motivo un vale entregado en parte: lo que
     * falta ya no se entregará (se libera lo apartado y el requerimiento
     * cuenta solo lo entregado).
     */
    public function cerrarSaldo(Empleado $quien, ?string $motivo): void
    {
        $motivo = self::mayus($motivo);
        if ($motivo === null || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo del cierre (hasta 300 letras).']);
        }
        DB::transaction(function () use ($quien, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $v->exigirAlmacenero($quien);
            if ($v->estado !== self::PARCIAL) {
                throw ValidationException::withMessages(['vale' => 'Solo se cierra un vale entregado en parte.']);
            }
            $v->forceFill(['estado' => self::CERRADO, 'cerrado_por' => $quien->id, 'cerrado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                'cerrado_en' => now(), 'motivo_cierre' => $motivo])->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    /**
     * Si la fila tenía material PRESTADO por otro almacén que falta
     * devolver: lo que sale cuenta primero como propio y lo que pasa de eso,
     * como prestado (por orden de llegada). Igual que en la salida por robo.
     */
    private static function anotarPrestamos(ValeSalidaDespachoItem $di, ValeSalidaItem $vi, int $almacenId, float $cantidad): void
    {
        $codigo = $vi->codigo_inventario;
        $mismo = fn ($p) => (int) $p->unidad_medida_id === (int) $vi->unidad_medida_id
            && ($vi->material_id ? (int) $p->material_id === (int) $vi->material_id : ($p->material_id === null && $p->descripcion === $vi->descripcion))
            && ($p->fila_area_id === null ? null : (int) $p->fila_area_id) === ($vi->stock_area_id === null ? null : (int) $vi->stock_area_id)
            && (($p->fila_codigo === null || trim($p->fila_codigo) === '') ? null : mb_strtoupper(trim($p->fila_codigo))) === $codigo;
        $prestamos = DevolucionAlmacen::prestamos($almacenId)->filter($mismo)->values();
        if ($prestamos->isEmpty()) {
            return;
        }
        // Todo lo que hay de ese material (cualquier ubicación) menos lo prestado = lo propio.
        $q = DB::table('movimientos_almacen')->where('almacen_id', $almacenId)->where('unidad_medida_id', $vi->unidad_medida_id);
        $vi->material_id ? $q->where('material_id', $vi->material_id) : $q->whereNull('material_id')->where('descripcion', $vi->descripcion);
        $vi->stock_area_id ? $q->where('area_id', $vi->stock_area_id) : $q->whereNull('area_id');
        $codigo ? $q->where('codigo_inventario', $codigo) : $q->whereNull('codigo_inventario');
        $total = (float) $q->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s');
        $propio = max(0, $total - (float) $prestamos->sum('pendiente'));
        $resto = max(0, $cantidad - $propio);
        foreach ($prestamos as $p) {
            if ($resto <= 1e-9) {
                break;
            }
            $parte = round(min($resto, (float) $p->pendiente), 3);
            if ($parte <= 0) {
                continue;
            }
            $r = new ValeDespachoPrestamo;
            $r->forceFill([
                'vale_despacho_item_id' => $di->id,
                'traslado_salida_id' => $p->traslado_salida_id,
                'traslado_almacen_item_id' => $p->traslado_almacen_item_id,
                'cantidad' => $parte,
            ])->save();
            $resto -= $parte;
        }
    }

    // ───────────────────────── Anular y borrar ─────────────────────────

    /** Borra un borrador (quien lo guardó o el jefe de esa área). */
    public function borrar(Empleado $lugar): void
    {
        if (! $this->puedeCorregir($lugar)) {
            throw ValidationException::withMessages(['vale' => 'Solo se borra un vale guardado (sin solicitar), y solo quien lo guardó o el jefe de esa área.']);
        }
        $this->delete();
    }

    /**
     * El área anula su vale mientras el almacén no entregó nada (por
     * autorizar o por despachar). Lo hace quien lo pidió o un jefe de esa
     * área en ese proyecto. Libera lo apartado del stock.
     */
    public function anular(Empleado $lugar, ?string $motivo): void
    {
        $motivo = self::mayus($motivo);
        if ($motivo === null || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => 'Escribe el motivo (hasta 300 letras).']);
        }
        DB::transaction(function () use ($lugar, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $esDelArea = $lugar->activo && ! $lugar->digitador && $lugar->area_id === $v->area_id && $lugar->proyecto_id === $v->proyecto_id;
            if (! $esDelArea) {
                throw ValidationException::withMessages(['vale' => 'Solo el área que pidió el vale puede anularlo.']);
            }
            if (! in_array($v->estado, [self::POR_AUTORIZAR, self::POR_DESPACHAR], true) || $v->despachos()->exists()) {
                throw ValidationException::withMessages(['vale' => 'Solo se anula un vale que el almacén todavía no empezó a entregar.']);
            }
            $v->forceFill([
                'estado' => self::ANULADO,
                'anulado_por' => $lugar->id,
                'anulado_nombre' => mb_strtoupper(trim($lugar->nombre_completo)),
                'anulado_en' => now(),
                'motivo_anulacion' => $motivo,
            ])->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    public static function mayus(mixed $texto): ?string
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($texto ?? ''))));

        return $t === '' ? null : $t;
    }
}
