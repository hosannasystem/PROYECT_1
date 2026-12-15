<?php

namespace App\Http\Controllers;

use App\Models\CorreoRecepcion;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Correos de recepción de facturas y guías de proveedores. Los
 * administran el gerente (permiso correos_recepcion.administrar, rutas
 * /staff) y los empleados cuya área tiene el módulo Logística (rutas
 * /empleado). Ambos tienen `empresa_id`: cada uno solo ve y toca los de
 * su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 */
class CorreoRecepcionController extends Controller
{
    public function index(Request $request)
    {
        return response()->json([
            'data' => $this->lista($this->empresaDelUsuario($request)),
            'recibe' => collect(CorreoRecepcion::RECIBE)->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values(),
        ]);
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
            'filas.*.correo' => ['required', 'string', 'max:150', 'distinct:ignore_case', function ($campo, $valor, $falla) {
                // Junto con las demás reglas, para marcar todos los errores de una vez.
                if (is_string($valor) && ! $this->esCorreoValido(mb_strtolower(trim($valor)))) {
                    $falla('Escribe un correo válido (ej.: facturas@empresa.com).');
                }
            }],
            'filas.*.recibe' => ['required', Rule::in(array_keys(CorreoRecepcion::RECIBE))],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.correo.distinct' => 'Este correo está repetido en la lista.',
            'filas.*.recibe.required' => 'Elige qué recibe este correo.',
            'filas.*.recibe.in' => 'Elige Facturas, Guías o Facturas y guías.',
        ], [
            'filas.*.correo' => 'correo',
            'filas.*.recibe' => 'recibe',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian correo, la regla de «no repetir»
                // chocaría a mitad de camino: primero se les pone un correo
                // provisional a las corregidas y luego el definitivo.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill(['correo' => "tmp{$fila['id']}@provisional.invalid"])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $correo = isset($fila['id']) ? $existentes->get($fila['id']) : new CorreoRecepcion;
                    $correo->fill(collect($fila)->except('id')->all());
                    $correo->empresa_id = $empresaId;
                    $correo->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'correos_recepcion_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un correo quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->lista($empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        return CorreoRecepcion::where('empresa_id', $empresaId)->orderBy('id')->get();
    }

    /** Correo en minúsculas y sin espacios. Sin estado: no se toca. */
    private function normalizar(array $fila): array
    {
        $fila['correo'] = mb_strtolower(trim($fila['correo']));
        if (! array_key_exists('activo', $fila) || $fila['activo'] === null) {
            unset($fila['activo']);
        } else {
            $fila['activo'] = (bool) $fila['activo'];
        }

        return $fila;
    }

    /**
     * Reglas sobre el correo ya normalizado y las que miran la base de
     * datos: forma de correo válida; las filas corregidas deben ser de la
     * empresa; el correo no puede usarlo otra fila de la empresa que no
     * esté en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = CorreoRecepcion::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otros = CorreoRecepcion::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if (! $this->esCorreoValido($fila['correo'])) {
                $errores["filas.$i.correo"] = ['Escribe un correo válido (ej.: facturas@empresa.com).'];
            } elseif ($otro = $otros->firstWhere('correo', $fila['correo'])) {
                $errores["filas.$i.correo"] = ["El correo {$fila['correo']} ya está registrado".($otro->activo ? '.' : ' (está inactivo: actívalo en vez de crearlo de nuevo).')];
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $existentes;
    }

    /** Correo con forma normal: usuario@dominio.ext, sin espacios. */
    private function esCorreoValido(string $correo): bool
    {
        return filter_var($correo, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $correo) === 1;
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar correos de recepción.');

        return $empresaId;
    }
}
