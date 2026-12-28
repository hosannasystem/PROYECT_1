<?php

namespace App\Http\Controllers;

use App\Models\TipoOrden;
use App\Models\TipoRequerimiento;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tipos de requerimiento de la empresa. Los administra el gerente
 * (permiso tipos_requerimiento.administrar, rutas /staff) y los
 * empleados con Logística o Administración (rutas /empleado). Cada uno solo
 * ve y toca los de su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 * La lista va ordenada por código. Junto con la lista se mandan los
 * tipos de orden de la empresa, para el desplegable.
 * «Generar orden» (antes o después de recibir en almacén) solo lo cambia
 * el gerente; los empleados lo ven.
 */
class TipoRequerimientoController extends Controller
{
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        return response()->json($this->respuesta($empresaId));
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
            'filas.*.codigo' => ['required', 'integer', 'min:0', 'max:'.TipoRequerimiento::CODIGO_MAXIMO, 'distinct'],
            'filas.*.tipo_orden_id' => ['required', 'integer'],
            'filas.*.activo' => ['nullable', 'boolean'],
            'filas.*.clase' => ['nullable', Rule::in(array_keys(TipoRequerimiento::CLASES))],
            'filas.*.orden_momento' => ['nullable', Rule::in(array_keys(TipoRequerimiento::ORDEN_MOMENTOS))],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.nombre.distinct' => 'Este nombre está repetido en la lista.',
            'filas.*.codigo.integer' => 'El código debe ser un número entero (ej.: 3).',
            'filas.*.codigo.min' => 'El código no puede ser negativo.',
            'filas.*.codigo.max' => 'El código puede ser como máximo '.TipoRequerimiento::CODIGO_MAXIMO.'.',
            'filas.*.codigo.distinct' => 'Este código está repetido en la lista.',
            'filas.*.tipo_orden_id.required' => 'Elige el tipo de orden.',
            'filas.*.tipo_orden_id.integer' => 'Elige el tipo de orden.',
            'filas.*.clase.in' => 'Elige cómo se llena el requerimiento.',
            'filas.*.orden_momento.in' => 'Elige cuándo se genera la orden.',
        ], [
            'filas.*.nombre' => 'tipo de requerimiento',
            'filas.*.codigo' => 'código',
            'filas.*.tipo_orden_id' => 'tipo de orden',
            'filas.*.activo' => 'estado',
            'filas.*.clase' => 'llenado',
            'filas.*.orden_momento' => 'generar orden',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas, $request->user() instanceof User);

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
                            'codigo' => TipoRequerimiento::CODIGO_MAXIMO + $fila['id'],
                        ])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $tipo = isset($fila['id']) ? $existentes->get($fila['id']) : new TipoRequerimiento;
                    $tipo->fill(collect($fila)->except('id')->all());
                    $tipo->empresa_id = $empresaId;
                    $tipo->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'tipos_requerimiento_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un nombre o código quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json($this->respuesta($empresaId));
    }

    /** La lista y los tipos de orden de la empresa (todos: el front ofrece solo los activos). */
    private function respuesta(int $empresaId): array
    {
        return [
            'data' => TipoRequerimiento::where('empresa_id', $empresaId)
                ->with('tipoOrden:id,nombre,abreviatura,activo')
                ->orderBy('codigo')->orderBy('id')->get(),
            'tipos_orden' => TipoOrden::where('empresa_id', $empresaId)
                ->orderBy('nombre')->get(['id', 'nombre', 'abreviatura', 'activo']),
            'orden_momentos' => collect(TipoRequerimiento::ORDEN_MOMENTOS)->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values(),
            'clases' => collect(TipoRequerimiento::CLASES)->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values(),
        ];
    }

    /** Nombre en mayúsculas, sin espacios de más; números como números. Sin estado o sin clase: no se tocan. */
    private function normalizar(array $fila): array
    {
        $fila['nombre'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($fila['nombre'])));
        $fila['codigo'] = (int) $fila['codigo'];
        $fila['tipo_orden_id'] = (int) $fila['tipo_orden_id'];
        if (($fila['clase'] ?? null) === null) {
            unset($fila['clase']);
        }
        if (($fila['orden_momento'] ?? null) === null) {
            unset($fila['orden_momento']);
        }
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
     * empresa que no estén en el lote; el tipo de orden debe ser de la
     * empresa y estar activo (salvo que la fila ya lo tuviera). «Generar
     * orden» lo cambia solo el gerente y «después» es solo para materiales.
     */
    private function verificarFilas(int $empresaId, Collection $filas, bool $esGerente): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = TipoRequerimiento::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otros = TipoRequerimiento::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();
        $tiposOrden = TipoOrden::where('empresa_id', $empresaId)->get()->keyBy('id');

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otro = $otros->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["El tipo {$fila['nombre']} ya existe".($otro->activo ? '.' : ' (está inactivo: actívalo en vez de crearlo de nuevo).')];
            }
            if ($otro = $otros->firstWhere('codigo', $fila['codigo'])) {
                $errores["filas.$i.codigo"] = ["El código {$fila['codigo']} ya lo usa {$otro->nombre}."];
            }

            $tipoOrden = $tiposOrden->get($fila['tipo_orden_id']);
            $loTeniaYa = isset($fila['id']) && $existentes->get($fila['id'])?->tipo_orden_id === $fila['tipo_orden_id'];
            if (! $tipoOrden) {
                $errores["filas.$i.tipo_orden_id"] = ['Ese tipo de orden no existe en tu empresa.'];
            } elseif (! $tipoOrden->activo && ! $loTeniaYa) {
                $errores["filas.$i.tipo_orden_id"] = ["El tipo de orden {$tipoOrden->nombre} está inactivo: elige otro o actívalo en «Tipos de orden»."];
            }

            $actual = isset($fila['id']) ? $existentes->get($fila['id']) : null;
            $momentoActual = $actual?->orden_momento ?? TipoRequerimiento::ORDEN_ANTES;
            $momento = $fila['orden_momento'] ?? $momentoActual;
            if ($momento !== $momentoActual && ! $esGerente) {
                $errores["filas.$i.orden_momento"] = ['Solo el gerente cambia cuándo se genera la orden.'];
            } elseif ($momento === TipoRequerimiento::ORDEN_DESPUES && ($fila['clase'] ?? $actual?->clase) !== 'material') {
                $errores["filas.$i.orden_momento"] = ['Solo los requerimientos de materiales pueden generar la orden después de recibir.'];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar tipos de requerimiento.');

        return $empresaId;
    }
}
