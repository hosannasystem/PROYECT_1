<?php

namespace App\Http\Controllers;

use App\Models\CondicionPago;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Condiciones de pago de las órdenes (CONTADO, CRÉDITO A 30 DÍAS...). Las
 * administra Logística (rutas /empleado). Se guardan por lote (todo o
 * nada). Se borra solo si ninguna orden la usa; si no, se desactiva.
 */
class CondicionPagoController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(['data' => $this->lista($this->empresaDelUsuario($request))]);
    }

    public function guardarLote(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $request->validate([
            'filas' => ['required', 'array', 'min:1', 'max:100'],
            'filas.*.id' => ['nullable', 'integer'],
            'filas.*.nombre' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'filas.*.dias' => ['nullable', 'integer', 'min:0', 'max:365'],
            'filas.*.activo' => ['nullable', 'boolean'],
        ], [
            'filas.required' => 'Agrega al menos una condición antes de guardar.',
            'filas.*.nombre.required' => 'Escribe la condición de pago.',
            'filas.*.nombre.distinct' => 'Esta condición está repetida en la lista.',
            'filas.*.nombre.max' => 'Máximo 100 letras.',
            'filas.*.dias.*' => 'Los días van de 0 a 365, sin decimales.',
        ]);

        $filas = collect($data['filas'])->map(function ($f) {
            $f['nombre'] = mb_strtoupper(preg_replace('/\s+/u', ' ', trim($f['nombre'])));
            if (! array_key_exists('activo', $f) || $f['activo'] === null) {
                unset($f['activo']);
            }
            // Sin días escritos: los que dice su nombre.
            $f['dias'] = (int) ($f['dias'] ?? CondicionPago::diasDelNombre($f['nombre']));

            return $f;
        });
        $existentes = $this->verificar($empresaId, $filas);

        try {
            DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian nombre, primero un valor provisional.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill(['nombre' => "TMP{$fila['id']}"])->saveQuietly();
                    }
                }
                foreach ($filas as $fila) {
                    $c = isset($fila['id']) ? $existentes->get($fila['id']) : new CondicionPago;
                    $c->fill(collect($fila)->except('id')->all());
                    $c->empresa_id = $empresaId;
                    $c->save();
                }
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'condiciones_pago_empresa_id_nombre')) {
                throw ValidationException::withMessages(['filas' => ['Una condición quedó repetida. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }

        return response()->json(['message' => 'Guardado.', 'data' => $this->lista($empresaId)]);
    }

    public function eliminar(Request $request, int $id)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $condicion = CondicionPago::where('empresa_id', $empresaId)->find($id);
        abort_if(! $condicion, 404, 'Esa condición de pago no existe.');
        abort_if($condicion->enUso(), 409, 'Esta condición ya se usó en una orden: no se puede eliminar. Pásala a «Inactivo».');
        $condicion->delete();

        return response()->json(['message' => 'Eliminada.', 'data' => $this->lista($empresaId)]);
    }

    private function lista(int $empresaId): Collection
    {
        $usadas = DB::table('ordenes')->where('empresa_id', $empresaId)->distinct()->pluck('condicion_pago_id')->all();

        return CondicionPago::where('empresa_id', $empresaId)->orderBy('id')->get()
            ->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre, 'dias' => $c->dias, 'activo' => $c->activo, 'en_uso' => in_array($c->id, $usadas, true)]);
    }

    private function verificar(int $empresaId, Collection $filas): Collection
    {
        $ids = $filas->pluck('id')->filter()->all();
        $existentes = CondicionPago::where('empresa_id', $empresaId)->whereIn('id', $ids)->get()->keyBy('id');
        $otros = CondicionPago::where('empresa_id', $empresaId)->whereNotIn('id', $ids)->get();
        $errores = [];
        foreach ($filas as $i => $fila) {
            if (isset($fila['id']) && ! $existentes->has($fila['id'])) {
                $errores["filas.$i.id"] = ['Esta condición no existe o no pertenece a tu empresa.'];
            }
            if ($otro = $otros->firstWhere('nombre', $fila['nombre'])) {
                $errores["filas.$i.nombre"] = ["La condición {$fila['nombre']} ya existe".($otro->activo ? '.' : ' (está inactiva: actívala en vez de crearla de nuevo).')];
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
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden registrar condiciones de pago.');

        return $empresaId;
    }
}
