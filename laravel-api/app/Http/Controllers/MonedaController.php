<?php

namespace App\Http\Controllers;

use App\Models\Moneda;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monedas de la empresa. Por ahora solo las administra el gerente
 * (permiso monedas.administrar, rutas /staff); más adelante las usarán
 * Contabilidad y Logística. Cada uno solo ve y toca las de su empresa.
 * Pantalla tipo Excel: se agregan/corrigen varias filas y se guardan
 * juntas con `guardarLote` (todo o nada). No hay borrar: se desactivan.
 */
class MonedaController extends Controller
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
            'filas.*.codigo' => ['required', 'string', 'regex:/^\s*[A-Za-z]{3}\s*$/', 'distinct:ignore_case'],
            'filas.*.nombre' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'filas.*.simbolo' => ['required', 'string', 'max:5'],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.codigo.regex' => 'El código debe tener exactamente 3 letras (ej.: PEN, USD).',
            'filas.*.codigo.distinct' => 'Este código está repetido en la lista.',
            'filas.*.nombre.distinct' => 'Este nombre está repetido en la lista.',
            'filas.*.simbolo.max' => 'El símbolo puede tener como máximo 5 caracteres (ej.: S/).',
        ], [
            'filas.*.codigo' => 'código',
            'filas.*.nombre' => 'nombre',
            'filas.*.simbolo' => 'símbolo',
            'filas.*.activo' => 'estado',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => $this->normalizar($f));
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian código o nombre, la regla de «no
                // repetir» chocaría a mitad de camino: primero se les pone un
                // valor provisional a las corregidas y luego el definitivo.
                // El código provisional (3 letras) es uno que nadie usa.
                $libres = $this->codigosLibres($empresaId, $filas);
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill([
                            'codigo' => $libres->shift(),
                            'nombre' => "TMP{$fila['id']}",
                        ])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $moneda = isset($fila['id']) ? $existentes->get($fila['id']) : new Moneda;
                    $moneda->fill(collect($fila)->except('id')->all());
                    $moneda->empresa_id = $empresaId;
                    $moneda->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'monedas_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Un código o nombre quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['data' => $this->lista($empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        return Moneda::where('empresa_id', $empresaId)->orderBy('id')->get();
    }

    /**
     * Códigos de 3 letras que no usa ninguna moneda de la empresa ni
     * ninguna fila del lote, uno por cada fila corregida (de ZZZ hacia
     * atrás). Solo viven dentro de la transacción.
     */
    private function codigosLibres(int $empresaId, Collection $filas): Collection
    {
        $usados = Moneda::where('empresa_id', $empresaId)->pluck('codigo')
            ->merge($filas->pluck('codigo'))->flip();
        $faltan = $filas->whereNotNull('id')->count();
        $libres = collect();
        for ($n = 17575; $n >= 0 && $libres->count() < $faltan; $n--) {
            $codigo = chr(65 + intdiv($n, 676)).chr(65 + intdiv($n, 26) % 26).chr(65 + $n % 26);
            if (! $usados->has($codigo)) {
                $libres->push($codigo);
            }
        }

        return $libres;
    }

    /** Código y nombre en mayúsculas, sin espacios de más. Sin estado: no se toca. */
    private function normalizar(array $fila): array
    {
        $fila['codigo'] = mb_strtoupper(trim($fila['codigo']));
        $fila['nombre'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($fila['nombre'])));
        $fila['simbolo'] = trim($fila['simbolo']);
        if (! array_key_exists('activo', $fila) || $fila['activo'] === null) {
            unset($fila['activo']);
        } else {
            $fila['activo'] = (bool) $fila['activo'];
        }

        return $fila;
    }

    /**
     * Reglas que miran la base de datos: las filas corregidas deben ser de
     * la empresa; código y nombre no pueden usarlos otras monedas de la
     * empresa que no estén en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = Moneda::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otras = Moneda::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otra = $otras->firstWhere('codigo', $fila['codigo'])) {
                $errores["filas.$i.codigo"] = ["La moneda {$fila['codigo']} ya existe".($otra->activo ? '.' : ' (está inactiva: actívala en vez de crearla de nuevo).')];
            }
            if ($otra = $otras->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["El nombre {$fila['nombre']} ya lo usa {$otra->codigo}."];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar monedas.');

        return $empresaId;
    }
}
