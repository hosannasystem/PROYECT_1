<?php

namespace App\Http\Controllers;

use App\Models\TipoComprobante;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tipos de comprobante de la empresa. Por ahora solo los administra el
 * gerente (permiso tipos_comprobante.administrar, rutas /staff); más
 * adelante los usarán Contabilidad y Logística. Cada uno solo ve y toca
 * los de su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 */
class TipoComprobanteController extends Controller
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
            'filas.*.nombre' => 'nombre',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian nombre, la regla de «no repetir»
                // chocaría a mitad de camino: primero se les pone un nombre
                // provisional a las corregidas y luego el definitivo.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill(['nombre' => "TMP{$fila['id']}"])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $tipo = isset($fila['id']) ? $existentes->get($fila['id']) : new TipoComprobante;
                    $tipo->fill(collect($fila)->except('id')->all());
                    $tipo->empresa_id = $empresaId;
                    $tipo->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'tipos_comprobante_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un nombre quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->lista($empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        return TipoComprobante::where('empresa_id', $empresaId)->orderBy('id')->get();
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
     * la empresa; el nombre no puede usarlo otro tipo de la empresa que no
     * esté en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = TipoComprobante::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otros = TipoComprobante::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otro = $otros->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["El tipo {$fila['nombre']} ya existe".($otro->activo ? '.' : ' (está inactivo: actívalo en vez de crearlo de nuevo).')];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar tipos de comprobante.');

        return $empresaId;
    }
}
