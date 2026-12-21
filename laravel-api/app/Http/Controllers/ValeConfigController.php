<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\FormatoVale;
use App\Models\Proyecto;
use App\Models\ValeFlujo;
use App\Services\AprobacionPrecios;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Configuración de los vales de almacén:
 * - «Flujo de vales»: el administrador corporativo elige, por proyecto o
 *   adicional y por tipo de vale, si necesita autorización y de qué área es
 *   quien autoriza (/empleado/flujo-vales). El gerente lo ve
 *   (/staff/flujo-vales).
 * - «Formato de vales»: el gerente fija la versión y la fecha de
 *   aprobación del formato impreso (/staff/formato-vales).
 */
class ValeConfigController extends Controller
{
    /** Todos los proyectos y adicionales con su flujo de salida y de entrada. */
    public function flujos(Request $request)
    {
        $actor = $request->user();
        $puedeEditar = $actor instanceof CuentaEmpleado;
        if ($puedeEditar) {
            $this->administrador($actor);
        }
        $empresaId = $actor->empresa_id;
        $proyectos = Proyecto::where('empresa_id', $empresaId)
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
        $padres = $proyectos->pluck('codigo', 'id');
        $flujos = ValeFlujo::where('empresa_id', $empresaId)->get()->groupBy('proyecto_id');
        $areas = ValeFlujo::areasQueAutorizan($empresaId)->orderByRaw("CASE tipo WHEN 'proyecto' THEN 1 ELSE 2 END")->orderBy('nombre')->get()->keyBy('id');

        return response()->json([
            'puede_editar' => $puedeEditar,
            'tipos' => collect(ValeFlujo::TIPOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'areas' => $areas->map(fn (Area $a) => ['id' => $a->id, 'nombre' => $a->nombre, 'tipo' => $a->tipo])->values(),
            'proyectos' => $proyectos->map(function (Proyecto $p) use ($flujos, $areas, $padres) {
                $suyos = ($flujos[$p->id] ?? collect())->keyBy('tipo');
                $porTipo = [];
                foreach (array_keys(ValeFlujo::TIPOS) as $tipo) {
                    $f = $suyos->get($tipo);
                    $area = $f?->area_id ? $areas->get($f->area_id) ?? Area::find($f->area_id) : null;
                    $porTipo[$tipo] = [
                        'area_id' => $area?->id,
                        'area' => $area?->nombre,
                        // Quiénes autorizarían hoy (para avisar si nadie ocupa esa área).
                        'autorizadores' => $area ? ValeFlujo::empleadosDelArea($area, $p)->orderBy('nombre_completo')->pluck('nombre_completo')->values() : [],
                        'actualizado_nombre' => $f?->actualizado_nombre,
                        'actualizado_en' => $f?->updated_at?->toIso8601String(),
                    ];
                }

                return PresupuestoController::proyecto($p, $padres[$p->proyecto_padre_id] ?? null) + ['flujos' => $porTipo];
            })->values(),
        ]);
    }

    /** El administrador corporativo cambia el flujo de un tipo de vale de un proyecto. */
    public function guardarFlujo(Request $request, Proyecto $proyecto)
    {
        $quien = $this->administrador($request->user());
        abort_unless($proyecto->empresa_id === $quien->empresa_id, 404);
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(ValeFlujo::TIPOS))],
            'area_id' => ['nullable', 'integer'],
        ], ['tipo.*' => 'Elige el tipo de vale.']);
        $f = ValeFlujo::configurar($quien, $proyecto, $datos['tipo'], $datos['area_id'] ?? null);
        $area = $f->area_id ? Area::find($f->area_id) : null;

        return response()->json([
            'tipo' => $f->tipo,
            'area_id' => $area?->id,
            'area' => $area?->nombre,
            'autorizadores' => $area ? ValeFlujo::empleadosDelArea($area, $proyecto)->orderBy('nombre_completo')->pluck('nombre_completo')->values() : [],
            'actualizado_nombre' => $f->actualizado_nombre,
            'actualizado_en' => $f->updated_at?->toIso8601String(),
        ]);
    }

    /** Versión y fecha de aprobación de cada formato de vale (gerente). */
    public function formatos(Request $request)
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403);

        return response()->json([
            'data' => collect(array_keys(ValeFlujo::TIPOS))->map(fn ($t) => FormatoVale::de($empresaId, $t))->values(),
        ]);
    }

    /** formatos: [{ tipo, version, fecha_aprobacion }] */
    public function guardarFormatos(Request $request)
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403);
        $request->validate(['formatos' => ['required', 'array', 'min:1'], 'formatos.*' => ['array']]);
        DB::transaction(function () use ($request, $empresaId) {
            foreach ($request->input('formatos') as $i => $f) {
                try {
                    FormatoVale::guardar($empresaId, (string) ($f['tipo'] ?? ''), $f['version'] ?? null, $f['fecha_aprobacion'] ?? null);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $c) => ["formatos.$i.$c" => $m])->all());
                }
            }
        });

        return $this->formatos($request);
    }

    /** Solo el administrador corporativo configura el flujo. */
    private function administrador($actor): Empleado
    {
        abort_unless($actor instanceof CuentaEmpleado, 403);
        $e = AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->first();
        abort_unless($e, 403, 'Solo el administrador corporativo configura el flujo de los vales.');

        return $e;
    }
}
