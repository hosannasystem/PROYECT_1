<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\CuentaEmpleado;
use App\Models\HospedajeFlujo;
use App\Models\Orden;
use App\Models\PedidoHospedaje;
use App\Models\PedidoHospedajeNoche;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use App\Models\ValorizacionHospedaje as Val;
use App\Models\ValorizacionProveedorFlujo as Papel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Valorización del hospedaje, por obra y hotel, de una noche a otra (las dos
 * cuentan).
 *
 * - La elabora y la aprueba quien eligió el gerente, como en alimentación.
 * - Solo se eligen las fechas: junta las noches con conformidad de ese periodo
 *   que no estén en otra. Se paga por habitación: las conformes, si se
 *   valorizan, por el precio de su tipo (PreciosHospedaje).
 * - Lo enviado queda guardado (hoja) y sus noches amarradas: no entran en otra
 *   ni cambian su conformidad. Devuelta u observada las suelta; al enviarla otra
 *   vez se calcula de nuevo.
 * - Aprobada, el hotel la ve en su portal y la aprueba o la observa.
 * - Con la aprobación del hotel, Logística genera la orden de servicio
 *   (OrdenDesdeHospedaje).
 * - El gerente puede anular la última aprobada, si no tiene orden vigente: las
 *   siguientes ya la suman en su acumulado.
 */
class ValorizacionesHospedaje
{
    public const POR_PAGINA = 50;

    /** Lo que entra en la hoja diaria. */
    public const MAX_NOCHES = 31;

    // ───────────────────────── Quién ─────────────────────────

    private static function cumple(User|CuentaEmpleado $u, string $papel, Proyecto $p): bool
    {
        if ($u->empresa_id === null || $u->empresa_id !== $p->empresa_id) {
            return false;
        }

        return $u instanceof User ? $papel === Papel::GERENTE && $u->esGerente() : $papel !== Papel::GERENTE && Papel::empleados($papel, $p)->where('cuenta_empleado_id', $u->id)->exists();
    }

    private static function elabora(User|CuentaEmpleado $u, Proyecto $p): bool
    {
        $o = HospedajeFlujo::valorizacionDe($p);

        return $o !== null && self::cumple($u, HospedajeFlujo::VALORIZACION[$o]['elabora'], $p);
    }

    private static function leToca(User|CuentaEmpleado $u, Val $v): bool
    {
        return match (true) {
            $v->estado === 'enviada' => self::cumple($u, HospedajeFlujo::VALORIZACION[$v->opcion]['aprueba'], $v->proyecto),
            in_array($v->estado, Val::POR_CORREGIR, true) => self::elabora($u, $v->proyecto),
            default => false,
        };
    }

    /** Los mismos de alimentación: gerente, administrador corporativo y logístico corporativo. */
    public static function ve(User|CuentaEmpleado $u): bool
    {
        return ValorizacionesAlimentacion::ve($u);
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

        return ['data' => $base()->with(['proyecto', 'proveedor:id,ruc,razon_social', 'ordenes.tipoOrden'])->orderByDesc('hasta')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get()->map(fn ($v) => self::fila($u, $v))->values(),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'estados' => Val::ESTADOS, 'pendientes' => self::pendientes($u), 'por_valorizar' => self::porValorizar($mias), 'max_noches' => self::MAX_NOCHES, 'hoy' => PedidosAlimentacion::hoy(),
            'proyectos' => $obras->map->only(['id', 'codigo', 'nombre'])->values(), 'sin_flujo' => $obras->filter(fn ($p) => HospedajeFlujo::valorizacionDe($p) === null && PedidoHospedaje::where('proyecto_id', $p->id)->whereNull('anulado_en')->exists())->pluck('codigo')->values()];
    }

    public static function uno(User|CuentaEmpleado $u, int $id): Val
    {
        return Val::where('empresa_id', $u->empresa_id)->find($id) ?? abort(404, 'Esa valorización no existe.');
    }

    private static function fila(User|CuentaEmpleado $u, Val $v): array
    {
        return ['id' => $v->id, 'numero' => $v->numero_texto, 'proyecto' => $v->proyecto->codigo, 'proyecto_nombre' => $v->proyecto->nombre, 'proveedor' => $v->proveedor->razon_social, 'ruc' => $v->proveedor->ruc, 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(),
            'estado' => $v->estado, 'noches' => $v->hoja['noches_pagadas'], 'simbolo' => $v->hoja['simbolo'], 'total' => $v->total, 'motivo' => $v->motivo, 'version' => $v->version, 'proveedor_aprobo_en' => $v->proveedor_aprobo_en?->toIso8601String(),
            'orden' => ($o = $v->ordenes->firstWhere('estado', '<>', Orden::ANULADA)) ? ['numero' => $o->numeroConTipo(), 'estado' => Orden::ESTADOS[$o->estado]] : null,
            'falta' => $v->estado === 'enviada' ? Papel::NOMBRES[HospedajeFlujo::VALORIZACION[$v->opcion]['aprueba']] : null,
            'aprueba' => $v->estado === 'enviada' && self::leToca($u, $v), 'corrige' => in_array($v->estado, Val::POR_CORREGIR, true) && self::leToca($u, $v), 'anula' => $v->estado === 'aprobada' && ! $o && $u instanceof User && $u->esGerente() && ! self::tieneSiguiente($v)];
    }

    /** ¿Hay otra posterior que ya la suma en su acumulado? */
    private static function tieneSiguiente(Val $v): bool
    {
        return Val::where('proyecto_id', $v->proyecto_id)->where('proveedor_id', $v->proveedor_id)->where('numero', '>', $v->numero)->where('estado', '<>', 'anulada')->exists();
    }

    /** La que se corrige sale calculada con lo de hoy. */
    public static function detalle(User|CuentaEmpleado $u, int $id): array
    {
        $v = self::uno($u, $id);
        $fila = self::fila($u, $v) + ['proyecto_id' => $v->proyecto_id, 'proveedor_id' => $v->proveedor_id, 'historia' => $v->historia];

        return $fila + ($fila['corrige'] ? self::visible(self::calcular($v->proyecto, $v->proveedor, $v->desde, $v->hasta)) : ['hoja' => $v->hoja, 'avisos' => [], 'errores' => []]);
    }

    private static function visible(array $x): array
    {
        return array_diff_key($x, ['ids' => 1, 'moneda_id' => 1]);
    }

    /** Lo que espera valorización en las obras que elabora: obra, hotel y de qué noche a qué noche. */
    private static function porValorizar(Collection $obras): array
    {
        if ($obras->isEmpty()) {
            return [];
        }
        $abiertas = Val::whereIn('proyecto_id', $obras->pluck('id'))->whereIn('estado', Val::ABIERTAS)->get(['proyecto_id', 'proveedor_id'])->map(fn ($v) => "{$v->proyecto_id}|{$v->proveedor_id}")->all();
        $prov = Proveedor::whereIn('id', PedidoHospedaje::whereIn('proyecto_id', $obras->pluck('id'))->select('proveedor_id'))->get()->keyBy('id');

        return PedidoHospedajeNoche::query()->join('pedidos_hospedaje as p', 'p.id', '=', 'pedido_hospedaje_id')->whereIn('p.proyecto_id', $obras->pluck('id'))->whereNull('p.anulado_en')->whereNull('valorizacion_hospedaje_id')
            ->selectRaw('p.proyecto_id, p.proveedor_id, min(fecha)::text as desde, max(fecha)::text as hasta, count(distinct fecha) as noches')->groupBy('p.proyecto_id', 'p.proveedor_id')->orderBy('desde')->toBase()->get()
            ->map(fn ($x) => ['proyecto_id' => $x->proyecto_id, 'proyecto' => $obras->firstWhere('id', $x->proyecto_id)->codigo, 'proveedor_id' => $x->proveedor_id, 'proveedor' => $prov[$x->proveedor_id]->razon_social, 'desde' => $x->desde, 'hasta' => $x->hasta,
                'sugiere' => min($x->hasta, Carbon::parse($x->desde)->addDays(self::MAX_NOCHES - 1)->toDateString()), 'noches' => (int) $x->noches, 'abierta' => in_array("{$x->proyecto_id}|{$x->proveedor_id}", $abiertas, true)])->all();
    }

    // ───────────────────────── Calcular ─────────────────────────

    /** Las noches con conformidad de esa obra y hotel que no están en otra valorización. */
    private static function noches(Proyecto $p, int $proveedorId): Builder
    {
        return PedidoHospedajeNoche::whereNull('valorizacion_hospedaje_id')->whereIn('pedido_hospedaje_id', PedidoHospedaje::where('proyecto_id', $p->id)->where('proveedor_id', $proveedorId)->whereNull('anulado_en')->select('id'));
    }

    /** @return array{hoja: array, avisos: string[], errores: string[], ids: int[], moneda_id: ?int} $errores: por qué todavía no se puede enviar */
    private static function calcular(Proyecto $p, Proveedor $prov, Carbon $desde, Carbon $hasta, bool $bloquear = false): array
    {
        [$a, $b] = [$desde->toDateString(), $hasta->toDateString()];
        $tipos = PedidoHospedaje::TIPOS;
        $dia = fn (string|Carbon $f) => Carbon::parse($f)->format('d/m/Y');
        $noches = self::noches($p, $prov->id)->whereBetween('fecha', [$a, $b])->orderBy('fecha')->orderBy('id')->when($bloquear, fn ($q) => $q->lockForUpdate())->get();
        $anteriores = Val::where('proyecto_id', $p->id)->where('proveedor_id', $prov->id)->where('estado', 'aprobada')->orderBy('numero')->get();
        // Lo presupuestado: todas las noches que se pidieron al hotel hasta donde llega esta valorización (o una anterior).
        $tope = max($b, $anteriores->max(fn ($v) => $v->hasta->toDateString()) ?? $b);
        $pedidos = PedidoHospedaje::where('proyecto_id', $p->id)->where('proveedor_id', $prov->id)->whereNull('anulado_en')->where('desde', '<=', $tope)->with(['habitaciones', 'personas', 'cuartos'])->orderBy('desde')->orderBy('id')->get()->keyBy('id');
        $precios = PreciosHospedaje::de($p->empresa_id, $prov->id);
        $pagadas = $noches->mapWithKeys(fn ($n) => [$n->id => $n->valorizar ? $n->conforme : 0]);
        $errores = [];
        $avisos = [];

        // ── Hoja resumen ──
        $suma = fn (array $montos) => array_reduce($montos, fn ($s, $m) => bcadd($s, $m, 2), '0.00');
        $resumen = [];
        $pie = [];
        foreach (array_keys($tipos) as $t) {
            $cantidad = ['contratado' => (int) $pedidos->sum(fn ($x) => $x->noches * (int) $x->habitaciones->firstWhere('tipo', $t)?->cantidad), 'actual' => (int) $noches->where('tipo', $t)->sum(fn ($n) => $pagadas[$n->id])];
            $antes = $anteriores->map(fn ($v) => collect($v->hoja['resumen'])->firstWhere('tipo', $t))->filter();
            if ($cantidad['contratado'] === 0 && $antes->isEmpty()) {
                continue;
            }
            $x = $precios[$t] ?? null;
            if ($x === null && $cantidad['actual'] > 0) {
                $errores[] = PreciosHospedaje::falta($t);
            }
            $fila = ['tipo' => $t, 'concepto' => "HABITACIÓN {$tipos[$t][0]}", 'unidad' => 'NOCHE', 'precio' => $x === null ? null : self::sinIgv($x), 'fuente' => $x === null ? null : ['precio' => $x['precio'], 'incluye_igv' => $x['incluye_igv'], 'lista' => $x['lista'], 'descripcion' => $x['descripcion'], 'unidad' => $x['unidad']]];
            foreach ($cantidad as $k => $q) {
                $m = self::monto($x, $q);
                $fila[$k] = ['cantidad' => $q, 'monto' => $m['sin_igv']];
                $pie[$k][] = $m + ['incluye' => (bool) ($x['incluye_igv'] ?? false)];
            }
            $fila['anterior'] = ['cantidad' => (int) $antes->sum('actual.cantidad'), 'monto' => $suma($antes->pluck('actual.monto')->all())];
            $fila['acumulado'] = ['cantidad' => $fila['anterior']['cantidad'] + $cantidad['actual'], 'monto' => bcadd($fila['anterior']['monto'], $fila['actual']['monto'], 2)];
            $resumen[] = $fila;
        }
        $totales = array_map(function ($lineas) use ($suma) {
            $facturar = $suma(array_column($lineas, 'sin_igv'));
            // Con IGV incluido, el precio acordado ya es el total: el IGV es la diferencia. Si no, se agrega al final.
            $sin = $suma(array_column(array_filter($lineas, fn ($l) => ! $l['incluye']), 'sin_igv'));
            $igv = bcadd($suma(array_map(fn ($l) => $l['incluye'] ? bcsub($l['con_igv'], $l['sin_igv'], 2) : '0', $lineas)), self::redondear(bcmul($sin, (string) Cotizacion::IGV, 6)), 2);

            return ['facturar' => $facturar, 'igv' => $igv, 'pagar' => bcadd($facturar, $igv, 2)];
        }, $pie + ['contratado' => [], 'actual' => []]);
        $totales['anterior'] = ['facturar' => $suma($anteriores->pluck('hoja.pie.actual.facturar')->all()), 'igv' => $suma($anteriores->pluck('hoja.pie.actual.igv')->all()), 'pagar' => $suma($anteriores->pluck('hoja.pie.actual.pagar')->all())];
        $totales['acumulado'] = array_map(fn ($k) => bcadd($totales['anterior'][$k], $totales['actual'][$k], 2), ['facturar' => 'facturar', 'igv' => 'igv', 'pagar' => 'pagar']);

        $usados = array_intersect_key($precios, array_flip(array_column($resumen, 'tipo')));
        $moneda = reset($usados) ?: null;
        if (count(array_unique(array_column($usados, 'moneda_id'))) > 1) {
            $errores[] = 'Los precios aprobados de este hotel están en monedas distintas. Deben estar en una sola.';
        } elseif ($moneda !== null && $anteriores->contains(fn ($v) => $v->moneda_id !== $moneda['moneda_id'])) {
            $errores[] = "Las valorizaciones anteriores de este hotel están en otra moneda que su precio aprobado ({$moneda['moneda']}).";
        }
        if ($errores === [] && bccomp($totales['actual']['pagar'], '0', 2) <= 0) {
            $errores[] = $noches->isEmpty() ? 'No hay noches con conformidad por valorizar en esas fechas.' : 'El total es cero: no hay habitaciones que pagar.';
        }

        // ── Avisos ──
        $n = fn (int $c, string $una, string $varias) => $c === 1 ? "1 $una" : "$c $varias";
        $sinDar = $pedidos->sum(function ($x) use ($a, $b) {
            $ini = max($a, $x->desde->toDateString());
            $fin = min($b, $x->hasta->toDateString());

            return $ini > $fin ? 0 : ((int) Carbon::parse($ini)->diffInDays(Carbon::parse($fin)) + 1) * $x->habitaciones->count() - $x->nochesConformes()->whereBetween('fecha', [$ini, $fin])->count();
        });
        if ($sinDar > 0) {
            $avisos[] = 'Falta la conformidad de '.$n($sinDar, 'noche', 'noches').' (por tipo de habitación) en ese periodo: no entran. Entrarán en otra valorización cuando tengan conformidad.';
        }
        if (($fuera = self::noches($p, $prov->id)->where('fecha', '<', $a)->selectRaw('min(fecha)::text as desde, count(distinct fecha) as cuantas')->toBase()->first())->cuantas > 0) {
            $avisos[] = 'Antes del '.$dia($a).((int) $fuera->cuantas === 1 ? ' queda ' : ' quedan ').$n((int) $fuera->cuantas, 'noche', 'noches')." sin valorizar, desde el {$dia($fuera->desde)}. Cambia la fecha de inicio si quieres incluirlas.";
        }
        $suyos = $pedidos->only($noches->pluck('pedido_hospedaje_id')->unique()->all());
        foreach ($suyos as $x) {
            $vacias = (int) $x->habitaciones->sum('cantidad') - $x->personas->pluck('cuarto_id')->filter()->unique()->count();
            if ($vacias > 0) {
                $avisos[] = "Pedido {$x->numero}: ".$n($vacias, 'habitación no tiene', 'habitaciones no tienen').' un nombre con su número. Se '.($vacias === 1 ? 'paga, pero no sale' : 'pagan, pero no salen').' en el resumen de alojamiento diario.';
            }
        }
        $sinMarcar = $noches->filter(fn ($x) => $x->valorizar && $x->conforme > 0 && count($x->no_conformes ?? []) < $x->cantidad - $x->conforme);
        foreach ($sinMarcar as $x) {
            $avisos[] = "Noche del {$dia($x->fecha)}: hubo {$x->conforme} de {$x->cantidad} habitaciones de tipo {$tipos[$x->tipo][0]} conformes, pero falta marcar cuál no lo estuvo. El monto está bien; en el resumen diario todas salen con 1.";
        }

        // ── Resumen de alojamiento diario ──
        $fechas = collect($desde->copy()->daysUntil($hasta))->map->toDateString()->values()->all();
        $vacia = array_fill_keys($fechas, null);
        $personas = [];
        foreach ($noches as $x) {
            $pedido = $pedidos[$x->pedido_hospedaje_id];
            $f = $x->fecha->toDateString();
            foreach ($pedido->personas->where('tipo', $x->tipo) as $y) {
                $numero = $pedido->cuartos->firstWhere('id', $y->cuarto_id)?->numero;
                $k = ($y->dni ?? $y->nombre).'|'.$numero;
                $personas[$k] ??= ['dni' => $y->dni, 'nombre' => $y->nombre, 'habitacion' => $numero, 'noches' => $vacia];
                $personas[$k]['noches'][$f] = $pagadas[$x->id] > 0 && ! in_array($numero, $x->no_conformes ?? [], true) ? 1 : 0;
            }
        }
        usort($personas, fn ($i, $j) => [$i['habitacion'] === null] <=> [$j['habitacion'] === null] ?: strnatcmp((string) $i['habitacion'], (string) $j['habitacion']) ?: strcmp($i['nombre'], $j['nombre']));
        $personas = array_map(fn ($x) => ['noches' => array_values($x['noches'])] + $x, $personas);
        $diario = ['fechas' => $fechas, 'personas' => $personas, 'total' => array_map(fn ($i) => array_sum(array_column(array_column($personas, 'noches'), $i)), array_keys($fechas)),
            'habitaciones' => collect($tipos)->keys()->filter(fn ($t) => $noches->contains('tipo', $t))->map(fn ($t) => ['tipo' => $t, 'concepto' => $tipos[$t][0], 'noches' => array_map(fn ($f) => ($de = $noches->filter(fn ($x) => $x->tipo === $t && $x->fecha->toDateString() === $f))->isEmpty() ? null : (int) $de->sum(fn ($x) => $pagadas[$x->id]), $fechas)])->values()->all(),
            'notas' => $noches->filter(fn ($x) => ! $x->valorizar || $x->conforme < $x->cantidad || $x->comentario !== null)->map(fn ($x) => "{$dia($x->fecha)} · {$pedidos[$x->pedido_hospedaje_id]->numero} · {$tipos[$x->tipo][0]}: {$x->conforme} de {$x->cantidad} conformes".($x->no_conformes ? ' (no conforme: '.implode(', ', $x->no_conformes).')' : '').($x->valorizar ? '' : ', NO SE VALORIZA').($x->comentario ? ". {$x->comentario}" : ''))->values()->all()];

        return ['hoja' => ['desde' => $a, 'hasta' => $b, 'simbolo' => $moneda['simbolo'] ?? 'S/', 'moneda' => $moneda['moneda'] ?? 'PEN', 'igv_pct' => Cotizacion::IGV * 100, 'resumen' => $resumen, 'pie' => $totales, 'noches_pagadas' => (int) $pagadas->sum(), 'total' => $totales['actual']['pagar'], 'diario' => $diario,
            'pedidos' => $suyos->pluck('numero')->values()->all()], 'avisos' => $avisos, 'errores' => $errores, 'ids' => $noches->pluck('id')->all(), 'moneda_id' => $moneda['moneda_id'] ?? null];
    }

    /** El precio por noche sin IGV, con los decimales que hacen falta para que cantidad × precio dé el monto. */
    private static function sinIgv(array $x): string
    {
        return $x['incluye_igv'] ? bcdiv($x['precio'], bcadd('1', (string) Cotizacion::IGV, 2), 8) : $x['precio'];
    }

    /** @return array{sin_igv: string, con_igv: string} con_igv solo vale si el precio lo incluye */
    private static function monto(?array $x, int $noches): array
    {
        $m = self::redondear(bcmul((string) $noches, $x['precio'] ?? '0', 6));

        return ['sin_igv' => ($x['incluye_igv'] ?? false) ? self::redondear(bcdiv($m, bcadd('1', (string) Cotizacion::IGV, 2), 8)) : $m, 'con_igv' => $m];
    }

    private static function redondear(string $n): string
    {
        return bcadd($n, '0.005', 2); // solo montos positivos
    }

    public static function previa(User|CuentaEmpleado $u, array $d): array
    {
        return self::visible(self::calcular(...self::eleccion($u, $d)));
    }

    /** @return array{0: Proyecto, 1: Proveedor, 2: Carbon, 3: Carbon} */
    private static function eleccion(User|CuentaEmpleado $u, array $d): array
    {
        $p = Proyecto::where('empresa_id', $u->empresa_id)->findOrFail($d['proyecto_id']);
        abort_unless(self::elabora($u, $p), 403, 'No elaboras la valorización de hospedaje de esa obra.');

        return [$p, Proveedor::where('empresa_id', $u->empresa_id)->findOrFail($d['proveedor_id']), ...self::periodo($d)];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private static function periodo(array $d): array
    {
        [$desde, $hasta] = [Carbon::parse($d['desde']), Carbon::parse($d['hasta'])];
        $desde->diffInDays($hasta) < self::MAX_NOCHES || self::error('hasta', 'Una valorización va hasta '.self::MAX_NOCHES.' noches.');
        $d['hasta'] < PedidosAlimentacion::hoy() || self::error('hasta', 'Elige hasta una noche que ya pasó (ayer o antes).');

        return [$desde, $hasta];
    }

    // ───────────────────────── Enviar y decidir ─────────────────────────

    /** $d['total']: el que tenía a la vista; si cambió, se vuelve a mirar. */
    public static function enviar(User|CuentaEmpleado $u, array $d): Val
    {
        [$p, $prov, $desde, $hasta] = self::eleccion($u, $d);

        return DB::transaction(function () use ($u, $p, $prov, $desde, $hasta, $d) {
            Proyecto::whereKey($p->id)->lockForUpdate()->first();
            $de = fn () => Val::where('proyecto_id', $p->id)->where('proveedor_id', $prov->id);
            abort_if($de()->whereIn('estado', Val::ABIERTAS)->exists(), 409, 'Ya hay una valorización sin terminar de esa obra y hotel. Termínala primero.');
            $v = (new Val)->forceFill(['empresa_id' => $p->empresa_id, 'proyecto_id' => $p->id, 'proveedor_id' => $prov->id, 'numero' => 1 + (int) $de()->max('numero'), 'version' => 0, 'historia' => []]);

            return self::mandar($u, $v, $p, $prov, $desde, $hasta, $d['total']);
        });
    }

    /** Se pueden cambiar las fechas al corregirla. */
    public static function reenviar(User|CuentaEmpleado $u, int $id, int $version, array $d): Val
    {
        return DB::transaction(function () use ($u, $id, $version, $d) {
            $v = self::bloqueada($u, $id, $version);
            abort_unless(in_array($v->estado, Val::POR_CORREGIR, true), 409, 'Esta valorización ya se envió.');
            abort_unless(self::elabora($u, $v->proyecto), 403, 'No elaboras la valorización de hospedaje de esa obra.');

            return self::mandar($u, $v, $v->proyecto, $v->proveedor, ...[...self::periodo($d), $d['total']]);
        });
    }

    private static function mandar(User|CuentaEmpleado $u, Val $v, Proyecto $p, Proveedor $prov, Carbon $desde, Carbon $hasta, string $total): Val
    {
        $x = self::calcular($p, $prov, $desde, $hasta, true);
        if ($x['errores'] !== []) {
            self::error('hoja', $x['errores'][0]);
        }
        abort_if(bccomp($x['hoja']['total'], $total, 2) !== 0, 409, 'Las noches o los precios cambiaron mientras la veías. Ábrela otra vez.');
        $opcion = HospedajeFlujo::valorizacionDe($p);
        $papel = HospedajeFlujo::VALORIZACION[$opcion]['aprueba'];
        if (Papel::personas($papel, $p)->isEmpty()) {
            self::error('hoja', 'Nadie puede aprobarla como '.Papel::NOMBRES[$papel].': falta una persona con acceso.');
        }
        $hoja = $x['hoja'] + ['proveedor' => $prov->razon_social, 'ruc' => $prov->ruc];
        $quien = ValorizacionesAlimentacion::nombre($u);
        self::paso($v, $v->exists ? 'Corregida y enviada' : 'Enviada', $quien);
        $v->forceFill(['estado' => 'enviada', 'opcion' => $opcion, 'hoja' => $hoja, 'total' => $hoja['total'], 'moneda_id' => $x['moneda_id'], 'desde' => $hoja['desde'], 'hasta' => $hoja['hasta'], 'elaborado_nombre' => mb_strtoupper($quien), 'enviada_en' => now(),
            'motivo' => null, 'aprobada_nombre' => null, 'aprobada_en' => null, 'version' => $v->version + 1])->save();
        PedidoHospedajeNoche::whereIn('id', $x['ids'])->update(['valorizacion_hospedaje_id' => $v->id]);

        return $v;
    }

    public static function aprobar(User|CuentaEmpleado $u, int $id, int $version): void
    {
        DB::transaction(function () use ($u, $id, $version) {
            $v = self::porDecidir($u, $id, $version);
            self::paso($v, 'Aprobada', $quien = ValorizacionesAlimentacion::nombre($u));
            $v->forceFill(['estado' => 'aprobada', 'aprobada_nombre' => mb_strtoupper($quien), 'aprobada_en' => now(), 'version' => $v->version + 1])->save();
        });
    }

    public static function devolver(User|CuentaEmpleado $u, int $id, int $version, string $motivo): void
    {
        DB::transaction(fn () => self::soltar(self::porDecidir($u, $id, $version), 'devuelta', 'Devuelta', ValorizacionesAlimentacion::nombre($u), $motivo));
    }

    /** El gerente anula la última aprobada; quien la elabora descarta una devuelta u observada. */
    public static function anular(User|CuentaEmpleado $u, int $id, int $version, string $motivo): void
    {
        DB::transaction(function () use ($u, $id, $version, $motivo) {
            Proyecto::whereKey(self::uno($u, $id)->proyecto_id)->lockForUpdate()->first(); // que no envíen otra mientras tanto
            $v = self::bloqueada($u, $id, $version);
            abort_if(in_array($v->estado, ['enviada', 'anulada'], true), 409, $v->estado === 'anulada' ? 'Ya estaba anulada.' : 'Está por aprobar: primero deben devolverla.');
            abort_unless($v->estado === 'aprobada' ? $u instanceof User && $u->esGerente() : self::leToca($u, $v), 403, $v->estado === 'aprobada' ? 'La anula el gerente.' : 'La descarta quien la elabora.');
            abort_if(self::tieneSiguiente($v), 409, 'Hay una valorización posterior que ya la suma en su acumulado. Anula primero la última.');
            $orden = $v->ordenVigente();
            abort_if($orden !== null, 409, 'Ya tiene la orden '.$orden?->numeroConTipo().'. Primero Logística debe anular esa orden.');
            self::soltar($v, 'anulada', 'Anulada', ValorizacionesAlimentacion::nombre($u), $motivo);
        });
    }

    private static function soltar(Val $v, string $estado, string $accion, string $quien, string $motivo): void
    {
        $v->noches()->update(['valorizacion_hospedaje_id' => null]);
        self::paso($v, $accion, $quien, $motivo);
        $v->forceFill(['estado' => $estado, 'motivo' => $motivo, 'version' => $v->version + 1])->save();
    }

    private static function porDecidir(User|CuentaEmpleado $u, int $id, int $version): Val
    {
        $v = self::bloqueada($u, $id, $version);
        abort_unless($v->estado === 'enviada', 409, 'Esta valorización ya no está por aprobar.');
        abort_unless(self::leToca($u, $v), 403, 'La aprueba: '.Papel::NOMBRES[HospedajeFlujo::VALORIZACION[$v->opcion]['aprueba']].'.');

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

    // ───────────────────────── El hotel ─────────────────────────

    /** Las que le aprobaron; la observada la ve hasta que se la corrijan. */
    public static function delProveedor(Proveedor $prov): array
    {
        $todas = Val::where('proveedor_id', $prov->id)->whereNotNull('aprobada_en')->with(['proyecto', 'ordenes.tipoOrden'])->orderByDesc('hasta')->orderByDesc('id')->get();

        return ['data' => $todas->map(fn (Val $v) => ['id' => $v->id, 'numero' => $v->numero_texto, 'obra' => "{$v->proyecto->codigo} — {$v->proyecto->nombre}", 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(), 'noches' => $v->hoja['noches_pagadas'], 'simbolo' => $v->hoja['simbolo'], 'total' => $v->total, 'hoja' => $v->hoja, 'version' => $v->version,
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
                // La observada vuelve a calcularse: no puede haber otra encima que ya la sume.
                abort_if(self::tieneSiguiente($v), 409, 'Ya hay una valorización posterior. Escribe a la empresa por «Chats» para corregir esta.');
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
