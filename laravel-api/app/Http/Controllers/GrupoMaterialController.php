<?php

namespace App\Http\Controllers;

use App\Models\GrupoMaterial;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grupos de material de la empresa (para ordenar el catálogo de
 * materiales). Los administran los empleados cuya área tiene el módulo
 * Logística (rutas /empleado). Cada uno solo ve y toca los de su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 * La lista va ordenada por nombre.
 */
class GrupoMaterialController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(['data' => $this->lista($this->empresaDelUsuario($request))]);
    }

    /**
     * Guarda de una vez las filas nuevas (sin `id`) y las corregidas (con
     * `id`). Devuelve la lista al día.
     */
    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        $data = $request->validate([
            'filas' => ['required', 'array', 'min:1', 'max:100'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.nombre' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.nombre.distinct' => 'Este nombre está repetido en la lista.',
        ], [
            'filas.*.nombre' => 'grupo',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian nombre, la regla de «no repetir»
                // chocaría a mitad de camino: primero un nombre provisional.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill(['nombre' => "TMP{$fila['id']}"])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $grupo = isset($fila['id']) ? $existentes->get($fila['id']) : new GrupoMaterial;
                    $grupo->fill(collect($fila)->except('id')->all());
                    $grupo->empresa_id = $empresaId;
                    $grupo->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'grupos_material_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un nombre quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->lista($empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        return GrupoMaterial::where('empresa_id', $empresaId)->orderBy('nombre')->orderBy('id')->get();
    }

    /** Nombre en mayúsculas, sin espacios de más. Sin estado: no se toca. */
    private function normalizar(array $fila): array
    {
        $fila['nombre'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($fila['nombre'])));
        if (! array_key_exists('activo', $fila) || $fila['activo'] === null) {
            unset($fila['activo']);
        } else {
            $fila['activo'] = (bool) $fila['activo'];
        }

        return $fila;
    }

    /**
     * Reglas que miran la base de datos: las filas corregidas deben ser de
     * la empresa; el nombre no puede usarlo otro grupo de la empresa que no
     * esté en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = GrupoMaterial::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otros = GrupoMaterial::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otro = $otros->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["El grupo {$fila['nombre']} ya existe".($otro->activo ? '.' : ' (está inactivo: actívalo en vez de crearlo de nuevo).')];
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $existentes;
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar grupos de material.');

        return $empresaId;
    }
}
