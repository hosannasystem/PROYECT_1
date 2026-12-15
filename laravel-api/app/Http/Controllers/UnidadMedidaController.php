<?php

namespace App\Http\Controllers;

use App\Models\UnidadMedida;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unidades de medida de la empresa (para el catálogo de materiales). Las
 * administran los empleados cuya área tiene el módulo Logística (rutas
 * /empleado). Cada uno solo ve y toca las de su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 */
class UnidadMedidaController extends Controller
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

        return response()->json(['data' => $this->guardar($request, $empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        return UnidadMedida::where('empresa_id', $empresaId)->orderBy('id')->get();
    }

    private function guardar(Request $request, int $empresaId): Collection
    {
        $data = $request->validate([
            'filas' => ['required', 'array', 'min:1', 'max:100'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.nombre' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'filas.*.abreviatura' => ['required', 'string', 'max:10', 'regex:/^\s*[A-Za-z0-9]+\s*$/', 'distinct:ignore_case'],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.nombre.distinct' => 'Este nombre está repetido en la lista.',
            'filas.*.abreviatura.distinct' => 'Esta abreviatura está repetida en la lista.',
            'filas.*.abreviatura.regex' => 'La abreviatura solo puede tener letras y números, sin espacios (ej.: UND).',
        ], [
            'filas.*.nombre' => 'nombre',
            'filas.*.abreviatura' => 'abreviatura',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian nombre o abreviatura, la regla de
                // «no repetir» chocaría a mitad de camino: primero se les pone
                // un valor provisional a las corregidas y luego el definitivo.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill([
                            'nombre' => "TMP{$fila['id']}",
                            'abreviatura' => "TMP{$fila['id']}",
                        ])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $unidad = isset($fila['id']) ? $existentes->get($fila['id']) : new UnidadMedida;
                    $unidad->fill(collect($fila)->except('id')->all());
                    $unidad->empresa_id = $empresaId;
                    $unidad->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'unidades_medida_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un nombre o abreviatura quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return $this->lista($empresaId);
    }

    /** Nombre y abreviatura en mayúsculas, sin espacios de más. Sin estado: no se toca. */
    private function normalizar(array $fila): array
    {
        $fila['nombre'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($fila['nombre'])));
        $fila['abreviatura'] = mb_strtoupper(trim($fila['abreviatura']));
        if (! array_key_exists('activo', $fila) || $fila['activo'] === null) {
            unset($fila['activo']);
        } else {
            $fila['activo'] = (bool) $fila['activo'];
        }

        return $fila;
    }

    /**
     * Reglas que miran la base de datos: las filas corregidas deben ser de
     * la empresa; nombre y abreviatura no pueden usarlos otras unidades de la
     * empresa que no estén en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = UnidadMedida::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otros = UnidadMedida::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otro = $otros->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["La unidad {$fila['nombre']} ya existe".($otro->activo ? '.' : ' (está inactiva: actívala en vez de crearla de nuevo).')];
            }
            if ($otro = $otros->firstWhere('abreviatura', $fila['abreviatura'])) {
                $errores["filas.$i.abreviatura"] = ["La abreviatura {$fila['abreviatura']} ya la usa {$otro->nombre}."];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar unidades de medida.');

        return $empresaId;
    }
}
