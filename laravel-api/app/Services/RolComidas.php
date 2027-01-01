<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\PedidoAlimentacion;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Rol de comidas» de un pedido de alimentación: el proveedor escribe qué
 * dará en cada comida que le pidieron y lo envía; lo aprueba o lo observa el
 * administrador de la obra (en un adicional sin administrador, el de su obra
 * principal) y, si no hay, el administrador corporativo. Observado, el
 * proveedor lo corrige y lo envía otra vez.
 */
class RolComidas
{
    public const POR_PAGINA = 30;

    /** Los que el proveedor puede escribir. */
    public const ABIERTOS = ['por_llenar', 'observado'];

    // ───────────────────────── Quién aprueba ─────────────────────────

    /** Los que aprueban el rol en esa obra. @return Collection<int, Empleado> */
    public static function aprobadores(Proyecto $p): Collection
    {
        foreach (array_filter([$p->id, $p->proyecto_padre_id]) as $id) {
            if (($de = AprobacionOrdenes::administradoresDeObra($p->empresa_id, $id)->get())->isNotEmpty()) {
                return $de;
            }
        }

        return AprobacionPrecios::administradoresCorporativos($p->empresa_id)->get();
    }

    private static function aprobador(CuentaEmpleado $c, Proyecto $p): ?Empleado
    {
        return self::aprobadores($p)->firstWhere('cuenta_empleado_id', $c->id);
    }

    /** Cuántos roles esperan su aprobación (el número del menú). */
    public static function pendientes(CuentaEmpleado $c): int
    {
        $n = PedidoAlimentacion::where('empresa_id', $c->empresa_id)->whereNull('anulado_en')->where('rol_estado', 'enviado')->selectRaw('proyecto_id, count(*) as n')->groupBy('proyecto_id')->pluck('n', 'proyecto_id');

        return (int) Proyecto::whereIn('id', $n->keys())->get()->filter(fn ($p) => self::aprobador($c, $p) !== null)->sum(fn ($p) => $n[$p->id]);
    }

    /** El rol de un pedido. Con $aprobadores (de su obra) dice además quién lo revisa. */
    public static function datos(PedidoAlimentacion $p, User|CuentaEmpleado|null $u = null, ?Collection $aprobadores = null): array
    {
        return ['estado' => $p->rol_estado, 'platos' => self::porDia($p), 'enviado_en' => $p->rol_enviado_en?->toIso8601String(), 'revisado_nombre' => $p->rol_revisado_nombre, 'revisado_en' => $p->rol_revisado_en?->toIso8601String(), 'motivo' => $p->rol_motivo]
            + ($aprobadores === null ? [] : ['aprueban' => $aprobadores->pluck('nombre_completo')->map(fn ($n) => mb_strtoupper($n))->unique()->values(),
                'decide' => $u instanceof CuentaEmpleado && $p->anulado_en === null && in_array($p->rol_estado, ['enviado', 'aprobado'], true) && $aprobadores->contains('cuenta_empleado_id', $u->id)]);
    }

    /** Cada día del pedido con lo que dará; null donde no se pidió esa comida. */
    private static function porDia(PedidoAlimentacion $p): array
    {
        return array_map(function ($d) use ($p) {
            $x = ['fecha' => $d['fecha']];
            foreach (array_keys(PedidoAlimentacion::COMIDAS) as $c) {
                $x[$c] = $d[$c] > 0 ? $p->rol_platos["{$d['fecha']}|$c"] ?? '' : null;
            }

            return $x;
        }, PedidosAlimentacion::porDia($p));
    }

    /** Las comidas que se pidieron: «fecha|comida». */
    private static function pedidas(PedidoAlimentacion $p): array
    {
        return $p->dias->map(fn ($d) => "{$d->fecha->toDateString()}|{$d->comida}")->all();
    }

    // ───────────────────────── Aprobar ─────────────────────────

    /** @param ?string $enviadoEn el envío que tenía a la vista; $motivo null = aprobar */
    public static function decidir(CuentaEmpleado $c, int $id, string $enviadoEn, ?string $motivo): void
    {
        DB::transaction(function () use ($c, $id, $enviadoEn, $motivo) {
            $p = PedidoAlimentacion::lockForUpdate()->find(PedidosAlimentacion::uno($c, $id)->id);
            $quien = self::aprobador($c, $p->proyecto) ?? abort(403, 'El rol lo aprueba el administrador de la obra.');
            abort_if($p->anulado_en !== null, 409, 'Ese pedido está anulado.');
            // Un rol ya aprobado todavía se puede observar.
            abort_unless(in_array($p->rol_estado, $motivo === null ? ['enviado'] : ['enviado', 'aprobado'], true) && $p->rol_enviado_en->equalTo(Carbon::parse($enviadoEn)), 409, 'El rol cambió mientras lo veías. Ábrelo otra vez.');
            $p->forceFill(['rol_estado' => $motivo === null ? 'aprobado' : 'observado', 'rol_motivo' => $motivo, 'rol_revisado_nombre' => mb_strtoupper($quien->nombre_completo), 'rol_revisado_en' => now()])->save();
        });
    }

    // ───────────────────────── Si cambia el pedido ─────────────────────────

    /** Al modificar el pedido: fuera las comidas que ya no se piden; si falta alguna, el rol enviado vuelve al proveedor. */
    public static function alCambiarPedido(PedidoAlimentacion $p, int $proveedorAntes, string $quien): void
    {
        if ($p->proveedor_id !== $proveedorAntes) {
            if ($p->rol_estado !== 'por_llenar') {
                throw ValidationException::withMessages(['proveedor_id' => ['Ese proveedor ya envió su rol de comidas. Para cambiar de proveedor, anula este pedido y haz otro.']]);
            }
            $p->forceFill(['rol_platos' => null])->save();

            return;
        }
        $pedidas = self::pedidas($p->load('dias'));
        $quedan = array_intersect_key($p->rol_platos ?? [], array_flip($pedidas));
        $faltan = count(array_diff($pedidas, array_keys($quedan)));
        $p->forceFill(['rol_platos' => $quedan ?: null]);
        if ($faltan > 0 && in_array($p->rol_estado, ['enviado', 'aprobado'], true)) {
            $p->forceFill(['rol_estado' => 'observado', 'rol_motivo' => 'EL PEDIDO CAMBIÓ: FALTA ESCRIBIR '.($faltan === 1 ? '1 COMIDA.' : "$faltan COMIDAS."), 'rol_revisado_nombre' => $quien, 'rol_revisado_en' => now()]);
        }
        $p->save();
    }

    // ───────────────────────── El proveedor ─────────────────────────

    /** Sus pedidos. $porLlenar: solo los que esperan que escriba el rol. */
    public static function delProveedor(Proveedor $prov, bool $porLlenar, int $pagina): array
    {
        $base = fn () => PedidoAlimentacion::where('proveedor_id', $prov->id);
        $abiertos = fn () => $base()->whereNull('anulado_en')->whereIn('rol_estado', self::ABIERTOS);
        $q = $porLlenar ? $abiertos : $base;
        $total = $q()->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));

        return ['data' => $q()->with(['dias', 'proyecto:id,codigo,nombre'])->orderByDesc('desde')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get()->map(fn ($p) => self::filaProveedor($p))->values(),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'resumen' => ['por_llenar' => $abiertos()->count(), 'todos' => $base()->count()]];
    }

    public static function unoDelProveedor(Proveedor $prov, int $id): PedidoAlimentacion
    {
        return PedidoAlimentacion::where('proveedor_id', $prov->id)->find($id) ?? abort(404, 'Ese pedido no existe o ya no es tuyo.');
    }

    private static function filaProveedor(PedidoAlimentacion $p): array
    {
        return ['id' => $p->id, 'numero' => $p->numero, 'obra' => "{$p->proyecto->codigo} — {$p->proyecto->nombre}", 'solicitante' => $p->solicitante_nombre, 'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString(), 'semana' => $p->semana, 'mes' => $p->mes,
            'totales' => PedidosAlimentacion::totales($p), 'dias' => PedidosAlimentacion::porDia($p), 'observaciones' => ['desayuno' => $p->obs_desayuno, 'almuerzo' => $p->obs_almuerzo, 'cena' => $p->obs_cena],
            'anulado_motivo' => $p->anulado_motivo, 'escribe' => $p->anulado_en === null && in_array($p->rol_estado, self::ABIERTOS, true), 'rol' => self::datos($p), 'conformidad' => ConformidadComidas::datos($p)];
    }

    /** @param array<string, ?string> $platos «fecha|comida» => qué dará */
    public static function escribir(Proveedor $prov, int $id, array $platos, bool $enviar): void
    {
        DB::transaction(function () use ($prov, $id, $platos, $enviar) {
            $p = PedidoAlimentacion::lockForUpdate()->find(self::unoDelProveedor($prov, $id)->id);
            abort_if($p->proveedor_id !== $prov->id, 404);
            abort_if($p->anulado_en !== null, 409, 'Ese pedido está anulado.');
            abort_unless(in_array($p->rol_estado, self::ABIERTOS, true), 409, 'Ese rol ya fue enviado.');
            $pedidas = self::pedidas($p);
            $platos = array_filter(array_map(fn ($t) => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $t ?? ''))), $platos), fn ($t) => $t !== '');
            if (array_diff(array_keys($platos), $pedidas)) {
                abort(409, 'El pedido cambió mientras escribías. Ábrelo otra vez.');
            }
            $faltan = count($pedidas) - count($platos);
            if ($enviar && $faltan > 0) {
                throw ValidationException::withMessages(['platos' => [$faltan === 1 ? 'Falta escribir 1 comida.' : "Falta escribir $faltan comidas."]]);
            }
            ksort($platos);
            $p->forceFill(['rol_platos' => $platos ?: null] + ($enviar ? ['rol_estado' => 'enviado', 'rol_enviado_en' => now(), 'rol_motivo' => null, 'rol_revisado_nombre' => null, 'rol_revisado_en' => null] : []))->save();
        });
    }
}
