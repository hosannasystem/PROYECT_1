<?php

namespace App\Models;

use App\Models\Concerns\AutorizacionDeVale;
use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * VALE DE ENTRADA: devuelve al almacén lo que salió con un vale de salida
 * RETORNABLE (herramientas). Reglas:
 * - Lo pide el ÁREA que hizo el vale de salida (el digitador solo guarda;
 *   lo solicita el jefe de su área).
 * - Cada fila = lo que devuelve UN trabajador de un ítem: no más de lo que
 *   ese trabajador tiene por devolver (lo recibido menos lo ya devuelto o
 *   en trámite en otro vale de entrada).
 * - Al SOLICITAR toma número propio, la versión/fecha del formato y el área
 *   que autoriza según el «Flujo de vales» (tipo entrada; sin área: va
 *   directo al almacén). PARCIAL o TOTAL lo calcula el sistema: TOTAL si
 *   con este vale ya no queda nada del vale de salida por devolver.
 * - El ALMACENERO recibe: cuánto llegó, estado de ingreso, condición
 *   (operativo / inoperativo / malogrado), ubicación y comentario. Lo
 *   recibido vuelve al stock; lo que no está operativo queda INOPERATIVO
 *   (no se entrega con otro vale). Lo que no llegó sigue a cargo del trabajador.
 * - REPOSICIÓN: si volvió malogrado, el almacenero agrega en el mismo vale
 *   de salida otra herramienta (otro código) para ese trabajador.
 */
class ValeEntrada extends Model
{
    use AutorizacionDeVale, PerteneceAEmpresa;

    protected $table = 'vales_entrada';

    public const BORRADOR = 'borrador';

    public const POR_AUTORIZAR = 'por_autorizar';

    public const POR_RECIBIR = 'por_recibir';

    public const RECIBIDO = 'recibido';

    public const RECHAZADO = 'rechazado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::BORRADOR => 'Guardado (sin solicitar)',
        self::POR_AUTORIZAR => 'Por autorizar',
        self::POR_RECIBIR => 'Por recibir',
        self::RECIBIDO => 'Recibido',
        self::RECHAZADO => 'Rechazado',
        self::ANULADO => 'Anulado',
    ];

    /** Lo que está en camino: cuenta como devuelto mientras se decide. */
    public const EN_TRAMITE = [self::POR_AUTORIZAR, self::POR_RECIBIR];

    public const PARCIAL = 'parcial';

    public const TOTAL = 'total';

    public const TIPOS = [self::PARCIAL => 'Parcial', self::TOTAL => 'Total'];

    public const OPERATIVO = 'operativo';

    /** Vales de salida de los que se puede devolver (ya se entregó algo). */
    public const SALIDAS_DEVOLVIBLES = [ValeSalida::PARCIAL, ValeSalida::ATENDIDO, ValeSalida::CERRADO];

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
            'recibido_en' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ValeEntradaItem::class)->orderBy('item');
    }

    public function salida(): BelongsTo
    {
        return $this->belongsTo(ValeSalida::class, 'vale_salida_id');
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

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'creado_por');
    }

    public function autorizaArea(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'autoriza_area_id');
    }

    /** «0003-2026» (sin número mientras es borrador). */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null : str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    // ───────────────────────── Stock inoperativo ─────────────────────────

    /** La clave de un material en el almacén sin su ubicación (material, unidad, área, código). */
    public static function claveMaterial(array $clave): array
    {
        return [
            'material_id' => empty($clave['material_id']) ? null : (int) $clave['material_id'],
            'descripcion' => empty($clave['material_id']) ? ($clave['descripcion'] ?? '') : null,
            'unidad_medida_id' => (int) $clave['unidad_medida_id'],
            'area_id' => empty($clave['area_id']) ? null : (int) $clave['area_id'],
            'codigo_inventario' => empty($clave['codigo_inventario']) ? null : mb_strtoupper(trim($clave['codigo_inventario'])),
        ];
    }

    /** Movimientos de ese material (en cualquier ubicación). */
    private static function delMaterial(int $almacenId, array $clave)
    {
        $c = self::claveMaterial($clave);
        $q = DB::table('movimientos_almacen as m')->where('m.almacen_id', $almacenId)->where('m.unidad_medida_id', $c['unidad_medida_id']);
        $c['material_id'] ? $q->where('m.material_id', $c['material_id']) : $q->whereNull('m.material_id')->where('m.descripcion', $c['descripcion']);
        $c['area_id'] ? $q->where('m.area_id', $c['area_id']) : $q->whereNull('m.area_id');
        $c['codigo_inventario'] ? $q->where('m.codigo_inventario', $c['codigo_inventario']) : $q->whereNull('m.codigo_inventario');

        return $q;
    }

    /** Lo que hay de ese material en el almacén (todas las ubicaciones). */
    public static function saldoMaterial(int $almacenId, array $clave): float
    {
        return (float) self::delMaterial($almacenId, $clave)->selectRaw("SUM(CASE WHEN m.tipo = 'entrada' THEN m.cantidad ELSE -m.cantidad END) AS s")->value('s');
    }

    /**
     * Cuánto de ese material está INOPERATIVO: lo que volvió con vales de
     * entrada sin estar operativo, menos lo que después salió por otro
     * camino que no es un vale (movimiento a otro almacén, devolución o robo:
     * se supone que lo malogrado sale primero), y nunca más de lo que hay.
     */
    public static function inoperativo(int $almacenId, array $clave): float
    {
        $volvio = (float) self::delMaterial($almacenId, $clave)->where('m.origen', MovimientoAlmacen::ORIGEN_VALE_ENTRADA)->where('m.tipo', MovimientoAlmacen::ENTRADA)
            ->join('vale_entrada_items as ei', 'ei.id', '=', 'm.vale_entrada_item_id')->where('ei.condicion', '<>', self::OPERATIVO)->sum('m.cantidad');
        if ($volvio <= 0) {
            return 0.0;
        }
        $salio = (float) self::delMaterial($almacenId, $clave)->where('m.tipo', MovimientoAlmacen::SALIDA)
            ->whereIn('m.origen', [MovimientoAlmacen::ORIGEN_TRASLADO, MovimientoAlmacen::ORIGEN_DEVOLUCION, MovimientoAlmacen::ORIGEN_ROBO])->sum('m.cantidad');

        return round(max(0, min($volvio - $salio, self::saldoMaterial($almacenId, $clave))), 3);
    }

    /**
     * Lo INOPERATIVO de una fila del stock (con su ubicación): lo que volvió
     * a esa ubicación sin estar operativo, menos lo que después salió de ella
     * por otro camino que no es un vale (cambio de ubicación, movimiento,
     * devolución o robo), y nunca más de lo que hay en la fila.
     */
    public static function inoperativoFila(int $almacenId, array $clave): float
    {
        $malos = ValeEntradaItem::where('condicion', '<>', self::OPERATIVO)->select('id');
        $volvio = (float) MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacenId, $clave)
            ->where('origen', MovimientoAlmacen::ORIGEN_VALE_ENTRADA)->where('tipo', MovimientoAlmacen::ENTRADA)
            ->whereIn('vale_entrada_item_id', $malos)->sum('cantidad');
        if ($volvio <= 0) {
            return 0.0;
        }
        $salio = (float) MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacenId, $clave)->where('tipo', MovimientoAlmacen::SALIDA)
            ->whereIn('origen', [MovimientoAlmacen::ORIGEN_UBICACION, MovimientoAlmacen::ORIGEN_TRASLADO, MovimientoAlmacen::ORIGEN_DEVOLUCION, MovimientoAlmacen::ORIGEN_ROBO])->sum('cantidad');
        $saldo = (float) MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacenId, $clave)->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s');

        return round(max(0, min($volvio - $salio, $saldo)), 3);
    }

    // ───────────────────────── Lo que falta devolver ─────────────────────────

    /**
     * Lo devuelto (recibido) y lo en trámite de cada responsable, sin contar
     * el vale de entrada $sinVale.
     *
     * @return array<int, array{devuelto: float, en_tramite: float}>
     */
    public static function devolucionesDe(iterable $responsableIds, ?int $sinVale = null): array
    {
        $ids = collect($responsableIds)->values()->all();
        if ($ids === []) {
            return [];
        }
        $filas = DB::table('vale_entrada_items as ei')->join('vales_entrada as e', 'e.id', '=', 'ei.vale_entrada_id')
            ->whereIn('ei.vale_salida_responsable_id', $ids)
            ->whereIn('e.estado', [...self::EN_TRAMITE, self::RECIBIDO])
            ->when($sinVale, fn ($q) => $q->where('e.id', '<>', $sinVale))
            ->groupBy('ei.vale_salida_responsable_id')
            ->selectRaw("ei.vale_salida_responsable_id AS r,
                SUM(CASE WHEN e.estado = 'recibido' THEN COALESCE(ei.cantidad_recibida, 0) ELSE 0 END) AS devuelto,
                SUM(CASE WHEN e.estado <> 'recibido' THEN ei.cantidad ELSE 0 END) AS en_tramite")
            ->get();
        $r = [];
        foreach ($filas as $f) {
            $r[(int) $f->r] = ['devuelto' => round((float) $f->devuelto, 3), 'en_tramite' => round((float) $f->en_tramite, 3)];
        }

        return $r;
    }

    /**
     * Por cada trabajador de cada ítem del vale de salida: cuánto recibió,
     * cuánto ya devolvió, cuánto está en trámite y cuánto falta devolver.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function porDevolver(ValeSalida $salida, ?int $sinVale = null): Collection
    {
        $items = $salida->items()->with(['responsables', 'unidadMedida:id,nombre,abreviatura', 'material:id,codigo'])->get();
        $dev = self::devolucionesDe($items->flatMap(fn ($i) => $i->responsables->pluck('id')), $sinVale);
        $filas = collect();
        foreach ($items as $i) {
            foreach ($i->responsables as $r) {
                $d = $dev[$r->id] ?? ['devuelto' => 0.0, 'en_tramite' => 0.0];
                $filas->push([
                    'vale_salida_item_id' => $i->id,
                    'item' => $i->item,
                    'codigo' => $i->material?->codigo,
                    'descripcion' => $i->descripcion,
                    'unidad' => $i->unidadMedida?->abreviatura ?? $i->unidadMedida?->nombre,
                    'codigo_inventario' => $i->codigo_inventario,
                    'ubicacion' => $i->ubicacion,
                    'partida_item' => $i->partida_item,
                    'partida_descripcion' => $i->partida_descripcion,
                    'centro_costo' => $i->centro_costo,
                    'es_reposicion' => $i->reposicion_de_id !== null,
                    'vale_salida_responsable_id' => $r->id,
                    'es_staff' => $r->esStaff(),
                    'trabajador_codigo' => $r->trabajador_codigo,
                    'trabajador_nombre' => $r->trabajador_nombre,
                    'entregado' => (float) $r->cantidad_entregada,
                    'devuelto' => $d['devuelto'],
                    'en_tramite' => $d['en_tramite'],
                    'por_devolver' => round(max(0, (float) $r->cantidad_entregada - $d['devuelto'] - $d['en_tramite']), 3),
                ]);
            }
        }

        return $filas;
    }

    // ───────────────────────── Pendientes por trabajador ─────────────────────────

    /**
     * HERRAMIENTAS POR DEVOLVER: por cada responsable (trabajador o staff) de cada ítem de los vales
     * de salida RETORNABLES de $salidas (ya entregados), lo que todavía tiene
     * en su poder: entregado − devuelto (lo que está en trámite de devolución
     * sigue en su poder hasta que el almacén lo recibe). Con $trabajadorIds o
     * $empleadoIds, solo esas personas. Con $soloPendientes = false, también lo que ya
     * devolvió todo (para su historial).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function pendientesDe(EloquentBuilder $salidas, ?array $trabajadorIds = null, bool $soloPendientes = true, ?array $empleadoIds = null): Collection
    {
        $entrega = DB::table('vale_despacho_responsables as dr')
            ->join('vale_salida_despacho_items as di', 'di.id', '=', 'dr.vale_despacho_item_id')
            ->join('vale_salida_despachos as d', 'd.id', '=', 'di.vale_salida_despacho_id')
            ->whereColumn('dr.vale_salida_responsable_id', 'r.id')->selectRaw('MAX(d.fecha)');
        $filas = DB::table('vale_salida_responsables as r')
            ->join('vale_salida_items as i', 'i.id', '=', 'r.vale_salida_item_id')
            ->join('vales_salida as v', 'v.id', '=', 'i.vale_salida_id')
            ->leftJoin('trabajadores as t', 't.id', '=', 'r.trabajador_id')
            ->leftJoin('empleados as em', 'em.id', '=', 'r.empleado_id')
            ->join('areas as a', 'a.id', '=', 'v.area_id')
            ->join('proyectos as p', 'p.id', '=', 'v.proyecto_id')
            ->join('almacenes as al', 'al.id', '=', 'v.almacen_id')
            ->join('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->leftJoin('materiales as m', 'm.id', '=', 'i.material_id')
            ->whereIn('v.id', (clone $salidas)->select('vales_salida.id'))
            ->where('v.tipo', ValeSalida::RETORNABLE)->whereIn('v.estado', self::SALIDAS_DEVOLVIBLES)
            ->where('r.cantidad_entregada', '>', 0)
            ->when($trabajadorIds !== null || $empleadoIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('r.trabajador_id', $trabajadorIds ?? [])->orWhereIn('r.empleado_id', $empleadoIds ?? [])))
            ->select([
                'r.id as responsable_id', 'r.trabajador_id', 'r.empleado_id', 'r.trabajador_codigo', 'r.trabajador_nombre', 'r.cantidad_entregada',
                'v.id as vale_id', 'v.correlativo', 'v.anio', 'v.estado as vale_estado', 'v.fecha_devolucion',
                'a.nombre as area', 'p.codigo as proyecto', 'al.id as almacen_id', 'al.codigo as almacen', 'al.estado as almacen_estado',
                'i.item', 'i.descripcion', 'i.codigo_inventario', 'i.reposicion_de_id', 'm.codigo as codigo',
                DB::raw('COALESCE(t.activo, em.activo) as trabajador_activo'),
                DB::raw('COALESCE(u.abreviatura, u.nombre) as unidad'),
            ])
            ->selectSub($entrega, 'fecha_entrega')
            ->orderBy('r.trabajador_codigo')->orderBy('v.anio')->orderBy('v.correlativo')->orderBy('i.item')
            ->get();
        $dev = self::devolucionesDe($filas->pluck('responsable_id'));
        // «Hoy» es el día en Lima (el servidor trabaja en UTC: de 7 p. m. a medianoche ya sería mañana).
        $hoy = \Carbon\Carbon::parse(now()->setTimezone(Requerimiento::ZONA)->toDateString());

        return $filas->map(function ($f) use ($dev, $hoy, $soloPendientes) {
            $d = $dev[$f->responsable_id] ?? ['devuelto' => 0.0, 'en_tramite' => 0.0];
            $tiene = round(max(0, (float) $f->cantidad_entregada - $d['devuelto']), 3);
            $porDevolver = round(max(0, $tiene - $d['en_tramite']), 3);
            $atraso = $f->fecha_devolucion ? (int) \Carbon\Carbon::parse($f->fecha_devolucion)->startOfDay()->diffInDays($hoy, false) : 0;

            return $soloPendientes && $tiene <= 0 ? null : [
                'vale_salida_responsable_id' => (int) $f->responsable_id,
                // Quién es: «t12» (trabajador 12) o «e5» (staff, empleado 5).
                'persona' => $f->empleado_id ? 'e'.$f->empleado_id : 't'.$f->trabajador_id,
                'es_staff' => $f->empleado_id !== null,
                'trabajador_id' => $f->trabajador_id === null ? null : (int) $f->trabajador_id,
                'empleado_id' => $f->empleado_id === null ? null : (int) $f->empleado_id,
                'trabajador_codigo' => $f->trabajador_codigo,
                'trabajador_nombre' => $f->trabajador_nombre,
                'trabajador_activo' => (bool) $f->trabajador_activo,
                'vale_salida_id' => (int) $f->vale_id,
                'vale_numero' => str_pad((string) $f->correlativo, 4, '0', STR_PAD_LEFT).'-'.$f->anio,
                'vale_estado' => $f->vale_estado,
                'area' => $f->area,
                'proyecto' => $f->proyecto,
                'almacen_id' => (int) $f->almacen_id,
                'almacen' => $f->almacen,
                'almacen_activo' => $f->almacen_estado === 'activo',
                'item' => (int) $f->item,
                'codigo' => $f->codigo,
                'descripcion' => $f->descripcion,
                'unidad' => $f->unidad,
                'codigo_inventario' => $f->codigo_inventario,
                'es_reposicion' => $f->reposicion_de_id !== null,
                'fecha_entrega' => $f->fecha_entrega,
                'fecha_devolucion' => $f->fecha_devolucion,
                'entregado' => (float) $f->cantidad_entregada,
                'devuelto' => $d['devuelto'],
                'en_tramite' => $d['en_tramite'],
                'tiene' => $tiene,
                'por_devolver' => $porDevolver,
                // Días de atraso: solo si queda algo por devolver y ya pasó la fecha.
                'dias_atraso' => $porDevolver > 0 && $atraso > 0 ? $atraso : 0,
            ];
        })->filter()->values();
    }

    /**
     * Las filas de pendientesDe juntas por persona (trabajador o staff): totales, cuántas
     * herramientas tiene vencidas y el mayor atraso.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function agruparPorTrabajador(Collection $filas): Collection
    {
        return $filas->groupBy('persona')->map(function (Collection $g) {
            $p = $g->first();

            return [
                'persona' => $p['persona'],
                'es_staff' => $p['es_staff'],
                'trabajador_id' => $p['trabajador_id'],
                'empleado_id' => $p['empleado_id'],
                'codigo' => $p['trabajador_codigo'],
                'nombre' => $p['trabajador_nombre'],
                'activo' => $p['trabajador_activo'],
                'proyectos' => $g->pluck('proyecto')->unique()->values(),
                'vales' => $g->pluck('vale_salida_id')->unique()->count(),
                'herramientas' => $g->count(),
                'tiene' => round($g->sum('tiene'), 3),
                'en_tramite' => round($g->sum('en_tramite'), 3),
                'por_devolver' => round($g->sum('por_devolver'), 3),
                'vencidas' => $g->where('dias_atraso', '>', 0)->count(),
                'mayor_atraso' => (int) $g->max('dias_atraso'),
                'filas' => $g->values(),
            ];
        })->sortBy([['mayor_atraso', 'desc'], ['codigo', 'asc']])->values();
    }

    // ───────────────────────── Quién ─────────────────────────

    /** Por qué ese lugar no puede devolver con ese vale de salida (null si puede). */
    public static function motivoNoPuedeDevolver(Empleado $lugar, ValeSalida $salida): ?string
    {
        if ($salida->empresa_id !== $lugar->empresa_id || ! $lugar->activo) {
            return 'Ese vale no es de tu empresa o ese lugar ya no está activo.';
        }
        if ($lugar->area_id !== $salida->area_id || $lugar->proyecto_id !== $salida->proyecto_id) {
            return 'Solo el área que pidió el vale de salida hace su vale de entrada.';
        }
        if ($salida->tipo !== ValeSalida::RETORNABLE) {
            return 'Solo se devuelve lo que salió con un vale RETORNABLE.';
        }
        if (! in_array($salida->estado, self::SALIDAS_DEVOLVIBLES, true)) {
            return 'De ese vale de salida todavía no se entregó nada.';
        }
        $almacen = Almacen::find($salida->almacen_id);
        if ($almacen?->estado !== 'activo') {
            return 'El almacén '.($almacen?->codigo ?? '').' no está activo.';
        }

        return null;
    }

    /** Vales de salida retornables de esa área y proyecto con algo por devolver. */
    public static function salidasDevolvibles(Empleado $lugar): Collection
    {
        if (! $lugar->activo || $lugar->proyecto_id === null) {
            return collect();
        }

        return ValeSalida::where('empresa_id', $lugar->empresa_id)->where('area_id', $lugar->area_id)->where('proyecto_id', $lugar->proyecto_id)
            ->where('tipo', ValeSalida::RETORNABLE)->whereIn('estado', self::SALIDAS_DEVOLVIBLES)
            ->with('almacen:id,codigo,estado')->orderByDesc('id')->limit(300)->get()
            ->filter(fn (ValeSalida $v) => $v->almacen?->estado === 'activo' && self::porDevolver($v)->sum('por_devolver') > 0)
            ->values();
    }

    /** ¿Ese lugar puede corregir el borrador? Quien lo guardó, o un jefe de esa área en ese proyecto. */
    public function puedeCorregir(Empleado $lugar): bool
    {
        return $this->estado === self::BORRADOR && $lugar->activo && $lugar->empresa_id === $this->empresa_id
            && ($lugar->id === $this->creado_por
                || ($lugar->area_id === $this->area_id && $lugar->proyecto_id === $this->proyecto_id && ! $lugar->digitador));
    }

    // ───────────────────────── Guardar y solicitar ─────────────────────────

    /**
     * Guarda el vale de entrada (nuevo o un borrador) y, con $solicitar, lo
     * SOLICITA. $datos: observaciones, items: [{ vale_salida_responsable_id,
     * cantidad, comentario }] (las filas en 0 o vacías no van). Errores con
     * claves «items.N.campo».
     */
    public static function guardar(?self $vale, Empleado $lugar, ValeSalida $salida, array $datos, bool $solicitar): self
    {
        if ($vale !== null) {
            if ($vale->estado !== self::BORRADOR) {
                throw ValidationException::withMessages(['vale' => 'Este vale de entrada ya fue solicitado: no se puede cambiar.']);
            }
            if (! $vale->puedeCorregir($lugar)) {
                throw ValidationException::withMessages(['vale' => 'Solo quien lo guardó o el jefe de esa área puede cambiarlo.']);
            }
            if ($vale->vale_salida_id !== $salida->id) {
                throw ValidationException::withMessages(['vale_salida_id' => 'El vale de salida no se cambia.']);
            }
        }
        if ($m = self::motivoNoPuedeDevolver($lugar, $salida)) {
            throw ValidationException::withMessages(['vale_salida_id' => $m]);
        }
        if ($solicitar && $lugar->digitador) {
            throw ValidationException::withMessages(['vale' => 'En este lugar eres DIGITADOR: guarda el vale y el jefe de tu área lo solicitará.']);
        }
        $observaciones = ValeSalida::mayus($datos['observaciones'] ?? null);
        if ($observaciones !== null && mb_strlen($observaciones) > 300) {
            throw ValidationException::withMessages(['observaciones' => 'El comentario puede tener hasta 300 letras.']);
        }

        return DB::transaction(function () use ($vale, $lugar, $salida, $datos, $solicitar, $observaciones) {
            // Un vale a la vez por vale de salida: así dos no devuelven lo mismo.
            ValeSalida::whereKey($salida->id)->lockForUpdate()->first();
            [$items, $todo] = self::revisarItems($datos['items'] ?? null, $salida, $vale?->id, $solicitar);

            $nuevo = $vale === null;
            $vale ??= new self;
            if ($nuevo) {
                $vale->forceFill([
                    'empresa_id' => $salida->empresa_id,
                    'proyecto_id' => $salida->proyecto_id,
                    'almacen_id' => $salida->almacen_id,
                    'vale_salida_id' => $salida->id,
                    'area_id' => $salida->area_id,
                    'creado_por' => $lugar->id,
                    'estado' => self::BORRADOR,
                ]);
            }
            $vale->forceFill([
                'empleado_id' => $lugar->id,
                'solicitante_nombre' => mb_strtoupper(trim($lugar->nombre_completo)),
                'observaciones' => $observaciones,
            ]);
            if ($solicitar) {
                $creador = $nuevo ? $lugar : Empleado::find($vale->creado_por);
                $anio = (int) now()->setTimezone(Requerimiento::ZONA)->format('Y');
                Proyecto::whereKey($salida->proyecto_id)->lockForUpdate()->first();
                $formato = FormatoVale::de($salida->empresa_id, ValeFlujo::ENTRADA);
                $autoriza = ValeFlujo::areaQueAutoriza(Proyecto::findOrFail($salida->proyecto_id), ValeFlujo::ENTRADA);
                // TOTAL: con esto ya no queda nada por devolver y el almacén ya no tiene nada por entregar.
                $total = $todo && in_array($salida->fresh()->estado, [ValeSalida::ATENDIDO, ValeSalida::CERRADO], true);
                $vale->forceFill([
                    'estado' => $autoriza ? self::POR_AUTORIZAR : self::POR_RECIBIR,
                    'tipo' => $total ? self::TOTAL : self::PARCIAL,
                    'anio' => $anio,
                    'correlativo' => ((int) self::where('proyecto_id', $salida->proyecto_id)->where('anio', $anio)->max('correlativo')) + 1,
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
                $fila = new ValeEntradaItem;
                $fila->forceFill($it + ['vale_entrada_id' => $vale->id, 'item' => $n + 1])->save();
            }

            return $vale->fresh('items');
        });
    }

    /**
     * Revisa las filas: cada una, un trabajador de un ítem del vale de
     * salida, sin repetir, y no más de lo que tiene por devolver. Devuelve
     * las filas limpias y si con ellas se devuelve TODO lo pendiente.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private static function revisarItems(mixed $items, ValeSalida $salida, ?int $valeId, bool $solicitar): array
    {
        $pendientes = self::porDevolver($salida, $valeId)->keyBy('vale_salida_responsable_id');
        $errores = [];
        $limpios = [];
        $vistos = [];
        foreach (is_array($items) ? array_values($items) : [] as $i => $it) {
            $it = is_array($it) ? $it : [];
            $k = "items.$i.";
            $c = $it['cantidad'] ?? null;
            if ($c === null || $c === '' || (is_numeric($c) && (float) $c == 0)) {
                continue;
            }
            $rid = (int) ($it['vale_salida_responsable_id'] ?? 0);
            $p = $pendientes->get($rid);
            if (! $p) {
                $errores[$k.'cantidad'] = 'Fila '.($i + 1).': esa persona no tiene material de este vale de salida.';

                continue;
            }
            $quien = "Ítem {$p['item']} · ".($p['es_staff'] ? $p['trabajador_nombre'] : $p['trabajador_codigo']);
            if (isset($vistos[$rid])) {
                $errores[$k.'cantidad'] = "$quien: está dos veces.";

                continue;
            }
            $vistos[$rid] = true;
            if (! is_numeric($c) || (float) $c < 0 || round((float) $c, 3) != (float) $c) {
                $errores[$k.'cantidad'] = "$quien: escribe la cantidad a devolver (mayor que 0, hasta 3 decimales).";

                continue;
            }
            $c = (float) $c;
            if ($c > $p['por_devolver'] + 1e-9) {
                $errores[$k.'cantidad'] = $p['por_devolver'] <= 0
                    ? "$quien: ya no tiene nada por devolver."
                    : "$quien: solo tiene ".TrasladoAlmacen::texto($p['por_devolver']).' por devolver.';

                continue;
            }
            $comentario = ValeSalida::mayus($it['comentario'] ?? null);
            if ($comentario !== null && mb_strlen($comentario) > 300) {
                $errores[$k.'comentario'] = "$quien: el comentario puede tener hasta 300 letras.";

                continue;
            }
            $limpios[] = [
                'vale_salida_item_id' => $p['vale_salida_item_id'],
                'vale_salida_responsable_id' => $rid,
                'trabajador_codigo' => $p['trabajador_codigo'],
                'trabajador_nombre' => $p['trabajador_nombre'],
                'cantidad' => $c,
                'comentario' => $comentario,
            ];
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        if ($limpios === []) {
            throw ValidationException::withMessages(['items' => 'Escribe cuánto devuelve al menos un trabajador.']);
        }
        $devuelve = collect($limpios)->keyBy('vale_salida_responsable_id');
        $todo = $pendientes->every(fn ($p, $rid) => abs($p['por_devolver'] - (float) ($devuelve->get($rid)['cantidad'] ?? 0)) <= 1e-9);

        return [$limpios, $todo];
    }

    /** Borra un borrador (quien lo guardó o el jefe de esa área). */
    public function borrar(Empleado $lugar): void
    {
        if (! $this->puedeCorregir($lugar)) {
            throw ValidationException::withMessages(['vale' => 'Solo se borra un vale guardado (sin solicitar), y solo quien lo guardó o el jefe de esa área.']);
        }
        $this->delete();
    }

    /** El área anula su vale de entrada mientras el almacén no lo recibió. */
    public function anular(Empleado $lugar, ?string $motivo): void
    {
        $motivo = self::motivo($motivo);
        DB::transaction(function () use ($lugar, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! ($lugar->activo && ! $lugar->digitador && $lugar->area_id === $v->area_id && $lugar->proyecto_id === $v->proyecto_id)) {
                throw ValidationException::withMessages(['vale' => 'Solo el área que pidió el vale puede anularlo.']);
            }
            if (! in_array($v->estado, self::EN_TRAMITE, true)) {
                throw ValidationException::withMessages(['vale' => 'Solo se anula un vale de entrada que el almacén todavía no recibió.']);
            }
            $v->forceFill(['estado' => self::ANULADO, 'anulado_por' => $lugar->id, 'anulado_nombre' => mb_strtoupper(trim($lugar->nombre_completo)),
                'anulado_en' => now(), 'motivo_anulacion' => $motivo])->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    // ───────────────────────── Autorizar ─────────────────────────

    public function autorizar(Empleado $lugar): void
    {
        $this->decidir($lugar, true, null);
    }

    public function rechazar(Empleado $lugar, ?string $motivo): void
    {
        $this->decidir($lugar, false, self::motivo($motivo, 'rechazo'));
    }

    private function decidir(Empleado $lugar, bool $autoriza, ?string $motivo): void
    {
        DB::transaction(function () use ($lugar, $autoriza, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($v->estado !== self::POR_AUTORIZAR) {
                throw ValidationException::withMessages(['vale' => 'Este vale de entrada ya no está por autorizar ('.mb_strtolower(self::ESTADOS[$v->estado] ?? $v->estado).').']);
            }
            if (! $v->puedeAutorizar($lugar)) {
                throw ValidationException::withMessages(['vale' => 'Solo el área que autoriza los vales de entrada de este proyecto puede hacerlo.']);
            }
            $nombre = mb_strtoupper(trim($lugar->nombre_completo));
            $v->forceFill($autoriza
                ? ['estado' => self::POR_RECIBIR, 'autorizado_por' => $lugar->id, 'autorizado_nombre' => $nombre, 'autorizado_en' => now()]
                : ['estado' => self::RECHAZADO, 'rechazado_por' => $lugar->id, 'rechazado_nombre' => $nombre, 'rechazado_en' => now(), 'motivo_rechazo' => $motivo]
            )->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    // ───────────────────────── Almacén: recibir ─────────────────────────

    /** El almacenero es el responsable del almacén del vale, y ese almacén está activo. */
    private static function exigirAlmacenero(int $almacenId, Empleado $quien): Almacen
    {
        $almacen = Almacen::whereKey($almacenId)->lockForUpdate()->firstOrFail();
        if ($almacen->empresa_id !== $quien->empresa_id || (int) $almacen->responsable_id !== $quien->id || ! $quien->activo) {
            throw ValidationException::withMessages(['vale' => 'Solo el responsable del almacén '.$almacen->codigo.' puede hacerlo.']);
        }
        if ($almacen->estado !== 'activo') {
            throw ValidationException::withMessages(['vale' => 'El almacén '.$almacen->codigo.' no está activo.']);
        }

        return $almacen;
    }

    /**
     * El almacenero RECIBE lo devuelto. $items: [{ vale_entrada_item_id,
     * cantidad_recibida, estado_material, condicion, ubicacion, comentario }]
     * (todas las filas del vale). Lo recibido entra al stock (movimiento
     * «vale_entrada») en la misma fila de la que salió, salvo la ubicación.
     * Errores con claves «vale», «items», «items.N.campo».
     */
    public function recibir(Empleado $quien, array $items, ?string $observaciones): void
    {
        $observaciones = ValeSalida::mayus($observaciones);
        if ($observaciones !== null && mb_strlen($observaciones) > 300) {
            throw ValidationException::withMessages(['observaciones' => 'Las observaciones pueden tener hasta 300 letras.']);
        }
        DB::transaction(function () use ($quien, $items, $observaciones) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($v->estado !== self::POR_RECIBIR) {
                throw ValidationException::withMessages(['vale' => 'Este vale de entrada no está por recibir ('.mb_strtolower(self::ESTADOS[$v->estado] ?? $v->estado).').']);
            }
            self::exigirAlmacenero($v->almacen_id, $quien);
            InventarioFinal::exigirMovible($v->almacen_id);
            $propios = $v->items()->with(['salidaItem', 'responsable'])->lockForUpdate()->get()->keyBy('id');
            $errores = [];
            $datos = [];
            foreach (array_values($items) as $n => $it) {
                $it = is_array($it) ? $it : [];
                $ei = $propios->get((int) ($it['vale_entrada_item_id'] ?? 0));
                if (! $ei) {
                    $errores["items.$n.cantidad_recibida"] = 'Esa fila no es de este vale.';

                    continue;
                }
                if (isset($datos[$ei->id])) {
                    $errores["items.$n.cantidad_recibida"] = 'Esa fila está dos veces.';

                    continue;
                }
                $quienFila = "Ítem {$ei->item} · ".($ei->responsable?->esStaff() ? $ei->trabajador_nombre : $ei->trabajador_codigo);
                $c = $it['cantidad_recibida'] ?? null;
                if ($c === null || $c === '' || ! is_numeric($c) || (float) $c < 0 || round((float) $c, 3) != (float) $c) {
                    $errores["items.$n.cantidad_recibida"] = "$quienFila: escribe cuánto llegó (0 si no llegó nada).";

                    continue;
                }
                $c = (float) $c;
                if ($c > (float) $ei->cantidad + 1e-9) {
                    $errores["items.$n.cantidad_recibida"] = "$quienFila: devuelve ".TrasladoAlmacen::texto((float) $ei->cantidad).': no se recibe más.';

                    continue;
                }
                $estado = $condicion = $ubicacion = null;
                if ($c > 0) {
                    $estado = $it['estado_material'] ?? null;
                    $condicion = $it['condicion'] ?? null;
                    if (! array_key_exists((string) $estado, TrasladoAlmacenSalida::ESTADOS_MATERIAL)) {
                        $errores["items.$n.estado_material"] = "$quienFila: elige el estado de ingreso.";

                        continue;
                    }
                    if (! array_key_exists((string) $condicion, TrasladoAlmacenSalida::CONDICIONES)) {
                        $errores["items.$n.condicion"] = "$quienFila: elige si llegó operativo, inoperativo o malogrado.";

                        continue;
                    }
                    $ubicacion = MovimientoAlmacen::normalizarUbicacion(array_key_exists('ubicacion', $it) ? $it['ubicacion'] : $ei->salidaItem->ubicacion);
                    if ($ubicacion !== null && mb_strlen($ubicacion) > 50) {
                        $errores["items.$n.ubicacion"] = "$quienFila: la ubicación puede tener hasta 50 letras.";

                        continue;
                    }
                }
                $comentario = ValeSalida::mayus($it['comentario'] ?? null);
                if ($comentario !== null && mb_strlen($comentario) > 300) {
                    $errores["items.$n.comentario"] = "$quienFila: el comentario puede tener hasta 300 letras.";

                    continue;
                }
                if ($c < (float) $ei->cantidad - 1e-9 && $comentario === null) {
                    $errores["items.$n.comentario"] = "$quienFila: llegó menos de lo que se devuelve: escribe un comentario.";

                    continue;
                }
                $datos[$ei->id] = compact('c', 'estado', 'condicion', 'ubicacion', 'comentario');
            }
            if (! $errores && count($datos) !== $propios->count()) {
                $errores['items'] = 'Anota lo que llegó de cada fila del vale.';
            }
            if (! $errores && collect($datos)->sum('c') <= 0) {
                $errores['items'] = 'No llegó nada: si no se devolverá, rechaza el vale con un motivo.';
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            foreach ($propios as $ei) {
                $d = $datos[$ei->id];
                $ei->forceFill(['cantidad_recibida' => $d['c'], 'estado_material' => $d['estado'], 'condicion' => $d['condicion'],
                    'ubicacion' => $d['ubicacion'], 'comentario_almacen' => $d['comentario']])->save();
                if ($d['c'] <= 0) {
                    continue;
                }
                $si = $ei->salidaItem;
                $m = new MovimientoAlmacen;
                $m->forceFill([
                    'empresa_id' => $v->empresa_id,
                    'almacen_id' => $v->almacen_id,
                    'tipo' => MovimientoAlmacen::ENTRADA,
                    'origen' => MovimientoAlmacen::ORIGEN_VALE_ENTRADA,
                    'vale_entrada_item_id' => $ei->id,
                    'material_id' => $si->material_id,
                    'descripcion' => $si->descripcion,
                    'unidad_medida_id' => $si->unidad_medida_id,
                    'cantidad' => $d['c'],
                    'fecha' => $hoy,
                    'estado_material' => $d['estado'],
                    'ubicacion' => $d['ubicacion'],
                    'area_id' => $si->stock_area_id,
                    'codigo_inventario' => $si->codigo_inventario,
                    'empleado_id' => $quien->id,
                ])->save();
            }
            $v->forceFill(['estado' => self::RECIBIDO, 'recibido_por' => $quien->id, 'recibido_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                'recibido_en' => now(), 'fecha_devolucion' => $hoy, 'observaciones_almacen' => $observaciones])->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    /** El almacenero rechaza con motivo un vale de entrada por recibir (no llegó nada). */
    public function rechazarEnAlmacen(Empleado $quien, ?string $motivo): void
    {
        $motivo = self::motivo($motivo, 'rechazo');
        DB::transaction(function () use ($quien, $motivo) {
            $v = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            self::exigirAlmacenero($v->almacen_id, $quien);
            if ($v->estado !== self::POR_RECIBIR) {
                throw ValidationException::withMessages(['vale' => 'Solo se rechaza un vale de entrada por recibir.']);
            }
            $v->forceFill(['estado' => self::RECHAZADO, 'rechazado_por' => $quien->id, 'rechazado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                'rechazado_en' => now(), 'motivo_rechazo' => $motivo])->save();
            $this->setRawAttributes($v->getAttributes(), true);
        });
    }

    // ───────────────────────── Reposición ─────────────────────────

    /** Por qué no se puede reponer esa fila (null si se puede). */
    public static function motivoNoSeRepone(ValeEntradaItem $ei): ?string
    {
        $ei->loadMissing(['vale', 'salidaItem.vale', 'reposicion']);
        if ($ei->vale->estado !== self::RECIBIDO || ! $ei->volvioMalogrado()) {
            return 'Solo se repone lo que volvió malogrado o inoperativo.';
        }
        if ($ei->reposicion) {
            return 'Ya se repuso en el ítem '.$ei->reposicion->item.' del vale de salida.';
        }
        if (! in_array($ei->salidaItem->vale->estado, [ValeSalida::PARCIAL, ValeSalida::ATENDIDO], true)) {
            return 'El vale de salida está '.mb_strtolower(ValeSalida::ESTADOS[$ei->salidaItem->vale->estado] ?? '').': ya no se le agregan ítems.';
        }

        return null;
    }

    /**
     * Filas del stock con las que se puede reponer: el mismo material y
     * unidad, con otro código de inventario, del área del ítem original o
     * del inventario inicial, con lo
     * libre (operativo, no apartado) que alcanza para lo malogrado.
     */
    public static function filasParaReponer(ValeEntradaItem $ei): Collection
    {
        $si = $ei->salidaItem;
        $falta = (float) $ei->cantidad_recibida;

        return MovimientoAlmacen::stockPorUbicacion([$si->vale->almacen_id])
            ->filter(fn ($f) => (int) $f->unidad_medida_id === (int) $si->unidad_medida_id
                && ($si->material_id ? (int) $f->material_id === (int) $si->material_id : ($f->material_id === null && $f->descripcion === $si->descripcion))
                && ($f->area_id === null || (int) $f->area_id === (int) $si->stock_area_id)
                // Con OTRO código: el de la herramienta malograda no sirve para reponerla.
                && ($si->codigo_inventario === null || $f->codigo_inventario !== $si->codigo_inventario))
            ->map(function ($f) use ($si) {
                $clave = ValeSalida::claveDe((array) $f);

                return $clave + ['stock' => (float) $f->stock, 'libre' => ValeSalida::libre($si->vale->almacen_id, $clave)];
            })
            ->filter(fn ($f) => $f['libre'] + 1e-9 >= $falta)->values();
    }

    /**
     * REPOSICIÓN: el almacenero agrega en el mismo vale de salida otra
     * herramienta (de la fila $clave del stock) para el mismo trabajador,
     * por lo que volvió malogrado. El vale de salida vuelve a «entregado en
     * parte» hasta que se entregue.
     */
    public static function reponer(Empleado $quien, ValeEntradaItem $ei, array $clave): ValeSalidaItem
    {
        return DB::transaction(function () use ($quien, $ei, $clave) {
            $ei = ValeEntradaItem::whereKey($ei->id)->lockForUpdate()->firstOrFail();
            $salida = ValeSalida::whereKey($ei->salidaItem->vale_salida_id)->lockForUpdate()->firstOrFail();
            self::exigirAlmacenero($salida->almacen_id, $quien);
            if ($m = self::motivoNoSeRepone($ei)) {
                throw ValidationException::withMessages(['vale' => $m]);
            }
            $clave = ValeSalida::claveDe($clave);
            $fila = self::filasParaReponer($ei)->first(fn ($f) => ValeSalida::claveDe($f) === $clave);
            if (! $fila) {
                throw ValidationException::withMessages(['fila' => 'Elige una fila del stock de este material con lo suficiente operativo (y que no esté apartado).']);
            }
            $si = $ei->salidaItem;
            $cantidad = (float) $ei->cantidad_recibida;
            $nuevo = new ValeSalidaItem;
            $nuevo->forceFill([
                'vale_salida_id' => $salida->id,
                'item' => ((int) $salida->items()->max('item')) + 1,
                'material_id' => $si->material_id,
                'descripcion' => $si->descripcion,
                'unidad_medida_id' => $si->unidad_medida_id,
                'stock_area_id' => $clave['area_id'],
                'ubicacion' => $clave['ubicacion'],
                'codigo_inventario' => $clave['codigo_inventario'],
                'requerimiento_item_id' => $clave['area_id'] === null ? null : $si->requerimiento_item_id,
                'presupuesto_partida_id' => $si->presupuesto_partida_id,
                'partida_item' => $si->partida_item,
                'partida_descripcion' => $si->partida_descripcion,
                'centro_costo' => $si->centro_costo,
                'partida_pedida' => $si->partida_pedida,
                'motivo_partida' => $si->motivo_partida,
                'cantidad' => $cantidad,
                'cantidad_entregada' => 0,
                'observaciones' => 'REPOSICIÓN: VALE DE ENTRADA N.° '.$ei->vale->numero.' (ÍTEM '.$ei->item.', VOLVIÓ '.mb_strtoupper(TrasladoAlmacenSalida::CONDICIONES[$ei->condicion] ?? $ei->condicion).')',
                'reposicion_de_id' => $ei->id,
            ])->save();
            $resp = ValeSalidaResponsable::findOrFail($ei->vale_salida_responsable_id);
            $r = new ValeSalidaResponsable;
            $r->forceFill(['vale_salida_item_id' => $nuevo->id, 'trabajador_id' => $resp->trabajador_id, 'empleado_id' => $resp->empleado_id, 'trabajador_codigo' => $resp->trabajador_codigo,
                'trabajador_nombre' => $resp->trabajador_nombre, 'cantidad' => $cantidad, 'cantidad_entregada' => 0])->save();
            $salida->forceFill(['estado' => ValeSalida::PARCIAL])->save();

            return $nuevo;
        });
    }

    private static function motivo(?string $motivo, string $de = 'anulación'): string
    {
        $motivo = ValeSalida::mayus($motivo);
        if ($motivo === null || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => "Escribe el motivo del $de (hasta 300 letras)."]);
        }

        return $motivo;
    }
}
