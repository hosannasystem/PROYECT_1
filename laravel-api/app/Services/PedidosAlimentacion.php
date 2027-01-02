<?php

namespace App\Services;

use App\Models\AlimentacionFlujo;
use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\FaseProyecto;
use App\Models\PedidoAlimentacion;
use App\Models\PedidoAlimentacionDia;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\ResponsableAlimentacion;
use App\Models\RubroProveedor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Pedido de alimentación». Lo hace, para todo el personal de la obra, la
 * persona que designa el gerente («Responsable de alimentación», una por
 * obra). Una obra no pide dos veces la misma comida del mismo día: se
 * corrige el pedido que ya se hizo, también si era del responsable anterior.
 * Además lo ven quien aprueba su rol de alimentación, el residente y el administrador de esa obra, el
 * administrador corporativo y el gerente.
 */
class PedidosAlimentacion
{
    public const POR_PAGINA = 50;

    /** Un pedido abarca hasta un mes. */
    public const MAX_DIAS = 31;

    /** Se pide o se corrige hasta estos días después. */
    public const DIAS_ATRAS = 7;

    public static function hoy(): string
    {
        return now(Requerimiento::ZONA)->toDateString();
    }

    /** El primer día que todavía se puede pedir o corregir. */
    public static function limite(): string
    {
        return Carbon::parse(self::hoy())->subDays(self::DIAS_ATRAS)->toDateString();
    }

    // ───────────────────────── Quién ─────────────────────────

    /** Las obras donde está designado para pedir. */
    public static function lugares(CuentaEmpleado $c): Collection
    {
        return ResponsableAlimentacion::where('empresa_id', $c->empresa_id)->whereHas('empleado', fn ($q) => $q->where('cuenta_empleado_id', $c->id)->where('activo', true))
            ->with(['empleado.area:id,nombre', 'proyecto:id,codigo,nombre'])->orderBy('proyecto_id')->get();
    }

    /** Las obras de las que ve los pedidos: null = todas. */
    private static function obras(User|CuentaEmpleado $u): ?Collection
    {
        return self::obrasQueSupervisa($u)?->merge(self::lugares($u)->pluck('proyecto_id'))->merge(RolComidas::obrasQueAprueba($u))->unique()->values();
    }

    /** Las obras cuyos pedidos (de alimentación y de hospedaje) ve por su cargo: null = todas. */
    public static function obrasQueSupervisa(User|CuentaEmpleado $u): ?Collection
    {
        if ($u instanceof User || AprobacionPrecios::administradoresCorporativos($u->empresa_id)->where('cuenta_empleado_id', $u->id)->exists()) {
            return null;
        }
        $suyas = AprobacionOrdenes::administradoresDeObra($u->empresa_id)->where('cuenta_empleado_id', $u->id)->pluck('proyecto_id')
            ->merge($u->empleadosActivos()->whereNotNull('proyecto_id')->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', AlcanceStock::AREA_RESIDENTE))->pluck('proyecto_id'));

        // El residente y el administrador ven también los adicionales de su obra.
        return $suyas->merge(Proyecto::whereIn('proyecto_padre_id', $suyas)->pluck('id'))->unique()->values();
    }

    public static function veAlgo(CuentaEmpleado $c): bool
    {
        return ($obras = self::obras($c)) === null || $obras->isNotEmpty();
    }

    private static function visibles(User|CuentaEmpleado $u): Builder
    {
        $obras = self::obras($u);

        return PedidoAlimentacion::where('pedidos_alimentacion.empresa_id', $u->empresa_id)->when($obras !== null, fn ($q) => $q->whereIn('pedidos_alimentacion.proyecto_id', $obras));
    }

    // ───────────────────────── Ver ─────────────────────────

    /** Para el formulario. */
    public static function opciones(CuentaEmpleado $c): array
    {
        $lugares = self::lugares($c);

        return ['lugares' => $lugares->map(fn ($l) => ['proyecto_id' => $l->proyecto_id, 'proyecto' => "{$l->proyecto->codigo} — {$l->proyecto->nombre}"])->values(),
            'proveedores' => Proveedor::where('empresa_id', $c->empresa_id)->where('estado', 'aprobado')->deRubro(RubroProveedor::ALIMENTACION)->orderBy('razon_social')->get(['id', 'codigo', 'ruc', 'razon_social'])->makeHidden(['password']),
            'fases' => FaseProyecto::where('empresa_id', $c->empresa_id)->where('activo', true)->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'requerimientos' => self::requerimientos($c->empresa_id)->whereIn('proyecto_id', $lugares->pluck('proyecto_id'))->orderByDesc('id')->limit(200)->get()->map(fn (Requerimiento $r) => ['id' => $r->id, 'proyecto_id' => $r->proyecto_id, 'numero' => $r->numero])->values()];
    }

    /** Los requerimientos de alimentación que siguen vigentes. */
    private static function requerimientos(int $empresaId): Builder
    {
        return Requerimiento::where('empresa_id', $empresaId)->whereNotIn('estado', ['rechazado', 'anulado'])->whereHas('tipoRequerimiento', fn ($q) => $q->where('nombre', 'ilike', '%ALIMENT%'));
    }

    /** @param array{buscar: ?string, proyecto_id: ?int, desde: ?string, hasta: ?string, rol: ?string, sin_conformidad: bool, anulados: bool} $f */
    public static function lista(User|CuentaEmpleado $u, array $f, int $pagina): array
    {
        $base = fn () => self::visibles($u)->when($f['anulados'], fn ($q) => $q->whereNotNull('anulado_en'), fn ($q) => $q->whereNull('anulado_en'))
            ->when($f['proyecto_id'], fn ($q, $id) => $q->where('pedidos_alimentacion.proyecto_id', $id))
            ->when($f['rol'], fn ($q, $r) => $q->where('rol_estado', $r))
            ->when($f['sin_conformidad'], fn ($q) => $q->whereHas('dias', ConformidadComidas::atrasada(...)))
            // Los que tocan esas fechas.
            ->when($f['desde'], fn ($q, $d) => $q->where('hasta', '>=', $d))->when($f['hasta'], fn ($q, $d) => $q->where('desde', '<=', $d))
            ->when($f['buscar'], fn ($q, $t) => $q->where(fn ($q) => $q->whereRaw("concat_ws(' | ', 'A-' || lpad(correlativo::text, 4, '0') || '-' || anio, solicitante_nombre, area_nombre) ilike ?", [$t = '%'.addcslashes($t, '%_\\').'%'])
                ->orWhereHas('proveedor', fn ($q) => $q->where('razon_social', 'ilike', $t)->orWhere('ruc', 'ilike', $t))));
        $total = $base()->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));
        $mios = $u instanceof CuentaEmpleado ? self::lugares($u) : collect();
        $filas = $base()->with(['dias', 'proyecto', 'proveedor:id,codigo,ruc,razon_social', 'fase:id,codigo,nombre', 'requerimiento'])->orderByDesc('desde')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get();
        $aprueban = $filas->pluck('proyecto')->unique('id')->mapWithKeys(fn ($o) => [$o->id => AlimentacionFlujo::apruebanRol($o)]);

        return ['data' => $filas->map(fn ($p) => self::fila($p, $mios) + ['rol' => RolComidas::datos($p, $u, $aprueban[$p->proyecto_id]), 'conformidad' => ConformidadComidas::datos($p)])->values(),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'hoy' => self::hoy(), 'limite' => self::limite(), 'max_dias' => self::MAX_DIAS, 'pide' => $mios->isNotEmpty(),
            'proyectos' => Proyecto::whereIn('id', self::visibles($u)->distinct()->pluck('proyecto_id'))->orderBy('codigo')->get(['id', 'codigo', 'nombre'])];
    }

    public static function uno(User|CuentaEmpleado $u, int $id): PedidoAlimentacion
    {
        return self::visibles($u)->find($id) ?? abort(404, 'Ese pedido no existe o no es de tu obra.');
    }

    private static function fila(PedidoAlimentacion $p, Collection $mios): array
    {
        $suyo = $p->anulado_en === null && $mios->contains('proyecto_id', $p->proyecto_id);

        return ['id' => $p->id, 'numero' => $p->numero, 'creado' => $p->created_at->copy()->setTimezone(Requerimiento::ZONA)->format('Y-m-d'), 'proyecto_id' => $p->proyecto_id, 'proyecto' => $p->proyecto->codigo, 'proyecto_nombre' => $p->proyecto->nombre, 'area' => $p->area_nombre, 'solicitante' => $p->solicitante_nombre, 'actualizado' => $p->actualizado_nombre,
            'proveedor_id' => $p->proveedor_id, 'proveedor' => $p->proveedor->razon_social, 'ruc' => $p->proveedor->ruc, 'proveedor_codigo' => $p->proveedor->codigo, 'requerimiento_id' => $p->requerimiento_id, 'requerimiento' => $p->requerimiento?->numero, 'fase_proyecto_id' => $p->fase_proyecto_id, 'fase' => $p->fase->codigo, 'fase_nombre' => $p->fase->nombre,
            'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString(), 'semana' => $p->semana, 'mes' => $p->mes, 'observaciones' => ['desayuno' => $p->obs_desayuno, 'almuerzo' => $p->obs_almuerzo, 'cena' => $p->obs_cena],
            'totales' => self::totales($p), 'dias' => self::porDia($p), 'anulado_motivo' => $p->anulado_motivo, 'anulado_nombre' => $p->anulado_nombre,
            'da_conformidad' => $suyo, 'modifica' => $suyo && $p->hasta->toDateString() >= self::limite(), 'anula' => $suyo];
    }

    /** comida => platos de todo el pedido */
    public static function totales(PedidoAlimentacion $p): array
    {
        return array_map(fn ($c) => (int) $p->dias->where('comida', $c)->sum('cantidad'), array_combine($k = array_keys(PedidoAlimentacion::COMIDAS), $k));
    }

    /** Todos los días del periodo, también los que no llevan platos. */
    public static function porDia(PedidoAlimentacion $p): array
    {
        $hay = $p->dias->groupBy(fn ($d) => $d->fecha->toDateString());

        return collect($p->desde->daysUntil($p->hasta))->map(fn ($d) => ['fecha' => $f = $d->toDateString()] + array_map(fn ($c) => (int) ($hay[$f] ?? collect())->firstWhere('comida', $c)?->cantidad, array_combine($k = array_keys(PedidoAlimentacion::COMIDAS), $k)))->values()->all();
    }

    // ───────────────────────── Pedir ─────────────────────────

    /** @param array $d lo ya validado por el controlador; «dias»: [{ fecha, desayuno, almuerzo, cena }] */
    public static function guardar(CuentaEmpleado $c, ?int $id, array $d): PedidoAlimentacion
    {
        return DB::transaction(function () use ($c, $id, $d) {
            $p = $id === null ? new PedidoAlimentacion : self::suyo($c, $id);
            $lugar = $id === null ? self::lugares($c)->firstWhere('proyecto_id', $d['proyecto_id'] ?? null) ?? self::error('proyecto_id', 'Elige la obra.') : self::lugarDe($c, $p);
            $quien = $lugar->empleado;
            $nombre = mb_strtoupper($quien->nombre_completo);
            // Los pedidos de una obra se guardan de a uno: así el número y las comidas repetidas no se cruzan.
            Proyecto::whereKey($lugar->proyecto_id)->lockForUpdate()->first();
            $limite = self::limite();
            $antes = $p->exists ? self::platos(self::porDia($p->load('dias'))) : [];
            if ($p->exists && $p->hasta->toDateString() < $limite) {
                abort(409, 'Ese pedido ya pasó: se corrige hasta '.self::DIAS_ATRAS.' días después.');
            }
            [$desde, $hasta] = [$d['desde'], $d['hasta']];
            if (Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) >= self::MAX_DIAS) {
                self::error('hasta', 'Un pedido va hasta '.self::MAX_DIAS.' días.');
            }
            $platos = self::platos($d['dias']);
            foreach ($platos as $clave => $n) {
                $fecha = explode('|', $clave)[0];
                if ($fecha < $desde || $fecha > $hasta) {
                    self::error('dias', 'Hay platos en un día que no es del periodo: '.self::dia($fecha).'.');
                }
            }
            // Lo que ya pasó del límite queda como estaba.
            foreach ($platos + $antes as $clave => $n) {
                $fecha = explode('|', $clave)[0];
                if ($fecha < $limite && ($platos[$clave] ?? 0) !== ($antes[$clave] ?? 0)) {
                    self::error($p->exists ? 'dias' : 'desde', 'El '.self::dia($fecha).' ya pasó: se pide o se corrige hasta '.self::DIAS_ATRAS.' días después.');
                }
            }
            if ($platos === []) {
                self::error('dias', 'Escribe cuántos platos pides.');
            }
            self::sinRepetir($lugar->proyecto_id, $p, $platos);
            self::respetarConformidad($p, $platos, (int) $d['proveedor_id']);

            $empresa = $c->empresa_id;
            $prov = Proveedor::where('empresa_id', $empresa)->find($d['proveedor_id']);
            if ($prov === null || ($prov->estado !== 'aprobado' && $prov->id !== $p->proveedor_id)) {
                self::error('proveedor_id', 'Elige un proveedor aprobado.');
            }
            if ($prov->id !== $p->proveedor_id && ! $prov->rubros()->where('clave', RubroProveedor::ALIMENTACION)->exists()) {
                self::error('proveedor_id', "{$prov->razon_social} no es proveedor de alimentación. Logística lo marca en «Relación de proveedores».");
            }
            $fase = FaseProyecto::where('empresa_id', $empresa)->find($d['fase_proyecto_id']);
            if ($fase === null || (! $fase->activo && $fase->id !== $p->fase_proyecto_id)) {
                self::error('fase_proyecto_id', 'Elige la fase.');
            }
            if ($d['requerimiento_id'] !== null && $d['requerimiento_id'] !== $p->requerimiento_id && ! self::requerimientos($empresa)->where('proyecto_id', $lugar->proyecto_id)->whereKey($d['requerimiento_id'])->exists()) {
                self::error('requerimiento_id', 'Ese requerimiento de alimentación no es de esta obra.');
            }

            $nuevo = array_intersect_key($d, array_flip(['proveedor_id', 'fase_proyecto_id', 'requerimiento_id', 'desde', 'hasta', 'obs_desayuno', 'obs_almuerzo', 'obs_cena']));
            if ($p->exists) {
                $nuevo['actualizado_nombre'] = $nombre;
            } else {
                $anio = (int) substr(self::hoy(), 0, 4);
                $nuevo += ['empresa_id' => $empresa, 'proyecto_id' => $lugar->proyecto_id, 'area_id' => $quien->area_id, 'empleado_id' => $quien->id, 'solicitante_nombre' => $nombre, 'area_nombre' => mb_strtoupper($quien->area->nombre),
                    'anio' => $anio, 'correlativo' => 1 + (int) PedidoAlimentacion::where('proyecto_id', $lugar->proyecto_id)->where('anio', $anio)->max('correlativo')];
            }
            $proveedorAntes = $p->proveedor_id;
            $p->forceFill($nuevo)->save();
            // Solo lo que cambió: lo demás conserva su conformidad.
            foreach ($platos + $antes as $clave => $n) {
                [$fecha, $comida] = explode('|', $clave);
                $n = $platos[$clave] ?? 0;
                if ($n === ($antes[$clave] ?? 0)) {
                    continue;
                }
                $n === 0 ? $p->dias()->where('fecha', $fecha)->where('comida', $comida)->delete()
                    : PedidoAlimentacionDia::upsert([['pedido_alimentacion_id' => $p->id, 'fecha' => $fecha, 'comida' => $comida, 'cantidad' => $n]], ['pedido_alimentacion_id', 'fecha', 'comida'], ['cantidad']);
            }
            if ($proveedorAntes !== null) {
                RolComidas::alCambiarPedido($p, $proveedorAntes, $nombre);
            }

            return $p;
        });
    }

    public static function anular(CuentaEmpleado $c, int $id, string $motivo): void
    {
        DB::transaction(function () use ($c, $id, $motivo) {
            $p = self::suyo($c, $id);
            abort_if(ConformidadComidas::hay($p), 409, 'Ese pedido ya tiene conformidad. Quítala primero para anularlo.');
            $p->forceFill(['anulado_en' => now(), 'anulado_motivo' => $motivo, 'anulado_nombre' => mb_strtoupper(self::lugarDe($c, $p)->empleado->nombre_completo)])->save();
        });
    }

    /** «fecha|comida» => platos, sin los que están en cero. */
    private static function platos(array $dias): array
    {
        $x = [];
        foreach ($dias as $d) {
            foreach (array_keys(PedidoAlimentacion::COMIDAS) as $c) {
                if (($n = (int) ($d[$c] ?? 0)) > 0) {
                    $x["{$d['fecha']}|$c"] = $n;
                }
            }
        }

        return $x;
    }

    private static function sinRepetir(int $proyectoId, PedidoAlimentacion $p, array $platos): void
    {
        $fechas = array_values(array_unique(array_map(fn ($k) => explode('|', $k)[0], array_keys($platos))));
        $otros = PedidoAlimentacionDia::query()->join('pedidos_alimentacion as p', 'p.id', '=', 'pedido_alimentacion_id')->where('p.proyecto_id', $proyectoId)->whereNull('p.anulado_en')
            ->when($p->exists, fn ($q) => $q->where('p.id', '<>', $p->id))->whereIn('fecha', $fechas)->orderBy('fecha')->orderBy('pedido_alimentacion_dias.id')->get(['fecha', 'comida', 'p.anio', 'p.correlativo']);
        foreach ($otros as $o) {
            if (isset($platos["{$o->fecha->toDateString()}|{$o->comida}"])) {
                $numero = (new PedidoAlimentacion)->forceFill(['anio' => $o->anio, 'correlativo' => $o->correlativo])->numero;
                self::error('dias', "Ya se pidió {$o->comida} para el {$o->fecha->format('d/m/Y')} en el pedido $numero. Modifica ese pedido.");
            }
        }
    }

    /** Una comida con conformidad ya no se cambia en el pedido, ni el proveedor. */
    private static function respetarConformidad(PedidoAlimentacion $p, array $platos, int $proveedorId): void
    {
        if (! $p->exists) {
            return;
        }
        $dadas = $p->dias()->whereNotNull('conforme')->get();
        if ($dadas->isNotEmpty() && $proveedorId !== $p->proveedor_id) {
            self::error('proveedor_id', 'Ese pedido ya tiene conformidad: no se cambia de proveedor.');
        }
        foreach ($dadas as $x) {
            if (($platos["{$x->fecha->toDateString()}|{$x->comida}"] ?? 0) !== $x->cantidad) {
                self::error('dias', ucfirst($x->comida)." del {$x->fecha->format('d/m/Y')} ya tiene conformidad. Quítala primero para cambiar los platos.");
            }
        }
    }

    public static function suyo(CuentaEmpleado $c, int $id): PedidoAlimentacion
    {
        $p = self::uno($c, $id);
        $p = PedidoAlimentacion::lockForUpdate()->find($p->id);
        self::lugarDe($c, $p);
        abort_if($p->anulado_en !== null, 409, 'Ese pedido está anulado.');

        return $p;
    }

    public static function lugarDe(CuentaEmpleado $c, PedidoAlimentacion $p): ResponsableAlimentacion
    {
        return self::lugares($c)->firstWhere('proyecto_id', $p->proyecto_id) ?? abort(403, 'Solo el responsable de alimentación de la obra cambia el pedido.');
    }

    private static function dia(string $f): string
    {
        return Carbon::parse($f)->format('d/m/Y');
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
