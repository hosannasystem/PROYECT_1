<?php

namespace App\Services;

use App\Models\AlimentacionFlujo;
use App\Models\CuentaEmpleado;
use App\Models\Orden;
use App\Models\PedidoAlimentacion;
use App\Models\PedidoAlimentacionDia;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use App\Models\ValorizacionAlimentacion as Val;
use App\Models\ValorizacionProveedorFlujo as Papel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Valorización mensual de la alimentación, por obra y proveedor.
 *
 * - La elabora y la aprueba quien eligió el gerente (A: logístico → administrador
 *   corporativo; B: administrador corporativo → gerente).
 * - Nada se digita: junta las comidas con conformidad hasta el fin del mes (hasta
 *   hoy, si el mes no termina) que no estén en otra, también las atrasadas de
 *   meses anteriores. Valorizar SI paga los platos conformes; NO paga cero.
 * - Lo enviado queda guardado (hoja) y sus comidas amarradas: no entran en otra
 *   ni cambian su conformidad. Devuelta u observada las suelta; al enviarla otra
 *   vez se calcula de nuevo.
 * - Aprobada, el proveedor la ve en su portal y la aprueba o la observa.
 * - Con la aprobación del proveedor, Logística genera la orden de servicio
 *   (OrdenDesdeAlimentacion).
 * - El gerente puede anular una aprobada, si no tiene orden vigente.
 */
class ValorizacionesAlimentacion
{
    public const POR_PAGINA = 50;

    // ───────────────────────── Quién ─────────────────────────

    public static function nombre(User|CuentaEmpleado $u): string
    {
        return $u instanceof User ? $u->name : ($u->empleadosActivos()->orderByDesc('id')->value('nombre_completo') ?? $u->email);
    }

    private static function cumple(User|CuentaEmpleado $u, string $papel, Proyecto $p): bool
    {
        if ($u->empresa_id === null || $u->empresa_id !== $p->empresa_id) {
            return false;
        }

        return $u instanceof User ? $papel === Papel::GERENTE && $u->esGerente() : $papel !== Papel::GERENTE && Papel::empleados($papel, $p)->where('cuenta_empleado_id', $u->id)->exists();
    }

    private static function elabora(User|CuentaEmpleado $u, Proyecto $p): bool
    {
        $o = AlimentacionFlujo::valorizacionDe($p);

        return $o !== null && self::cumple($u, AlimentacionFlujo::VALORIZACION[$o]['elabora'], $p);
    }

    private static function leToca(User|CuentaEmpleado $u, Val $v): bool
    {
        return match (true) {
            $v->estado === 'enviada' => self::cumple($u, AlimentacionFlujo::VALORIZACION[$v->opcion]['aprueba'], $v->proyecto),
            in_array($v->estado, Val::POR_CORREGIR, true) => self::elabora($u, $v->proyecto),
            default => false,
        };
    }

    /** El gerente, el administrador corporativo y el logístico corporativo. */
    public static function ve(User|CuentaEmpleado $u): bool
    {
        if ($u->empresa_id === null) {
            return false;
        }

        return $u instanceof User || PreciosAlimentacion::registra($u) || $u->empleadosActivos()->whereNull('proyecto_id')->where('digitador', false)->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))->exists();
    }

    /** Las que esperan a esa persona (el número del menú). */
    public static function pendientes(User|CuentaEmpleado $u): int
    {
        return Val::where('empresa_id', $u->empresa_id)->whereIn('estado', Val::ABIERTAS)->with('proyecto')->get()->filter(fn ($v) => self::leToca($u, $v))->count();
    }

    // ───────────────────────── Ver ─────────────────────────

    /** @param array{proyecto_id: ?int, estado: ?string} $f */
    public static function lista(User|CuentaEmpleado $u, array $f, int $pagina): array
    {
        $base = fn () => Val::where('empresa_id', $u->empresa_id)->when($f['proyecto_id'], fn ($q, $x) => $q->where('proyecto_id', $x))->when($f['estado'], fn ($q, $x) => $q->where('estado', $x));
        $total = $base()->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));
        $obras = Proyecto::where('empresa_id', $u->empresa_id)->orderBy('codigo')->get();
        $mias = $obras->filter(fn ($p) => self::elabora($u, $p));

        return ['data' => $base()->with(['proyecto', 'proveedor:id,ruc,razon_social', 'ordenes.tipoOrden'])->orderByDesc('mes')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get()->map(fn ($v) => self::fila($u, $v))->values(),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'estados' => Val::ESTADOS, 'pendientes' => self::pendientes($u), 'elabora' => $mias->isNotEmpty(), 'por_valorizar' => self::porValorizar($mias),
            'proyectos' => $obras->map->only(['id', 'codigo', 'nombre'])->values(), 'sin_flujo' => $obras->filter(fn ($p) => AlimentacionFlujo::valorizacionDe($p) === null && PedidoAlimentacion::where('proyecto_id', $p->id)->exists())->pluck('codigo')->values()];
    }

    public static function uno(User|CuentaEmpleado $u, int $id): Val
    {
        return Val::where('empresa_id', $u->empresa_id)->find($id) ?? abort(404, 'Esa valorización no existe.');
    }

    private static function fila(User|CuentaEmpleado $u, Val $v): array
    {
        return ['id' => $v->id, 'numero' => $v->numero_texto, 'proyecto' => $v->proyecto->codigo, 'proyecto_nombre' => $v->proyecto->nombre, 'proveedor' => $v->proveedor->razon_social, 'ruc' => $v->proveedor->ruc, 'mes' => $v->mes_texto, 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(),
            'estado' => $v->estado, 'platos' => $v->hoja['platos'], 'total' => $v->total, 'motivo' => $v->motivo, 'version' => $v->version, 'proveedor_aprobo_en' => $v->proveedor_aprobo_en?->toIso8601String(),
            'orden' => ($o = $v->ordenes->firstWhere('estado', '<>', Orden::ANULADA)) ? ['numero' => $o->numeroConTipo(), 'estado' => Orden::ESTADOS[$o->estado]] : null,
            'falta' => $v->estado === 'enviada' ? Papel::NOMBRES[AlimentacionFlujo::VALORIZACION[$v->opcion]['aprueba']] : null,
            'aprueba' => $v->estado === 'enviada' && self::leToca($u, $v), 'corrige' => in_array($v->estado, Val::POR_CORREGIR, true) && self::leToca($u, $v), 'anula' => $v->estado === 'aprobada' && ! $o && $u instanceof User && $u->esGerente()];
    }

    /** La abierta: la que se corrige sale calculada con lo de hoy. */
    public static function detalle(User|CuentaEmpleado $u, int $id): array
    {
        $v = self::uno($u, $id);
        $fila = self::fila($u, $v);

        return $fila + ['historia' => $v->historia] + ($fila['corrige'] ? self::calcular($v->proyecto, $v->proveedor, $v->mes) : ['hoja' => $v->hoja, 'avisos' => [], 'errores' => []]);
    }

    /** Lo que espera valorización en las obras que elabora: obra, proveedor y mes. */
    private static function porValorizar(Collection $obras): array
    {
        if ($obras->isEmpty()) {
            return [];
        }
        $abiertas = Val::whereIn('proyecto_id', $obras->pluck('id'))->whereIn('estado', Val::ABIERTAS)->get(['proyecto_id', 'proveedor_id'])->map(fn ($v) => "{$v->proyecto_id}|{$v->proveedor_id}")->all();
        $prov = Proveedor::whereIn('id', PedidoAlimentacion::whereIn('proyecto_id', $obras->pluck('id'))->select('proveedor_id'))->get()->keyBy('id');

        return PedidoAlimentacionDia::query()->join('pedidos_alimentacion as p', 'p.id', '=', 'pedido_alimentacion_id')->whereIn('p.proyecto_id', $obras->pluck('id'))->whereNull('p.anulado_en')->whereNotNull('conforme')->whereNull('valorizacion_alimentacion_id')
            ->selectRaw("p.proyecto_id, p.proveedor_id, to_char(fecha, 'YYYY-MM') as mes, count(*) as comidas")->groupBy('p.proyecto_id', 'p.proveedor_id')->groupByRaw("to_char(fecha, 'YYYY-MM')")->orderBy('mes')->toBase()->get()
            ->map(fn ($x) => ['proyecto_id' => $x->proyecto_id, 'proyecto' => $obras->firstWhere('id', $x->proyecto_id)->codigo, 'proveedor_id' => $x->proveedor_id, 'proveedor' => $prov[$x->proveedor_id]->razon_social, 'mes' => $x->mes,
                'mes_texto' => PedidoAlimentacion::MESES[(int) substr($x->mes, 5)].' '.substr($x->mes, 0, 4), 'comidas' => (int) $x->comidas, 'abierta' => in_array("{$x->proyecto_id}|{$x->proveedor_id}", $abiertas, true)])->all();
    }

    // ───────────────────────── Calcular ─────────────────────────

    /** Las comidas de esa obra y proveedor hasta ese día que no están en otra valorización. */
    private static function comidas(Proyecto $p, int $proveedorId, string $hasta): Builder
    {
        return PedidoAlimentacionDia::whereNull('valorizacion_alimentacion_id')->where('fecha', '<=', $hasta)
            ->whereIn('pedido_alimentacion_id', PedidoAlimentacion::where('proyecto_id', $p->id)->where('proveedor_id', $proveedorId)->whereNull('anulado_en')->select('id'));
    }

    /** @return array{hoja: array, avisos: string[], errores: string[], ids: int[]} $errores: por qué todavía no se puede enviar */
    private static function calcular(Proyecto $p, Proveedor $prov, Carbon $mes, bool $bloquear = false): array
    {
        $hasta = min($mes->copy()->endOfMonth()->toDateString(), PedidosAlimentacion::hoy());
        $orden = array_flip(array_keys(PedidoAlimentacion::COMIDAS));
        $dias = self::comidas($p, $prov->id, $hasta)->whereNotNull('conforme')->when($bloquear, fn ($q) => $q->lockForUpdate())->get()->sortBy(fn ($d) => $d->fecha->toDateString().$orden[$d->comida])->values();
        $pedidos = PedidoAlimentacion::whereIn('id', $dias->pluck('pedido_alimentacion_id'))->get()->keyBy('id');
        $precios = PreciosAlimentacion::de($p, $prov->id);
        $errores = [];
        $filas = $dias->map(function ($d) use ($precios, $pedidos, &$errores) {
            $vale = $precios->first(fn ($x) => $x->desde <= $d->fecha);
            $platos = $d->valorizar ? $d->conforme : 0;
            $precio = $vale?->{$d->comida};
            if ($platos > 0 && $precio === null) {
                $errores[$d->comida] ??= 'Falta el precio de '.mb_strtoupper(PedidoAlimentacion::COMIDAS[$d->comida]).' para el '.$d->fecha->format('d/m/Y').'.';
            }

            return ['fecha' => $d->fecha->toDateString(), 'pedido' => $pedidos[$d->pedido_alimentacion_id]->numero, 'comida' => $d->comida, 'pedidos' => $d->cantidad, 'conforme' => $d->conforme, 'valorizar' => $d->valorizar, 'comentario' => $d->comentario,
                'platos' => $platos, 'precio' => $precio, 'importe' => bcmul((string) $platos, $precio ?? '0', 2), 'igv' => $vale ? ($vale->incluye_igv ? 'con' : 'sin').$vale->igv_pct : null];
        });
        $reglas = $filas->where('platos', '>', 0)->pluck('igv')->filter()->unique();
        if ($reglas->count() > 1) {
            $errores[] = 'Los precios de este periodo no tienen el mismo IGV. Ponlos iguales en «Precios».';
        }
        $incluye = str_starts_with($reglas->first() ?? 'sin', 'con');
        $pct = substr($reglas->first() ?? 'sin18.00', 3);
        $suma = $filas->reduce(fn ($s, $f) => bcadd($s, $f['importe'], 2), '0.00');
        // Con IGV incluido, la suma ya es el total; si no, se le agrega.
        $subtotal = $incluye ? self::redondear(bcdiv($suma, bcadd('1', bcdiv($pct, '100', 6), 6), 8)) : $suma;
        $igv = $incluye ? bcsub($suma, $subtotal, 2) : self::redondear(bcdiv(bcmul($suma, $pct, 6), '100', 8));
        $total = bcadd($subtotal, $igv, 2);
        if (bccomp($total, '0', 2) <= 0 && $errores === []) {
            $errores[] = $filas->isEmpty() ? 'No hay comidas con conformidad por valorizar en ese mes.' : 'El total es cero: no hay platos que pagar.';
        }
        $resumen = $filas->where('platos', '>', 0)->groupBy(fn ($f) => "{$f['comida']}|{$f['precio']}")->map(fn ($g) => ['comida' => $g[0]['comida'], 'texto' => PedidoAlimentacion::COMIDAS[$g[0]['comida']], 'platos' => $g->sum('platos'), 'precio' => $g[0]['precio'], 'importe' => $g->reduce(fn ($s, $f) => bcadd($s, $f['importe'], 2), '0.00')])
            ->sortBy(fn ($r) => $orden[$r['comida']])->values()->all();
        $avisos = [];
        if ($faltan = self::comidas($p, $prov->id, $hasta)->whereNull('conforme')->count()) {
            $avisos[] = ($faltan === 1 ? 'Hay 1 comida' : "Hay $faltan comidas").' sin conformidad hasta el '.Carbon::parse($hasta)->format('d/m/Y').': no entran. Entrarán en una próxima valorización cuando tengan conformidad.';
        }
        if ($atras = $filas->where('fecha', '<', $mes->toDateString())->count()) {
            $avisos[] = $atras === 1 ? 'Incluye 1 comida de un mes anterior que había quedado sin valorizar.' : "Incluye $atras comidas de meses anteriores que habían quedado sin valorizar.";
        }

        return ['hoja' => ['desde' => min($mes->toDateString(), $filas->first()['fecha'] ?? $mes->toDateString()), 'hasta' => $hasta, 'simbolo' => 'S/', 'filas' => $filas->map(fn ($f) => array_diff_key($f, ['igv' => 1]))->all(), 'resumen' => $resumen, 'platos' => $filas->sum('platos'),
            'incluye_igv' => $incluye, 'igv_pct' => $pct, 'subtotal' => $subtotal, 'igv' => $igv, 'total' => $total], 'avisos' => $avisos, 'errores' => array_values($errores), 'ids' => $dias->pluck('id')->all()];
    }

    private static function redondear(string $n): string
    {
        return bcadd($n, '0.005', 2); // solo montos positivos
    }

    public static function previa(User|CuentaEmpleado $u, array $d): array
    {
        [$p, $prov, $mes] = self::eleccion($u, $d);

        return array_diff_key(self::calcular($p, $prov, $mes), ['ids' => 1]);
    }

    /** @return array{0: Proyecto, 1: Proveedor, 2: Carbon} */
    private static function eleccion(User|CuentaEmpleado $u, array $d): array
    {
        $p = Proyecto::where('empresa_id', $u->empresa_id)->findOrFail($d['proyecto_id']);
        abort_unless(self::elabora($u, $p), 403, 'No elaboras la valorización de alimentación de esa obra.');
        $mes = Carbon::parse($d['mes'].'-01');
        if ($mes->toDateString() > PedidosAlimentacion::hoy()) {
            self::error('mes', 'Ese mes todavía no empieza.');
        }

        return [$p, Proveedor::where('empresa_id', $u->empresa_id)->findOrFail($d['proveedor_id']), $mes];
    }

    // ───────────────────────── Enviar y decidir ─────────────────────────

    /** $total: el que tenía a la vista; si cambió, se vuelve a mirar. */
    public static function enviar(User|CuentaEmpleado $u, array $d): Val
    {
        [$p, $prov, $mes] = self::eleccion($u, $d);

        return DB::transaction(function () use ($u, $p, $prov, $mes, $d) {
            Proyecto::whereKey($p->id)->lockForUpdate()->first();
            $de = fn () => Val::where('proyecto_id', $p->id)->where('proveedor_id', $prov->id);
            abort_if($de()->whereIn('estado', Val::ABIERTAS)->exists(), 409, 'Ya hay una valorización sin terminar de esa obra y proveedor. Termínala primero.');
            $v = (new Val)->forceFill(['empresa_id' => $p->empresa_id, 'proyecto_id' => $p->id, 'proveedor_id' => $prov->id, 'mes' => $mes->toDateString(), 'numero' => 1 + (int) $de()->max('numero'), 'version' => 0, 'historia' => []]);

            return self::mandar($u, $v, $p, $prov, $d['total']);
        });
    }

    public static function reenviar(User|CuentaEmpleado $u, int $id, int $version, string $total): Val
    {
        return DB::transaction(function () use ($u, $id, $version, $total) {
            $v = self::bloqueada($u, $id, $version);
            abort_unless(in_array($v->estado, Val::POR_CORREGIR, true), 409, 'Esta valorización ya se envió.');
            abort_unless(self::elabora($u, $v->proyecto), 403, 'No elaboras la valorización de alimentación de esa obra.');

            return self::mandar($u, $v, $v->proyecto, $v->proveedor, $total);
        });
    }

    private static function mandar(User|CuentaEmpleado $u, Val $v, Proyecto $p, Proveedor $prov, string $total): Val
    {
        $x = self::calcular($p, $prov, Carbon::parse($v->mes), true);
        if ($x['errores'] !== []) {
            self::error('hoja', $x['errores'][0]);
        }
        abort_if(bccomp($x['hoja']['total'], $total, 2) !== 0, 409, 'Los platos o los precios cambiaron mientras la veías. Ábrela otra vez.');
        $opcion = AlimentacionFlujo::valorizacionDe($p);
        $papel = AlimentacionFlujo::VALORIZACION[$opcion]['aprueba'];
        if (Papel::personas($papel, $p)->isEmpty()) {
            self::error('hoja', 'Nadie puede aprobarla como '.Papel::NOMBRES[$papel].': falta una persona con acceso.');
        }
        $hoja = $x['hoja'] + ['proveedor' => $prov->razon_social, 'ruc' => $prov->ruc];
        self::paso($v, $v->exists ? 'Corregida y enviada' : 'Enviada', self::nombre($u));
        $v->forceFill(['estado' => 'enviada', 'opcion' => $opcion, 'hoja' => $hoja, 'total' => $hoja['total'], 'desde' => $hoja['desde'], 'hasta' => $hoja['hasta'], 'elaborado_nombre' => mb_strtoupper(self::nombre($u)), 'enviada_en' => now(),
            'motivo' => null, 'aprobada_nombre' => null, 'aprobada_en' => null, 'version' => $v->version + 1])->save();
        PedidoAlimentacionDia::whereIn('id', $x['ids'])->update(['valorizacion_alimentacion_id' => $v->id]);

        return $v;
    }

    public static function aprobar(User|CuentaEmpleado $u, int $id, int $version): void
    {
        DB::transaction(function () use ($u, $id, $version) {
            $v = self::porDecidir($u, $id, $version);
            self::paso($v, 'Aprobada', self::nombre($u));
            $v->forceFill(['estado' => 'aprobada', 'aprobada_nombre' => mb_strtoupper(self::nombre($u)), 'aprobada_en' => now(), 'version' => $v->version + 1])->save();
        });
    }

    public static function devolver(User|CuentaEmpleado $u, int $id, int $version, string $motivo): void
    {
        DB::transaction(fn () => self::soltar(self::porDecidir($u, $id, $version), 'devuelta', 'Devuelta', self::nombre($u), $motivo));
    }

    /** El gerente anula una aprobada que no tenga orden vigente; quien la elabora descarta una devuelta u observada. */
    public static function anular(User|CuentaEmpleado $u, int $id, int $version, string $motivo): void
    {
        DB::transaction(function () use ($u, $id, $version, $motivo) {
            $v = self::bloqueada($u, $id, $version);
            abort_if(in_array($v->estado, ['enviada', 'anulada'], true), 409, $v->estado === 'anulada' ? 'Ya estaba anulada.' : 'Está por aprobar: primero deben devolverla.');
            abort_unless($v->estado === 'aprobada' ? $u instanceof User && $u->esGerente() : self::leToca($u, $v), 403, $v->estado === 'aprobada' ? 'La anula el gerente.' : 'La descarta quien la elabora.');
            $orden = $v->ordenVigente();
            abort_if($orden !== null, 409, 'Ya tiene la orden '.$orden?->numeroConTipo().'. Primero Logística debe anular esa orden.');
            self::soltar($v, 'anulada', 'Anulada', self::nombre($u), $motivo);
        });
    }

    private static function soltar(Val $v, string $estado, string $accion, string $quien, string $motivo): void
    {
        $v->dias()->update(['valorizacion_alimentacion_id' => null]);
        self::paso($v, $accion, $quien, $motivo);
        $v->forceFill(['estado' => $estado, 'motivo' => $motivo, 'version' => $v->version + 1])->save();
    }

    private static function porDecidir(User|CuentaEmpleado $u, int $id, int $version): Val
    {
        $v = self::bloqueada($u, $id, $version);
        abort_unless($v->estado === 'enviada', 409, 'Esta valorización ya no está por aprobar.');
        abort_unless(self::leToca($u, $v), 403, 'La aprueba: '.Papel::NOMBRES[AlimentacionFlujo::VALORIZACION[$v->opcion]['aprueba']].'.');

        return $v;
    }

    private static function bloqueada(User|CuentaEmpleado $u, int $id, int $version): Val
    {
        $v = Val::lockForUpdate()->find(self::uno($u, $id)->id);
        abort_if($v->version !== $version, 409, 'La valorización cambió mientras la veías. Ábrela otra vez.');

        return $v;
    }

    private static function paso(Val $v, string $accion, string $quien, ?string $motivo = null): void
    {
        $v->historia = [...$v->historia ?? [], ['accion' => $accion, 'nombre' => mb_strtoupper($quien), 'en' => now()->toIso8601String(), 'motivo' => $motivo]];
    }

    // ───────────────────────── El proveedor ─────────────────────────

    /** Las que le aprobaron; la observada la ve hasta que se la corrijan. */
    public static function delProveedor(Proveedor $prov): array
    {
        $todas = Val::where('proveedor_id', $prov->id)->whereNotNull('aprobada_en')->with(['proyecto', 'ordenes.tipoOrden'])->orderByDesc('mes')->orderByDesc('id')->get();

        return ['data' => $todas->map(fn (Val $v) => ['id' => $v->id, 'numero' => $v->numero_texto, 'obra' => "{$v->proyecto->codigo} — {$v->proyecto->nombre}", 'mes' => $v->mes_texto, 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(), 'platos' => $v->hoja['platos'], 'total' => $v->total, 'hoja' => $v->hoja, 'version' => $v->version,
            'situacion' => $s = self::situacion($v), 'motivo' => in_array($s, ['observada', 'anulada'], true) ? $v->motivo : null, 'aprobo_en' => $v->proveedor_aprobo_en?->toIso8601String(),
            // Cuando se la envían: con ella factura.
            'orden' => $v->ordenes->firstWhere('estado', Orden::ENVIADA)?->numeroConTipo()])->values(),
            'por_responder' => $todas->filter(fn ($v) => self::situacion($v) === 'por_responder')->count()];
    }

    private static function situacion(Val $v): string
    {
        return $v->estado === 'aprobada' ? ($v->proveedor_aprobo_en ? 'aprobada' : 'por_responder') : $v->estado;
    }

    public static function unaDelProveedor(Proveedor $prov, int $id): Val
    {
        return Val::where('proveedor_id', $prov->id)->whereNotNull('aprobada_en')->find($id) ?? abort(404, 'Esa valorización no existe.');
    }

    /** $motivo null: la aprueba. */
    public static function responder(Proveedor $prov, int $id, int $version, ?string $motivo): void
    {
        DB::transaction(function () use ($prov, $id, $version, $motivo) {
            $v = Val::lockForUpdate()->find(self::unaDelProveedor($prov, $id)->id);
            abort_if($v->version !== $version || $v->estado !== 'aprobada', 409, 'La valorización cambió mientras la veías. Ábrela otra vez.');
            abort_if($v->proveedor_aprobo_en !== null, 409, 'Ya aprobaste esta valorización.');
            if ($motivo !== null) {
                self::soltar($v, 'observada', 'Observada por el proveedor', $prov->razon_social, $motivo);

                return;
            }
            self::paso($v, 'Aprobada por el proveedor', $prov->razon_social);
            $v->forceFill(['proveedor_aprobo_en' => now(), 'version' => $v->version + 1])->save();
        });
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
