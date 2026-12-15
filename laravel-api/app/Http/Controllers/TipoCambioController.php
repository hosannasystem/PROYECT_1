<?php

namespace App\Http\Controllers;

use App\Models\TipoCambio;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tipo de cambio de la empresa (soles por 1 dólar, uno por día). Lo
 * administran el gerente (permiso tipos_cambio.administrar, rutas
 * /staff) y, más adelante, los empleados con Logística o Contabilidad
 * (rutas /empleado). Cada uno solo ve y toca los de su empresa.
 * Se trabaja por mes (`mes` = AAAA-MM). Pantalla tipo Excel: se agregan
 * o corrigen varias filas y se guardan juntas (todo o nada). No hay
 * borrar: se corrigen.
 */
class TipoCambioController extends Controller
{
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        return response()->json($this->respuesta($empresaId, $this->mes($request)));
    }

    /**
     * Guarda de una vez las filas nuevas (sin `id`) y las corregidas (con
     * `id`). Devuelve el mes pedido al día.
     */
    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $mes = $this->mes($request);

        $data = $request->validate([
            'filas' => ['required', 'array', 'min:1', 'max:400'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.TipoCambio::FECHA_MINIMA, 'before_or_equal:'.TipoCambio::FECHA_MAXIMA, 'distinct'],
            'filas.*.valor' => ['required', 'numeric', 'gt:0', 'max:'.TipoCambio::VALOR_MAXIMO, 'regex:/^\d+(\.\d{1,3})?$/'],
        ], [
            'filas.required' => 'Agrega al menos un ítem antes de guardar.',
            'filas.*.fecha.date_format' => 'Escribe una fecha válida.',
            'filas.*.fecha.after_or_equal' => 'La fecha no puede ser anterior al año 2000.',
            'filas.*.fecha.before_or_equal' => 'La fecha no puede ser posterior al año 2100.',
            'filas.*.fecha.distinct' => 'Esta fecha está repetida en la lista.',
            'filas.*.valor.numeric' => 'Escribe un número (ej.: 3.27).',
            'filas.*.valor.gt' => 'El tipo de cambio debe ser mayor que 0.',
            'filas.*.valor.max' => 'El tipo de cambio es demasiado grande.',
            'filas.*.valor.regex' => 'Usa punto decimal y como máximo 3 decimales (ej.: 3.745).',
        ], [
            'filas.*.fecha' => 'fecha',
            'filas.*.valor' => 'tipo de cambio',
        ]);

        $filas = collect($data['filas'])->map(fn ($f) => [
            ...(isset($f['id']) ? ['id' => (int) $f['id']] : []),
            'fecha' => $f['fecha'],
            'valor' => $f['valor'],
        ]);
        $existentes = $this->verificarFilas($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian fecha, la regla de «una fecha por
                // día» chocaría a mitad de camino: primero se les pone una
                // fecha provisional (antes del año 2000, que no se puede
                // escribir) y luego la definitiva.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill([
                            'fecha' => CarbonImmutable::parse('1900-01-01')->addDays($fila['id'] % 30000)->toDateString(),
                        ])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $tipo = isset($fila['id']) ? $existentes->get($fila['id']) : new TipoCambio;
                    $tipo->fill(collect($fila)->except('id')->all());
                    $tipo->empresa_id = $empresaId;
                    $tipo->save();
                }
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'tipos_cambio_empresa_id_')) {
                throw ValidationException::withMessages(['filas' => ['Una fecha quedó repetida. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json($this->respuesta($empresaId, $mes));
    }

    /**
     * Lo que necesita la pantalla del mes:
     * - data: los tipos de cambio del mes, por fecha.
     * - anterior: el último antes del mes (para avisar si el primero del
     *   mes cambia mucho).
     * - ultimo: el último registrado de todos (para que «Agregar ítem»
     *   proponga el día siguiente y copie su valor).
     */
    private function respuesta(int $empresaId, CarbonImmutable $mes): array
    {
        $desde = $mes->startOfMonth()->toDateString();
        $hasta = $mes->endOfMonth()->toDateString();
        $base = fn () => TipoCambio::where('empresa_id', $empresaId);

        return [
            'mes' => $mes->format('Y-m'),
            'data' => $base()->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->get(),
            'anterior' => $base()->where('fecha', '<', $desde)->orderByDesc('fecha')->first(),
            'ultimo' => $base()->orderByDesc('fecha')->first(),
        ];
    }

    /** Mes pedido (AAAA-MM); si no viene o no es válido, el mes actual. */
    private function mes(Request $request): CarbonImmutable
    {
        $mes = (string) $request->input('mes', '');
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $mes, $m) && $m[1] >= 2000 && $m[1] <= 2100) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1);
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /**
     * Reglas que miran la base de datos: las filas corregidas deben ser de
     * la empresa; la fecha no puede tenerla otro registro de la empresa
     * que no esté en el lote.
     */
    private function verificarFilas(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = TipoCambio::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $ocupadas = TipoCambio::where('empresa_id', $empresaId)
            ->whereNotIn('id', $ids)
            ->whereIn('fecha', $filas->pluck('fecha')->all())
            ->get()
            ->keyBy(fn ($t) => $t->fecha->toDateString());

        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Este ítem no existe o no pertenece a tu empresa.'];
            }
            if ($otro = $ocupadas->get($fila['fecha'])) {
                $dia = CarbonImmutable::parse($fila['fecha'])->format('d/m/Y');
                $errores["filas.$i.fecha"] = ["El {$dia} ya tiene tipo de cambio ({$otro->valor}). Corrígelo con «Editar» en su mes."];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar el tipo de cambio.');

        return $empresaId;
    }
}
