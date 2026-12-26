<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\EquipoAsignacion;
use App\Models\EquipoReporte;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Reporte en trabajo»: el operador reporta qué le pasó al equipo que maneja
 * (descripción, unidad y cantidad). Lo corrige o lo borra mientras nadie lo
 * atienda; lo atiende quien digita en el área de equipos.
 */
class ReportesEquipos
{
    /** Los que faltan atender y los de los últimos 60 días. */
    public static function delProyecto(Proyecto $p): Collection
    {
        return self::recientes(EquipoReporte::where('proyecto_id', $p->id));
    }

    public static function deCuenta(CuentaTrabajador $cuenta): Collection
    {
        return self::recientes(EquipoReporte::deCuenta($cuenta));
    }

    private static function recientes($consulta): Collection
    {
        $desde = date('Y-m-d', strtotime(ActividadesControl::hoy().' -60 day'));

        return $consulta->where(fn ($q) => $q->whereNull('atendido_en')->orWhere('fecha', '>=', $desde))
            ->orderByRaw('atendido_en IS NOT NULL')->orderByDesc('id')->get()->map->paraLista();
    }

    public static function reportar(CuentaTrabajador $cuenta, EquipoAsignacion $a, mixed $items): EquipoReporte
    {
        if (! OperadoresEquipos::pendientesDe($cuenta)->whereKey($a->id)->exists()) {
            throw ValidationException::withMessages(['asignacion_id' => 'Este equipo ya no está a tu cargo. Recarga la página.']);
        }
        $r = new EquipoReporte;
        $r->empresa_id = $a->empresa_id;
        $r->proyecto_id = $a->proyecto_id;
        $r->equipo_id = $a->equipo_id;
        $r->equipo_asignacion_id = $a->id;
        $r->equipo_nombre = PartesEquipos::nombreEquipo($a->equipo);
        $r->equipo_codigo = $a->equipo->codigo;
        $r->operador = $a->nombre_completo;
        $r->fecha = ActividadesControl::hoy();
        $r->items = self::leer($items);
        $r->save();

        return $r;
    }

    public static function corregir(EquipoReporte $reporte, mixed $items, mixed $version): void
    {
        self::pendiente($reporte, $version, fn (EquipoReporte $r) => $r->forceFill(['items' => self::leer($items), 'version' => $r->version + 1])->save());
    }

    public static function borrar(EquipoReporte $reporte): void
    {
        self::pendiente($reporte, null, fn (EquipoReporte $r) => $r->delete());
    }

    public static function atender(CuentaEmpleado $quien, EquipoReporte $reporte, mixed $respuesta, mixed $version): void
    {
        $errores = [];
        $respuesta = PartesEquipos::texto($respuesta, 500, 'respuesta', $errores);
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        self::pendiente($reporte, $version ?? 0, fn (EquipoReporte $r) => $r->forceFill([
            'atendido_en' => now(), 'atendido_nombre' => $quien->nombreCompleto(), 'respuesta' => $respuesta, 'version' => $r->version + 1,
        ])->save());
    }

    /** Solo mientras nadie lo atienda, y sobre lo que se vio (version; null = no importa). */
    private static function pendiente(EquipoReporte $reporte, mixed $version, callable $hacer): void
    {
        DB::transaction(function () use ($reporte, $version, $hacer) {
            $r = EquipoReporte::whereKey($reporte->id)->lockForUpdate()->firstOrFail();
            if ($r->atendido_en) {
                throw ValidationException::withMessages(['reporte' => "Este reporte ya lo atendió {$r->atendido_nombre}. Recarga la página."]);
            }
            if ($version !== null && (! is_numeric($version) || (int) $version !== $r->version)) {
                throw ValidationException::withMessages(['reporte' => 'Este reporte cambió mientras lo tenías abierto. Recarga la página.']);
            }
            $hacer($r);
        });
    }

    private static function leer(mixed $items): array
    {
        $errores = [];
        $r = PartesEquipos::filas($items, 'items', $errores, function (array $f, string $campo) use (&$errores) {
            $x = [
                'descripcion' => PartesEquipos::texto($f['descripcion'] ?? null, 200, "$campo.descripcion", $errores, true),
                'unidad' => PartesEquipos::texto($f['unidad'] ?? null, 20, "$campo.unidad", $errores, true),
                'cantidad' => PartesEquipos::numero($f['cantidad'] ?? null, 99999, "$campo.cantidad", $errores),
            ];
            foreach (['descripcion', 'unidad'] as $c) {
                if ($x[$c] === null) {
                    $errores["$campo.$c"] ??= 'Falta.';
                }
            }
            if (! ($x['cantidad'] > 0)) {
                $errores["$campo.cantidad"] ??= 'Falta.';
            }

            return $x;
        }, ['descripcion', 'cantidad']);
        if ($r === []) {
            $errores['items'] ??= 'Agrega al menos un ítem: qué le pasó al equipo.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $r;
    }
}
