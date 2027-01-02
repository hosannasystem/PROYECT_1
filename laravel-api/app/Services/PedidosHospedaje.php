<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\FaseProyecto;
use App\Models\PedidoHospedaje;
use App\Models\PedidoHospedajeHabitacion;
use App\Models\PedidoHospedajePersona;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\ResponsableHospedaje;
use App\Models\RubroProveedor;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Pedido de hospedaje». Lo hace la persona que designa el gerente
 * («Responsable de hospedaje», una por obra): cuántas habitaciones de cada
 * tipo, de qué noche a qué noche, y quién duerme en ellas (los nombres se
 * pueden completar después). Una persona no está en dos pedidos la misma
 * noche. Se cobra por noche y por habitación, así que cuando sus primeras
 * noches ya pasaron no se cambian ni las habitaciones ni el hotel.
 * Además lo ven el residente y el administrador de esa obra, el
 * administrador corporativo y el gerente.
 */
class PedidosHospedaje
{
    public const POR_PAGINA = 50;

    /** Un pedido abarca hasta un mes. */
    public const MAX_NOCHES = 31;

    /** Se pide o se corrige hasta estos días después. */
    public const DIAS_ATRAS = 7;

    // ───────────────────────── Quién ─────────────────────────

    /** Las obras donde está designado para pedir. */
    public static function lugares(CuentaEmpleado $c): Collection
    {
        return ResponsableHospedaje::where('empresa_id', $c->empresa_id)->whereHas('empleado', fn ($q) => $q->where('cuenta_empleado_id', $c->id)->where('activo', true))
            ->with(['empleado.area:id,nombre', 'proyecto'])->orderBy('proyecto_id')->get();
    }

    /** Las obras de las que ve los pedidos: null = todas. */
    private static function obras(User|CuentaEmpleado $u): ?Collection
    {
        return PedidosAlimentacion::obrasQueSupervisa($u)?->merge(self::lugares($u)->pluck('proyecto_id'))->unique()->values();
    }

    public static function veAlgo(CuentaEmpleado $c): bool
    {
        return ($obras = self::obras($c)) === null || $obras->isNotEmpty();
    }

    private static function visibles(User|CuentaEmpleado $u): Builder
    {
        $obras = self::obras($u);

        return PedidoHospedaje::where('pedidos_hospedaje.empresa_id', $u->empresa_id)->when($obras !== null, fn ($q) => $q->whereIn('pedidos_hospedaje.proyecto_id', $obras));
    }

    /** El primer día que todavía se puede pedir o corregir. */
    public static function limite(): string
    {
        return Carbon::parse(PedidosAlimentacion::hoy())->subDays(self::DIAS_ATRAS)->toDateString();
    }

    // ───────────────────────── Ver ─────────────────────────

    /** Para el formulario. */
    public static function opciones(CuentaEmpleado $c): array
    {
        $lugares = self::lugares($c);

        return ['lugares' => $lugares->map(fn ($l) => ['proyecto_id' => $l->proyecto_id, 'proyecto' => "{$l->proyecto->codigo} — {$l->proyecto->nombre}", 'personas' => self::personal($l->proyecto)->values()])->values(),
            'proveedores' => Proveedor::where('empresa_id', $c->empresa_id)->where('estado', 'aprobado')->deRubro(RubroProveedor::HOSPEDAJE)->orderBy('razon_social')->get(['id', 'codigo', 'ruc', 'razon_social'])->makeHidden(['password']),
            'fases' => FaseProyecto::where('empresa_id', $c->empresa_id)->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'requerimientos' => self::requerimientos($c->empresa_id)->whereIn('proyecto_id', $lugares->pluck('proyecto_id'))->orderByDesc('id')->limit(200)->get()->map(fn (Requerimiento $r) => ['id' => $r->id, 'proyecto_id' => $r->proyecto_id, 'numero' => $r->numero])->values()];
    }

    /**
     * El personal activo de la obra, por clave («t5», «e7»): sus trabajadores y
     * sus empleados; en un adicional, también los de su proyecto principal.
     * Quien está en las dos listas con el mismo DNI sale una vez.
     */
    private static function personal(Proyecto $p): Collection
    {
        $t = Trabajador::where('proyecto_id', Trabajador::proyectoDeLista($p)->id)->where('activo', true)->get()
            ->map(fn (Trabajador $x) => ['clave' => "t{$x->id}", 'trabajador_id' => $x->id, 'empleado_id' => null, 'nombre' => mb_strtoupper($x->nombre_completo), 'dni' => $x->dni, 'cargo' => $x->cargo]);
        $e = Empleado::whereIn('proyecto_id', array_filter([$p->id, $p->proyecto_padre_id]))->where('activo', true)->with('area:id,nombre')->orderByRaw('proyecto_id = ? desc', [$p->id])->get()->unique('dni')
            ->reject(fn (Empleado $x) => $t->contains('dni', $x->dni))
            ->map(fn (Empleado $x) => ['clave' => "e{$x->id}", 'trabajador_id' => null, 'empleado_id' => $x->id, 'nombre' => mb_strtoupper($x->nombre_completo), 'dni' => $x->dni, 'cargo' => mb_strtoupper($x->area?->nombre ?? '')]);

        return $t->toBase()->concat($e->toBase())->sortBy('nombre')->keyBy('clave');
    }

    /** Los requerimientos de hospedaje que siguen vigentes. */
    private static function requerimientos(int $empresaId): Builder
    {
        return Requerimiento::where('empresa_id', $empresaId)->whereNotIn('estado', ['rechazado', 'anulado'])->whereHas('tipoRequerimiento', fn ($q) => $q->where('nombre', 'ilike', '%HOSPED%'));
    }

    /** @param array{buscar: ?string, proyecto_id: ?int, desde: ?string, hasta: ?string, sin_conformidad: bool, anulados: bool} $f */
    public static function lista(User|CuentaEmpleado $u, array $f, int $pagina): array
    {
        $base = fn () => self::visibles($u)->when($f['anulados'], fn ($q) => $q->whereNotNull('anulado_en'), fn ($q) => $q->whereNull('anulado_en'))
            ->when($f['proyecto_id'], fn ($q, $id) => $q->where('pedidos_hospedaje.proyecto_id', $id))
            ->when($f['sin_conformidad'], ConformidadHospedaje::atrasada(...))
            // Los que tocan esas fechas.
            ->when($f['desde'], fn ($q, $d) => $q->where('hasta', '>=', $d))->when($f['hasta'], fn ($q, $d) => $q->where('desde', '<=', $d))
            ->when($f['buscar'], fn ($q, $t) => $q->where(fn ($q) => $q->whereRaw("concat_ws(' | ', 'H-' || lpad(correlativo::text, 4, '0') || '-' || anio, solicitante_nombre, area_nombre) ilike ?", [$t = '%'.addcslashes($t, '%_\\').'%'])
                ->orWhereHas('proveedor', fn ($q) => $q->where('razon_social', 'ilike', $t)->orWhere('ruc', 'ilike', $t))
                ->orWhereHas('personas', fn ($q) => $q->where('nombre', 'ilike', $t)->orWhere('dni', 'ilike', $t))));
        $total = $base()->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));
        $mios = $u instanceof CuentaEmpleado ? self::lugares($u) : collect();
        $filas = $base()->with(['habitaciones', 'personas', 'cuartos', 'nochesConformes', 'proyecto', 'proveedor:id,codigo,ruc,razon_social', 'fase:id,codigo,nombre', 'requerimiento'])->orderByDesc('desde')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get();
        $repetidas = CuadroHabitaciones::repetidas($filas);

        return ['data' => $filas->map(fn ($p) => self::fila($p, $mios) + ['cuadro' => CuadroHabitaciones::datos($p, $repetidas[$p->id] ?? []), 'conformidad' => ConformidadHospedaje::datos($p)])->values(),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'hoy' => PedidosAlimentacion::hoy(), 'limite' => self::limite(), 'max_noches' => self::MAX_NOCHES, 'pide' => $mios->isNotEmpty(),
            'tipos' => self::tipos(),
            'proyectos' => Proyecto::whereIn('id', self::visibles($u)->distinct()->pluck('proyecto_id'))->orderBy('codigo')->get(['id', 'codigo', 'nombre'])];
    }

    public static function tipos(): Collection
    {
        return collect(PedidoHospedaje::TIPOS)->map(fn ($t, $k) => ['tipo' => $k, 'nombre' => $t[0], 'personas' => $t[1]])->values();
    }

    public static function uno(User|CuentaEmpleado $u, int $id): PedidoHospedaje
    {
        return self::visibles($u)->find($id) ?? abort(404, 'Ese pedido no existe o no es de tu obra.');
    }

    private static function fila(PedidoHospedaje $p, Collection $mios): array
    {
        $suyo = $p->anulado_en === null && $mios->contains('proyecto_id', $p->proyecto_id);

        return ['id' => $p->id, 'numero' => $p->numero, 'proyecto_id' => $p->proyecto_id, 'proyecto' => $p->proyecto->codigo, 'proyecto_nombre' => $p->proyecto->nombre, 'area' => $p->area_nombre, 'solicitante' => $p->solicitante_nombre,
            'proveedor_id' => $p->proveedor_id, 'proveedor' => $p->proveedor->razon_social, 'ruc' => $p->proveedor->ruc, 'requerimiento_id' => $p->requerimiento_id, 'requerimiento' => $p->requerimiento?->numero, 'fase_proyecto_id' => $p->fase_proyecto_id, 'fase' => $p->fase->codigo, 'fase_nombre' => $p->fase->nombre,
            'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString(), 'noches' => $p->noches, 'semana' => $p->semana, 'mes' => $p->mes, 'hora_salida' => self::hora($p->hora_salida), 'hora_entrada' => self::hora($p->hora_entrada), 'condiciones' => $p->condiciones,
            'habitaciones' => self::habitaciones($p), 'anulado_motivo' => $p->anulado_motivo, 'anulado_nombre' => $p->anulado_nombre,
            'da_conformidad' => $suyo, 'modifica' => $suyo && $p->hasta->toDateString() >= self::limite(), 'anula' => $suyo];
    }

    /** Lo pedido de cada tipo, en el orden del modelo, con quién duerme. */
    public static function habitaciones(PedidoHospedaje $p): array
    {
        return collect(PedidoHospedaje::TIPOS)->map(fn ($t, $k) => ['tipo' => $k, 'nombre' => $t[0], 'cantidad' => (int) $p->habitaciones->firstWhere('tipo', $k)?->cantidad,
            'personas' => $p->personas->where('tipo', $k)->map(fn ($x) => ['clave' => $x->clave, 'nombre' => $x->nombre, 'dni' => $x->dni, 'cuarto_id' => $x->cuarto_id])->values()])->filter(fn ($h) => $h['cantidad'] > 0)->values()->all();
    }

    public static function hora(?string $h): ?string
    {
        return $h === null ? null : substr($h, 0, 5);
    }

    // ───────────────────────── Pedir ─────────────────────────

    /** @param array $d lo ya validado por el controlador; «habitaciones»: [{ tipo, cantidad, personas: [clave] }] */
    public static function guardar(CuentaEmpleado $c, ?int $id, array $d): PedidoHospedaje
    {
        return DB::transaction(function () use ($c, $id, $d) {
            $p = $id === null ? new PedidoHospedaje : self::suyo($c, $id);
            $lugar = $id === null ? self::lugares($c)->firstWhere('proyecto_id', $d['proyecto_id'] ?? null) ?? self::error('proyecto_id', 'Elige la obra.') : self::lugarDe($c, $p);
            $quien = $lugar->empleado;
            $nombre = mb_strtoupper($quien->nombre_completo);
            // Los pedidos de una obra se guardan de a uno: así el número y las personas repetidas no se cruzan.
            Proyecto::whereKey($lugar->proyecto_id)->lockForUpdate()->first();
            $pedidas = array_filter(array_column($d['habitaciones'], 'cantidad', 'tipo'));
            $pedidas !== [] || self::error('habitaciones', 'Escribe cuántas habitaciones pides.');
            [$desde, $hasta] = [$d['desde'], $d['hasta']];
            if (Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) >= self::MAX_NOCHES) {
                self::error('hasta', 'Un pedido va hasta '.self::MAX_NOCHES.' noches.');
            }
            self::respetarLoPasado($p, $desde, $hasta, (int) $d['proveedor_id'], $pedidas);
            ConformidadHospedaje::respetar($p, $desde, $hasta, (int) $d['proveedor_id'], $pedidas);

            $personas = self::personas($p, $lugar->proyecto, $d['habitaciones']);
            self::sinRepetir($c->empresa_id, $p, $desde, $hasta, $personas);

            $empresa = $c->empresa_id;
            $prov = Proveedor::where('empresa_id', $empresa)->find($d['proveedor_id']);
            if ($prov === null || ($prov->estado !== 'aprobado' && $prov->id !== $p->proveedor_id)) {
                self::error('proveedor_id', 'Elige un proveedor aprobado.');
            }
            if ($prov->id !== $p->proveedor_id && ! $prov->rubros()->where('clave', RubroProveedor::HOSPEDAJE)->exists()) {
                self::error('proveedor_id', "{$prov->razon_social} no es proveedor de hospedaje. Logística lo marca en «Relación de proveedores».");
            }
            $fase = FaseProyecto::where('empresa_id', $empresa)->find($d['fase_proyecto_id']);
            if ($fase === null || (! $fase->activo && $fase->id !== $p->fase_proyecto_id)) {
                self::error('fase_proyecto_id', 'Elige la fase.');
            }
            if ($d['requerimiento_id'] !== null && $d['requerimiento_id'] !== $p->requerimiento_id && ! self::requerimientos($empresa)->where('proyecto_id', $lugar->proyecto_id)->whereKey($d['requerimiento_id'])->exists()) {
                self::error('requerimiento_id', 'Ese requerimiento de hospedaje no es de esta obra.');
            }

            $nuevo = array_intersect_key($d, array_flip(['proveedor_id', 'fase_proyecto_id', 'requerimiento_id', 'desde', 'hasta', 'hora_salida', 'hora_entrada', 'condiciones']));
            if ($p->exists) {
                $nuevo['actualizado_nombre'] = $nombre;
            } else {
                $anio = (int) substr(PedidosAlimentacion::hoy(), 0, 4);
                $nuevo += ['empresa_id' => $empresa, 'proyecto_id' => $lugar->proyecto_id, 'area_id' => $quien->area_id, 'empleado_id' => $quien->id, 'solicitante_nombre' => $nombre, 'area_nombre' => mb_strtoupper($quien->area->nombre),
                    'anio' => $anio, 'correlativo' => 1 + (int) PedidoHospedaje::where('proyecto_id', $lugar->proyecto_id)->where('anio', $anio)->max('correlativo')];
            }
            // Quien sigue en el mismo tipo conserva la habitación que le dio el hotel; otro hotel empieza de cero.
            if ($p->exists && $p->proveedor_id !== (int) $d['proveedor_id']) {
                $p->cuartos()->delete();
                $nuevo['cuadro_en'] = null;
            }
            $tenian = $p->exists ? $p->personas()->whereNotNull('cuarto_id')->get()->mapWithKeys(fn ($x) => ["{$x->tipo}|{$x->clave}" => $x->cuarto_id])->all() : [];
            $p->forceFill($nuevo)->save();
            $p->personas()->delete();
            $p->habitaciones()->whereNotIn('tipo', array_keys($pedidas))->delete();
            PedidoHospedajeHabitacion::upsert(array_map(fn ($t) => ['pedido_hospedaje_id' => $p->id, 'tipo' => $t, 'cantidad' => $pedidas[$t]], array_keys($pedidas)), ['pedido_hospedaje_id', 'tipo'], ['cantidad']);
            $cuarto = fn ($x) => $tenian[$x['tipo'].'|'.($x['trabajador_id'] !== null ? "t{$x['trabajador_id']}" : "e{$x['empleado_id']}")] ?? null;
            $quedan = CuadroHabitaciones::alCambiarPedido($p, $pedidas, array_filter(array_map($cuarto, $personas)));
            PedidoHospedajePersona::insert(array_map(fn ($x) => ['pedido_hospedaje_id' => $p->id, 'cuarto_id' => isset($quedan[$cuarto($x) ?? 0]) ? $cuarto($x) : null] + $x, $personas));

            return $p;
        });
    }

    public static function anular(CuentaEmpleado $c, int $id, string $motivo): void
    {
        DB::transaction(function () use ($c, $id, $motivo) {
            $p = self::suyo($c, $id);
            abort_if($p->nochesConformes()->exists(), 409, 'Ese pedido ya tiene conformidad. Quítala primero para anularlo.');
            $p->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => mb_strtoupper(self::lugarDe($c, $p)->empleado->nombre_completo)])->save();
        });
    }

    /** Lo que ya pasó del límite queda como estaba. */
    private static function respetarLoPasado(PedidoHospedaje $p, string $desde, string $hasta, int $proveedorId, array $pedidas): void
    {
        $limite = self::limite();
        $dias = self::DIAS_ATRAS;
        if (! $p->exists || $p->desde->toDateString() >= $limite) {
            $desde >= $limite || self::error('desde', 'El '.Carbon::parse($desde)->format('d/m/Y')." ya pasó: se pide o se corrige hasta $dias días después.");

            return;
        }
        abort_if($p->hasta->toDateString() < $limite, 409, "Ese pedido ya pasó: se corrige hasta $dias días después.");
        $desde === $p->desde->toDateString() || self::error('desde', 'Las primeras noches ya pasaron: el primer día no se cambia.');
        $hasta >= $limite || self::error('hasta', 'Puedes terminarlo desde el '.Carbon::parse($limite)->format('d/m/Y').' en adelante: las noches anteriores ya pasaron.');
        $proveedorId === $p->proveedor_id || self::error('proveedor_id', 'Las primeras noches ya pasaron: no se cambia de proveedor. Termina este pedido antes y haz otro.');
        $antes = $p->habitaciones()->pluck('cantidad', 'tipo')->all();
        ksort($antes);
        ksort($pedidas);
        $antes === $pedidas || self::error('habitaciones', 'Las primeras noches ya pasaron: las habitaciones no se cambian. Termina este pedido antes y haz otro con las nuevas.');
    }

    /** Quién duerme en cada tipo, revisado, listo para guardar. */
    private static function personas(PedidoHospedaje $p, Proyecto $obra, array $habitaciones): array
    {
        $personal = self::personal($obra);
        // Quien ya estaba sigue valiendo aunque haya salido de la obra.
        $antes = $p->exists ? $p->personas()->get()->keyBy('clave') : collect();
        $filas = [];
        $vistos = [];
        foreach ($habitaciones as $h) {
            [$texto, $entran] = PedidoHospedaje::TIPOS[$h['tipo']];
            if (count($h['personas']) > $max = $h['cantidad'] * $entran) {
                self::error('habitaciones', "En las habitaciones de tipo $texto entran hasta $max ".($max === 1 ? 'persona' : 'personas').' y elegiste '.count($h['personas']).'.');
            }
            foreach ($h['personas'] as $clave) {
                $x = $personal[$clave] ?? $antes[$clave] ?? self::error('habitaciones', 'Elige a personal activo de la obra.');
                $igual = $x['dni'] ?: $clave;
                isset($vistos[$igual]) && self::error('habitaciones', "{$x['nombre']} está dos veces en el pedido.");
                $vistos[$igual] = true;
                $filas[] = ['tipo' => $h['tipo'], 'trabajador_id' => $x['trabajador_id'], 'empleado_id' => $x['empleado_id'], 'nombre' => $x['nombre'], 'dni' => $x['dni'] ?: null];
            }
        }

        return $filas;
    }

    /** Nadie duerme en dos pedidos la misma noche, tampoco en otra obra de la empresa. */
    private static function sinRepetir(int $empresaId, PedidoHospedaje $p, string $desde, string $hasta, array $personas): void
    {
        if ($personas === []) {
            return;
        }
        $de = fn (string $campo) => array_values(array_filter(array_column($personas, $campo)));
        $otra = PedidoHospedajePersona::query()->join('pedidos_hospedaje as p', 'p.id', '=', 'pedido_hospedaje_id')->join('proyectos as o', 'o.id', '=', 'p.proyecto_id')
            ->where('p.empresa_id', $empresaId)->whereNull('p.anulado_en')->when($p->exists, fn ($q) => $q->where('p.id', '<>', $p->id))->where('p.desde', '<=', $hasta)->where('p.hasta', '>=', $desde)
            ->where(fn ($q) => $q->whereIn('pedido_hospedaje_personas.trabajador_id', $de('trabajador_id'))->orWhereIn('pedido_hospedaje_personas.empleado_id', $de('empleado_id'))->orWhereIn('pedido_hospedaje_personas.dni', $de('dni')))
            ->orderBy('p.desde')->first(['pedido_hospedaje_personas.nombre', 'p.anio', 'p.correlativo', 'p.desde', 'p.hasta', 'o.codigo']);
        if ($otra !== null) {
            $numero = (new PedidoHospedaje)->forceFill(['anio' => $otra->anio, 'correlativo' => $otra->correlativo])->numero;
            self::error('habitaciones', "{$otra->nombre} ya tiene habitación en el pedido $numero de {$otra->codigo}, del ".Carbon::parse($otra->desde)->format('d/m/Y').' al '.Carbon::parse($otra->hasta)->format('d/m/Y').'.');
        }
    }

    public static function suyo(CuentaEmpleado $c, int $id): PedidoHospedaje
    {
        $p = PedidoHospedaje::lockForUpdate()->find(self::uno($c, $id)->id);
        self::lugarDe($c, $p);
        abort_if($p->anulado_en !== null, 409, 'Ese pedido está anulado.');

        return $p;
    }

    public static function lugarDe(CuentaEmpleado $c, PedidoHospedaje $p): ResponsableHospedaje
    {
        return self::lugares($c)->firstWhere('proyecto_id', $p->proyecto_id) ?? abort(403, 'Solo el responsable de hospedaje de la obra cambia el pedido.');
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
