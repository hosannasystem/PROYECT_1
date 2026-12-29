<?php

namespace App\Models;

use App\Models\Concerns\AutorizacionDeVale;
use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VALE DE SALIDA de material: NO RETORNABLE (se consume) o RETORNABLE
 * (herramientas que vuelven: fecha de devolución y responsables, trabajadores o staff del área).
 *
 * Lo pide un ÁREA de un proyecto al almacén de ese proyecto; el almacenero
 * solo verifica y despacha. Reglas:
 * - Cada ítem sale de una FILA DEL STOCK de ese almacén. Si la fila es de
 *   un área (llegó con su requerimiento), solo esa área la pide y con el
 *   ítem de SU requerimiento (no más de lo que pidió). Si la fila no tiene
 *   área (inventario inicial), cualquier área la pide sin requerimiento.
 * - No se pide más de lo DISPONIBLE: stock de la fila − lo que otros vales
 *   ya solicitados esperan recibir.
 * - Partida del presupuesto del proyecto (obligatoria si tiene presupuesto;
 *   mientras siga en borrador, el vale se guarda pero no se solicita).
 * - Un DIGITADOR solo guarda (borrador); lo solicita el jefe de su área.
 * - Al SOLICITAR toma número, la versión/fecha del formato y el área que
 *   autoriza según el «Flujo de vales» (sin área: pasa directo al almacén).
 * - RETORNABLE: fecha de devolución y, en cada ítem, los TRABAJADORES de la
 *   obra (lista de Recursos Humanos) que se lo llevan; al solicitar, lo que
 *   se llevan suma lo pedido. El almacenero entrega a cada trabajador.
 */
class ValeSalida extends Model
{
    use AutorizacionDeVale, PerteneceAEmpresa;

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
            'fecha_devolucion' => 'date:Y-m-d',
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

    /** Vales de entrada (devoluciones) de este vale retornable. */
    public function entradas(): HasMany
    {
        return $this->hasMany(ValeEntrada::class, 'vale_salida_id')->orderBy('id');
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
     * stock (lo que les falta entregar). Sin contar el vale $sinVale. Con
     * $todaUbicacion, de ese material en todas las ubicaciones.
     */
    public static function apartado(int $almacenId, array $clave, ?int $sinVale = null, bool $todaUbicacion = false): float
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
        if (! $todaUbicacion) {
            ($clave['ubicacion'] ?? null) === null ? $q->whereNull('vale_salida_items.ubicacion') : $q->where('vale_salida_items.ubicacion', $clave['ubicacion']);
        }

        return (float) $q->sum(DB::raw('vale_salida_items.cantidad - vale_salida_items.cantidad_entregada'));
    }

    /**
     * Cuánto se puede pedir AHORA de una fila del stock: lo que hay en la
     * fila menos lo apartado por otros vales, y sin tocar lo INOPERATIVO
     * (herramientas que volvieron malogradas con un vale de entrada: las de
     * esa ubicación, y como tope lo inoperativo del material en todas).
     */
    public static function libre(int $almacenId, array $clave, ?int $sinVale = null): float
    {
        $fila = CambioUbicacionAlmacen::saldoDe($almacenId, $clave) - self::apartado($almacenId, $clave, $sinVale) - ValeEntrada::inoperativoFila($almacenId, $clave);
        $inoperativo = ValeEntrada::inoperativo($almacenId, $clave);
        if ($inoperativo <= 0) {
            return max(0, round($fila, 3));
        }
        $operativo = ValeEntrada::saldoMaterial($almacenId, $clave) - $inoperativo - self::apartado($almacenId, $clave, $sinVale, true);

        return max(0, round(min($fila, $operativo), 3));
    }

    /**
     * Cuánto de un ítem de requerimiento ya se pidió en vales (solicitados,
     * entregados o cerrados: de los cerrados, solo lo entregado), menos lo
     * que ya VOLVIÓ al almacén con un vale de entrada (se puede volver a
     * pedir). Las reposiciones no cuentan (reemplazan lo que volvió malogrado).
     * Sin contar el vale $sinVale.
     */
    public static function pedidoDeRequerimiento(int $requerimientoItemId, ?int $sinVale = null): float
    {
        $pedido = (float) ValeSalidaItem::query()->join('vales_salida as v', 'v.id', '=', 'vale_salida_items.vale_salida_id')
            ->where('vale_salida_items.requerimiento_item_id', $requerimientoItemId)->whereIn('v.estado', self::CUENTAN)
            ->whereNull('vale_salida_items.reposicion_de_id')
            ->when($sinVale, fn ($q) => $q->where('v.id', '<>', $sinVale))
            ->sum(DB::raw("CASE WHEN v.estado = 'cerrado' THEN vale_salida_items.cantidad_entregada ELSE vale_salida_items.cantidad END"));
        $volvio = (float) DB::table('vale_entrada_items as ei')->join('vales_entrada as e', 'e.id', '=', 'ei.vale_entrada_id')
            ->join('vale_salida_items as si', 'si.id', '=', 'ei.vale_salida_item_id')
            ->where('si.requerimiento_item_id', $requerimientoItemId)->whereNull('si.reposicion_de_id')
            ->where('e.estado', ValeEntrada::RECIBIDO)
            ->when($sinVale, fn ($q) => $q->where('si.vale_salida_id', '<>', $sinVale))
            ->sum('ei.cantidad_recibida');

        return round(max(0, $pedido - $volvio), 3);
    }

    /**
     * Ítems de requerimiento de esa área en ese proyecto con los que se
     * puede pedir esa fila del stock: mismo material (o descripción si es a
     * mano) y unidad, requerimiento aprobado o en logística/almacén, con
     * saldo por pedir; y las partidas para las que se pidió.
     *
     * @return Collection<int, array{id: int, requerimiento_id: int, numero: ?string, item: int, cantidad: float, pedido: float, por_pedir: float, partidas: array<int, array{id: int, cantidad: float}>}>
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

        $items = $q->orderBy('r.anio')->orderBy('r.correlativo')->orderBy('requerimiento_items.item')->get();
        $cargas = $items->isEmpty() ? collect() : DB::query()->fromSub(RequerimientoItemReparto::cargas(), 'c')->whereIn('requerimiento_item_id', $items->pluck('id'))
            ->whereNotNull('presupuesto_partida_id')->orderBy('reparto_id')->get(['requerimiento_item_id', 'presupuesto_partida_id', 'cantidad'])->groupBy('requerimiento_item_id');

        return $items->map(function ($i) use ($sinVale, $cargas) {
                $pedido = self::pedidoDeRequerimiento($i->id, $sinVale);

                return [
                    'id' => $i->id,
                    'requerimiento_id' => $i->requerimiento_id,
                    'numero' => $i->correlativo === null ? null : str_pad((string) $i->correlativo, 4, '0', STR_PAD_LEFT).'-'.Area::formatoCodigo((int) $i->codigo_area).'-'.$i->anio,
                    'item' => (int) $i->item,
                    'cantidad' => (float) $i->cantidad,
                    'pedido' => $pedido,
                    'por_pedir' => max(0, round((float) $i->cantidad - $pedido, 3)),
                    'partidas' => ($cargas[$i->id] ?? collect())->groupBy('presupuesto_partida_id')->map(fn ($g, $p) => ['id' => (int) $p, 'cantidad' => (float) $g->sum('cantidad')])->values()->all(),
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
                $disponible = self::libre($almacen->id, $clave, $sinVale);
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
     * $datos: tipo, fecha_devolucion (retornable), observaciones, items: [{
     * material_id, descripcion, unidad_medida_id, area_id (de la fila del
     * stock), ubicacion, codigo_inventario, requerimiento_item_id,
     * presupuesto_partida_id, otro_fin (true: no es para ninguna partida),
     * motivo_partida (si no es la que pidió el requerimiento), cantidad, observaciones, responsables (retornable):
     * [{ trabajador_id o empleado_id (staff), cantidad }] }]. Errores con claves «items.N.campo».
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
        if (! array_key_exists($tipo, self::TIPOS)) {
            throw ValidationException::withMessages(['tipo' => 'Elige el tipo de vale: NO RETORNABLE o RETORNABLE.']);
        }
        $devolucion = null;
        if ($tipo === self::RETORNABLE) {
            $f = $datos['fecha_devolucion'] ?? null;
            $valida = is_string($f) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int) substr($f, 5, 2), (int) substr($f, 8, 2), (int) substr($f, 0, 4));
            if ($f !== null && $f !== '' && ! $valida) {
                throw ValidationException::withMessages(['fecha_devolucion' => 'Escribe una fecha de devolución válida.']);
            }
            $devolucion = $valida ? $f : null;
            if ($solicitar && $devolucion === null) {
                throw ValidationException::withMessages(['fecha_devolucion' => 'Escribe la fecha en que se devolverán las herramientas.']);
            }
            if ($solicitar && $devolucion < now()->setTimezone(Requerimiento::ZONA)->toDateString()) {
                throw ValidationException::withMessages(['fecha_devolucion' => 'La fecha de devolución no puede ser pasada.']);
            }
        }
        $observaciones = self::mayus($datos['observaciones'] ?? null);
        if ($observaciones !== null && mb_strlen($observaciones) > 300) {
            throw ValidationException::withMessages(['observaciones' => 'Las observaciones pueden tener hasta 300 letras.']);
        }
        $areaId = $vale?->area_id ?? $lugar->area_id;

        return DB::transaction(function () use ($vale, $lugar, $almacen, $datos, $solicitar, $tipo, $devolucion, $observaciones, $areaId) {
            // Un vale a la vez por almacén: así dos no apartan el mismo stock.
            Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            $items = self::revisarItems($datos['items'] ?? null, $almacen, $areaId, $vale?->id, $solicitar, $tipo);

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
                'fecha_devolucion' => $devolucion,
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
                $responsables = $it['_responsables'];
                unset($it['_responsables']);
                $fila = new ValeSalidaItem;
                $fila->forceFill($it + ['vale_salida_id' => $vale->id, 'item' => $n + 1])->save();
                foreach ($responsables as $r) {
                    $vr = new ValeSalidaResponsable;
                    $vr->forceFill($r + ['vale_salida_item_id' => $fila->id, 'cantidad_entregada' => 0])->save();
                }
            }

            return $vale->fresh('items');
        });
    }

    /**
     * El staff que puede ser responsable en un vale: el activo del área que
     * hace el vale, en el proyecto del almacén.
     *
     * @return Collection<int, Empleado>
     */
    public static function staffResponsable(Almacen $almacen, int $areaId): Collection
    {
        return Empleado::where('empresa_id', $almacen->empresa_id)->where('proyecto_id', $almacen->proyecto_id)
            ->where('area_id', $areaId)->where('activo', true)->orderBy('nombre_completo')->orderBy('id')->get();
    }

    /** Si el presupuesto de ese proyecto sigue en borrador: el aviso con que no se puede solicitar un vale. */
    public static function sinConformidad(int $proyectoId): ?string
    {
        $p = Presupuesto::where('proyecto_id', $proyectoId)->whereNull('base_fijada_en')->whereHas('partidas', fn ($q) => $q->where('es_titulo', false))->first();

        return $p ? Presupuesto::avisoBorrador([Proyecto::whereKey($proyectoId)->value('codigo')]).' Puedes guardar el vale, pero todavía no solicitarlo.' : null;
    }

    /**
     * Revisa los ítems. Siempre: la fila del stock (su área), el ítem del
     * requerimiento, la partida y la cantidad. Al solicitar, además: que
     * haya disponible, que no pase lo que falta pedir del requerimiento y
     * el motivo si el material se usará en otra partida que la que se pidió, o para otro fin.
     * La partida la pone el requerimiento (si se pidió para varias, se elige);
     * lo que no se pidió para ninguna puede ir sin partida.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function revisarItems(mixed $items, Almacen $almacen, int $areaId, ?int $valeId, bool $solicitar, string $tipo = self::NO_RETORNABLE): array
    {
        // Retornable: trabajadores de la lista de la obra (la del proyecto padre si es un adicional).
        $trabajadores = $tipo === self::RETORNABLE
            ? Trabajador::where('proyecto_id', Trabajador::proyectoDeLista(Proyecto::findOrFail($almacen->proyecto_id))->id)->get()->keyBy('id')
            : collect();
        $staff = $tipo === self::RETORNABLE ? self::staffResponsable($almacen, $areaId)->keyBy('id') : collect();
        if (! is_array($items) || $items === []) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un ítem.']);
        }
        if (count($items) > self::MAXIMO_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Un vale puede tener hasta '.self::MAXIMO_ITEMS.' ítems.']);
        }
        if ($solicitar && ($aviso = self::sinConformidad($almacen->proyecto_id))) {
            throw ValidationException::withMessages(['items' => $aviso]);
        }
        $presupuesto = Presupuesto::where('proyecto_id', $almacen->proyecto_id)->whereNotNull('base_fijada_en')->first();
        $partidas = $presupuesto ? PresupuestoPartida::where('presupuesto_id', $presupuesto->id)->get()->keyBy('id') : collect();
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
            $pedidas = collect($req['partidas'] ?? [])->map(fn ($p) => $partidas->get($p['id']))->reject(fn ($p) => $p === null || $p->es_titulo);
            $otroFin = ! empty($it['otro_fin']) && $partida === null && $pedidas->isNotEmpty();
            if (! $otroFin) {
                $partida ??= $pedidas->count() === 1 ? $pedidas->first() : null;
            }
            if ($solicitar && ! $otroFin && $partida === null && $pedidas->isNotEmpty()) {
                $errores[$k.'presupuesto_partida_id'] = "Ítem $n: se pidió para varias partidas: elige en cuál se usará.";

                continue;
            }
            $cambia = $otroFin || ($partida !== null && $pedidas->isNotEmpty() && ! $pedidas->contains('id', $partida->id));
            $motivo = $cambia ? self::mayus($it['motivo_partida'] ?? null) : null;
            if ($cambia && (($motivo === null && $solicitar) || mb_strlen((string) $motivo) > 300)) {
                $errores[$k.'motivo_partida'] = "Ítem $n: escribe ".($otroFin ? 'para qué se usará' : 'por qué se usará en otra partida').' (hasta 300 letras).';

                continue;
            }

            // Retornable: quiénes se lo llevan (suman lo pedido al solicitar).
            $responsables = [];
            if ($tipo === self::RETORNABLE) {
                $lista = is_array($it['responsables'] ?? null) ? array_values($it['responsables']) : [];
                $suma = 0.0;
                $malo = null;
                $dnis = [];
                foreach ($lista as $r) {
                    $r = is_array($r) ? $r : [];
                    $esStaff = ! empty($r['empleado_id']);
                    $id = $esStaff ? $r['empleado_id'] : ($r['trabajador_id'] ?? null);
                    $id = is_numeric($id) ? (int) $id : 0;
                    $p = $esStaff ? $staff->get($id) : $trabajadores->get($id);
                    $quien = $esStaff ? mb_strtoupper((string) $p?->nombre_completo) : $p?->codigo;
                    $clavePersona = ($esStaff ? 'e' : 't').$id;
                    $c = $r['cantidad'] ?? null;
                    if ($esStaff && ! empty($r['trabajador_id'])) {
                        $malo = "Ítem $n: cada responsable es un trabajador o alguien del staff, no los dos.";
                    } elseif (! $p || ! $p->activo) {
                        $malo = $esStaff ? "Ítem $n: elige staff activo de tu área en esta obra." : "Ítem $n: elige trabajadores activos de la lista de la obra.";
                    } elseif (isset($responsables[$clavePersona])) {
                        $malo = $esStaff ? "Ítem $n: $quien está dos veces." : "Ítem $n: el trabajador $quien está dos veces.";
                    } elseif ($p->dni && isset($dnis[$p->dni])) {
                        $malo = "Ítem $n: $quien está dos veces (como trabajador y como staff).";
                    } elseif (! is_numeric($c) || (float) $c <= 0 || round((float) $c, 3) != (float) $c) {
                        $malo = "Ítem $n: escribe cuánto se lleva $quien (mayor que 0).";
                    }
                    if ($malo) {
                        break;
                    }
                    $suma += (float) $c;
                    if ($p->dni) {
                        $dnis[$p->dni] = true;
                    }
                    $responsables[$clavePersona] = [
                        'trabajador_id' => $esStaff ? null : $p->id, 'empleado_id' => $esStaff ? $p->id : null,
                        'trabajador_codigo' => $p->codigo, 'trabajador_nombre' => $esStaff ? $quien : $p->nombre_completo, 'cantidad' => (float) $c,
                    ];
                }
                if ($malo === null && $suma > $cant + 1e-9) {
                    $malo = "Ítem $n: los responsables se llevan ".TrasladoAlmacen::texto($suma).' y el ítem pide '.TrasladoAlmacen::texto($cant).'.';
                }
                if ($malo === null && $solicitar && abs($suma - $cant) > 1e-9) {
                    $malo = $responsables === []
                        ? "Ítem $n: elige quiénes son los responsables."
                        : "Ítem $n: reparte las ".TrasladoAlmacen::texto($cant).' entre los responsables (ahora suman '.TrasladoAlmacen::texto($suma).').';
                }
                if ($malo !== null) {
                    $errores[$k.'responsables'] = $malo;

                    continue;
                }
            }

            // Lo disponible y lo que falta pedir del requerimiento (sumando los ítems de este vale).
            if ($solicitar) {
                $fila = json_encode($clave);
                $usadoFila[$fila] = ($usadoFila[$fila] ?? 0) + $cant;
                $disponible = self::libre($almacen->id, $clave, $valeId);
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
            $firma = json_encode([$clave, $reqId, $partida?->id, $otroFin]);
            if (isset($vistas[$firma])) {
                $errores[$k.'fila'] = "Ítem $n: ya está en el ítem {$vistas[$firma]}".($partida ? ' con la misma partida.' : ($otroFin ? ' para otro fin.' : '.'));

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
                'partida_pedida' => $cambia ? trim(mb_substr($pedidas->count() === 1 ? $pedidas->first()->item.' '.$pedidas->first()->descripcion : $pedidas->pluck('item')->implode(', '), 0, 300)) : null,
                'motivo_partida' => $motivo,
                'cantidad' => $cant,
                'cantidad_entregada' => 0,
                'observaciones' => $obs,
                '_responsables' => array_values($responsables),
            ];
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $limpios;
    }

    // ───────────────────────── Autorizar ─────────────────────────

    // puedeAutorizar() y paraAutorizar(): ver Concerns\AutorizacionDeVale.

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
     * cantidad}] (lo que va en 0 o sin cantidad no sale esta vez). En un vale
     * RETORNABLE, en vez de cantidad: responsables [{vale_salida_responsable_id,
     * cantidad}] (cuánto recibe cada trabajador), estado_material y condicion
     * de la herramienta; lo prestado no se anota (la herramienta vuelve). Cada ítem:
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
            $propios = $v->items()->with('responsables')->lockForUpdate()->get()->keyBy('id');
            $retornable = $v->tipo === self::RETORNABLE;

            $errores = [];
            $salen = [];
            $salenMaterial = [];
            foreach (array_values($items) as $n => $it) {
                $id = (int) ($it['vale_salida_item_id'] ?? 0);
                $reparto = [];
                $estado = $condicion = null;
                if ($retornable) {
                    [$c, $reparto, $malo] = self::repartoDe($propios->get($id), $it);
                    if ($malo !== null) {
                        $errores["items.$n.responsables"] = $malo;

                        continue;
                    }
                    if ($c <= 0) {
                        continue;
                    }
                    $estado = $it['estado_material'] ?? null;
                    $condicion = $it['condicion'] ?? null;
                    if (! array_key_exists((string) $estado, TrasladoAlmacenSalida::ESTADOS_MATERIAL)) {
                        $errores["items.$n.estado_material"] = 'Elige el estado de la herramienta.';

                        continue;
                    }
                    if (! array_key_exists((string) $condicion, TrasladoAlmacenSalida::CONDICIONES)) {
                        $errores["items.$n.condicion"] = 'Elige la condición de la herramienta.';

                        continue;
                    }
                } else {
                    $c = $it['cantidad'] ?? null;
                }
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
                // Lo inoperativo (volvió malogrado con un vale de entrada) no se entrega: el de su fila…
                $malosFila = ValeEntrada::inoperativoFila($v->almacen_id, $vi->clave());
                if ($malosFila > 0 && $c > $saldo - $malosFila + 1e-9) {
                    $errores["items.$n.cantidad"] = $saldo - $malosFila <= 0
                        ? 'Lo que hay en su fila está INOPERATIVO (volvió malogrado): no se entrega.'
                        : 'En su fila solo hay '.TrasladoAlmacen::texto($saldo - $malosFila).' operativo (el resto volvió malogrado).';

                    continue;
                }
                // …y como tope, el del material en todas las ubicaciones.
                $inoperativo = ValeEntrada::inoperativo($v->almacen_id, $vi->clave());
                if ($inoperativo > 0) {
                    $operativo = round(ValeEntrada::saldoMaterial($v->almacen_id, $vi->clave()) - $inoperativo - ($salenMaterial[json_encode(ValeEntrada::claveMaterial($vi->clave()))] ?? 0), 3);
                    if ($c > $operativo + 1e-9) {
                        $errores["items.$n.cantidad"] = $operativo <= 0
                            ? 'Lo que queda de este material está INOPERATIVO (volvió malogrado): no se entrega.'
                            : 'Solo hay '.TrasladoAlmacen::texto($operativo).' operativo (el resto volvió malogrado).';

                        continue;
                    }
                }
                $salenMaterial[json_encode(ValeEntrada::claveMaterial($vi->clave()))] = ($salenMaterial[json_encode(ValeEntrada::claveMaterial($vi->clave()))] ?? 0) + (float) $c;
                $salen[$id] = ['item' => $vi, 'cantidad' => $c, 'reparto' => $reparto, 'estado' => $estado, 'condicion' => $condicion];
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
                $di->forceFill(['vale_salida_despacho_id' => $d->id, 'vale_salida_item_id' => $vi->id, 'cantidad' => $s['cantidad'],
                    'estado_material' => $s['estado'], 'condicion' => $s['condicion']])->save();
                if ($retornable) {
                    foreach ($s['reparto'] as [$resp, $rc]) {
                        $dr = new ValeDespachoResponsable;
                        $dr->forceFill(['vale_despacho_item_id' => $di->id, 'vale_salida_responsable_id' => $resp->id, 'cantidad' => $rc])->save();
                        $resp->forceFill(['cantidad_entregada' => round((float) $resp->cantidad_entregada + $rc, 3)])->save();
                    }
                } else {
                    self::anotarPrestamos($di, $vi, $v->almacen_id, $s['cantidad']);
                }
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
                    'estado_material' => $s['estado'],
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

    /**
     * Vale retornable: lo que el almacenero entrega de un ítem a cada
     * responsable. Devuelve [total, [[responsable, cantidad]…], error o null].
     *
     * @return array{0: float, 1: array<int, array{0: ValeSalidaResponsable, 1: float}>, 2: ?string}
     */
    private static function repartoDe(?ValeSalidaItem $vi, array $it): array
    {
        $total = 0.0;
        $reparto = [];
        $vistos = [];
        foreach (is_array($it['responsables'] ?? null) ? array_values($it['responsables']) : [] as $r) {
            $rc = is_array($r) ? ($r['cantidad'] ?? null) : null;
            if ($rc === null || $rc === '' || (is_numeric($rc) && (float) $rc == 0)) {
                continue;
            }
            if (! $vi) {
                return [0.0, [], 'Ese material no es de este vale.'];
            }
            $rid = (int) ($r['vale_salida_responsable_id'] ?? 0);
            $resp = $vi->responsables->firstWhere('id', $rid);
            if (! $resp || isset($vistos[$rid])) {
                return [0.0, [], $resp ? ($resp->esStaff() ? '' : 'El trabajador ').$resp->etiqueta().' está dos veces.' : 'Esa persona no es responsable de este material.'];
            }
            $vistos[$rid] = true;
            if (! is_numeric($rc) || (float) $rc < 0 || round((float) $rc, 3) != (float) $rc) {
                return [0.0, [], "Escribe cuánto recibe {$resp->etiqueta()} (hasta 3 decimales)."];
            }
            if ((float) $rc > $resp->pendiente() + 1e-9) {
                return [0.0, [], $resp->pendiente() <= 0
                    ? "{$resp->etiqueta()} ya recibió todo lo suyo."
                    : "A {$resp->etiqueta()} solo le falta entregar ".TrasladoAlmacen::texto($resp->pendiente()).'.'];
            }
            $reparto[] = [$resp, (float) $rc];
            $total += (float) $rc;
        }

        return [round($total, 3), $reparto, null];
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
