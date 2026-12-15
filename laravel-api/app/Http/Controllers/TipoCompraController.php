<?php

namespace App\Http\Controllers;

use App\Models\TipoCompra;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tipos de compra de la empresa. Los administran el gerente (permiso
 * tipos_compra.administrar, rutas /staff) y los empleados cuya área
 * tiene el módulo Administración (rutas /empleado). Cada uno solo ve y
 * toca los de su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 * La lista va ordenada por código.
 */
class TipoCompraController extends Controller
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
            'filas.*.codigo' => ['required', 'integer', 'min:0', 'max:'.TipoCompra::CODIGO_MAXIMO, 'distinct'],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.nombre.distinct' => 'Este nombre está repetido en la lista.',
            'filas.*.codigo.integer' => 'El código debe ser un número entero (ej.: 6).',
            'filas.*.codigo.min' => 'El código no puede ser negativo.',
            'filas.*.codigo.max' => 'El código puede ser como máximo '.TipoCompra::CODIGO_MAXIMO.'.',
            'filas.*.codigo.distinct' => 'Este código está repetido en la lista.',
        ], [
            'filas.*.nombre' => 'tipo de compra',
            'filas.*.codigo' => 'código',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian nombre o código, la regla de «no
                // repetir» chocaría a mitad de camino: primero se les pone un
                // valor provisional a las corregidas y luego el definitivo.
                // El código provisional queda por encima del máximo permitido.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill([
                            'nombre' => "TMP{$fila['id']}",
                            'codigo' => TipoCompra::CODIGO_MAXIMO + $fila['id'],
                        ])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $tipo = isset($fila['id']) ? $existentes->get($fila['id']) : new TipoCompra;
                    $tipo->fill(collect($fila)->except('id')->all());
                    $tipo->empresa_id = $empresaId;
                    $tipo->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'tipos_compra_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un nombre o código quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->lista($empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        return TipoCompra::where('empresa_id', $empresaId)->orderBy('codigo')->orderBy('id')->get();
    }

    /** Nombre en mayúsculas, sin espacios de más; código como número. Sin estado: no se toca. */
    private function normalizar(array $fila): array
    {
        $fila['nombre'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($fila['nombre'])));
        $fila['codigo'] = (int) $fila['codigo'];
        if (! array_key_exists('activo', $fila) || $fila['activo'] === null) {
            unset($fila['activo']);
        } else {
            $fila['activo'] = (bool) $fila['activo'];
        }

        return $fila;
    }

    /**
     * Reglas que miran la base de datos: las filas corregidas deben ser de
     * la empresa; nombre y código no pueden usarlos otros tipos de la
     * empresa que no estén en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = TipoCompra::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otras = TipoCompra::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otra = $otras->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["El tipo de compra {$fila['nombre']} ya existe".($otra->activo ? '.' : ' (está inactivo: actívalo en vez de crearlo de nuevo).')];
            }
            if ($otra = $otras->firstWhere('codigo', $fila['codigo'])) {
                $errores["filas.$i.codigo"] = ["El código {$fila['codigo']} ya lo usa {$otra->nombre}."];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar tipos de compra.');

        return $empresaId;
    }
}
