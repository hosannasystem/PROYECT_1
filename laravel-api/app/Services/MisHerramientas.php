<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Empleado;
use App\Models\Tareo;
use App\Models\Trabajador;
use App\Models\TrasladoAlmacenSalida;
use App\Models\ValeEntrada;
use App\Models\ValeSalida;
use App\Models\ValeSalidaResponsable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Mis herramientas» de quien entró (trabajador o staff): lo que recibió con
 * vales RETORNABLES en todas las obras de su empresa. Se le reconoce por su
 * DNI: si estuvo en varias obras, o fue trabajador y luego staff, sale todo
 * junto. Solo ver: la devolución la hace su área con un vale de entrada.
 */
class MisHerramientas
{
    /** @return array{a_cargo: array<int, array<string, mixed>>, devuelto: array<int, array<string, mixed>>, resumen: array<string, mixed>, hoy: string} */
    public static function de(CuentaTrabajador|CuentaEmpleado $cuenta): array
    {
        [$trabajadores, $empleados] = self::registros($cuenta);
        $aCargo = ValeEntrada::pendientesDe(ValeSalida::where('empresa_id', $cuenta->empresa_id), $trabajadores, true, $empleados);

        return [
            // Lo más atrasado primero; luego, lo que se devuelve antes.
            'a_cargo' => $aCargo->sortBy([['dias_atraso', 'desc'], ['fecha_devolucion', 'asc'], ['descripcion', 'asc']])
                ->map(fn ($f) => collect($f)->only(['vale_salida_responsable_id', 'vale_numero', 'proyecto', 'almacen', 'area', 'codigo', 'descripcion', 'unidad', 'codigo_inventario',
                    'es_reposicion', 'fecha_entrega', 'fecha_devolucion', 'entregado', 'devuelto', 'en_tramite', 'tiene', 'por_devolver', 'dias_atraso'])->all())->values()->all(),
            'devuelto' => self::devuelto($cuenta->empresa_id, $trabajadores, $empleados)->all(),
            'resumen' => [
                'herramientas' => $aCargo->count(),
                'por_devolver' => round($aCargo->sum('por_devolver'), 3),
                'en_tramite' => round($aCargo->sum('en_tramite'), 3),
                'vencidas' => $aCargo->where('dias_atraso', '>', 0)->count(),
            ],
            'hoy' => Tareo::hoy()->toDateString(),
        ];
    }

    /** ¿Recibió alguna vez algo con un vale retornable? */
    public static function tieneAlgo(CuentaTrabajador|CuentaEmpleado $cuenta): bool
    {
        [$trabajadores, $empleados] = self::registros($cuenta);

        return ValeSalidaResponsable::where('cantidad_entregada', '>', 0)
            ->where(fn ($q) => $q->whereIn('trabajador_id', $trabajadores)->orWhereIn('empleado_id', $empleados))->exists();
    }

    /** Lo que el almacén ya recibió de vuelta, lo último primero, con la condición en que lo anotó. */
    private static function devuelto(int $empresaId, array $trabajadores, array $empleados): Collection
    {
        return DB::table('vale_entrada_items as ei')
            ->join('vales_entrada as e', 'e.id', '=', 'ei.vale_entrada_id')
            ->join('vale_salida_responsables as r', 'r.id', '=', 'ei.vale_salida_responsable_id')
            ->join('vale_salida_items as i', 'i.id', '=', 'ei.vale_salida_item_id')
            ->join('vales_salida as v', 'v.id', '=', 'e.vale_salida_id')
            ->join('proyectos as p', 'p.id', '=', 'e.proyecto_id')
            ->join('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->where('e.empresa_id', $empresaId)->where('e.estado', ValeEntrada::RECIBIDO)->where('ei.cantidad_recibida', '>', 0)
            ->where(fn ($q) => $q->whereIn('r.trabajador_id', $trabajadores)->orWhereIn('r.empleado_id', $empleados))
            ->orderByDesc('e.fecha_devolucion')->orderByDesc('ei.id')
            ->get(['ei.id', 'e.fecha_devolucion as fecha', 'i.descripcion', 'i.codigo_inventario', 'ei.cantidad_recibida', 'ei.condicion', 'p.codigo as proyecto',
                'v.correlativo', 'v.anio', DB::raw('COALESCE(u.abreviatura, u.nombre) as unidad')])
            ->map(fn ($f) => [
                'id' => (int) $f->id,
                'fecha' => $f->fecha,
                'descripcion' => $f->descripcion,
                'codigo_inventario' => $f->codigo_inventario,
                'cantidad' => (float) $f->cantidad_recibida,
                'unidad' => $f->unidad,
                'proyecto' => $f->proyecto,
                'vale_numero' => str_pad((string) $f->correlativo, 4, '0', STR_PAD_LEFT).'-'.$f->anio,
                'condicion' => $f->condicion,
                'condicion_texto' => TrasladoAlmacenSalida::CONDICIONES[$f->condicion] ?? $f->condicion,
            ]);
    }

    /**
     * Sus registros en la empresa, activos o no: como trabajador y como staff.
     *
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private static function registros(CuentaTrabajador|CuentaEmpleado $cuenta): array
    {
        $propios = $cuenta instanceof CuentaEmpleado ? $cuenta->empleados()->get(['id', 'dni']) : collect();
        $dnis = $cuenta instanceof CuentaEmpleado ? $propios->pluck('dni')->filter()->unique()->values()->all() : [$cuenta->numero_documento];

        return [
            Trabajador::where('empresa_id', $cuenta->empresa_id)->whereIn('dni', $dnis)->pluck('id')->all(),
            Empleado::where('empresa_id', $cuenta->empresa_id)->whereIn('dni', $dnis)->pluck('id')->merge($propios->pluck('id'))->unique()->values()->all(),
        ];
    }
}
