<?php

namespace App\Http\Controllers;

use App\Models\TerminoOrden;
use App\Models\TipoOrden;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Términos y condiciones de las órdenes: una lista numerada por tipo de
 * orden (COMPRA, SERVICIO...). Solo la escribe Logística (rutas /empleado).
 * Se guarda la lista completa de un tipo de una vez (Agregar ítem, Editar,
 * Guardar). Las órdenes ya hechas guardan su propia copia: cambiar la
 * lista no las cambia.
 */
class TerminoOrdenController extends Controller
{
    public const MAXIMO = 30;

    public function index(Request $request)
    {
        return response()->json(['data' => $this->lista($this->empresaDelUsuario($request))]);
    }

    public function guardar(Request $request, int $tipoOrden)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $tipo = TipoOrden::where('empresa_id', $empresaId)->find($tipoOrden);
        abort_if(! $tipo, 404, 'Ese tipo de orden no existe.');

        $data = $request->validate([
            'terminos' => ['present', 'array', 'max:'.self::MAXIMO],
            'terminos.*' => ['required', 'string', 'max:500'],
        ], [
            'terminos.present' => 'Falta la lista de términos.',
            'terminos.max' => 'Como máximo '.self::MAXIMO.' puntos.',
            'terminos.*.required' => 'Escribe el texto o quita este punto.',
            'terminos.*.max' => 'Máximo 500 letras.',
        ]);
        $textos = collect($data['terminos'])->map(fn ($t) => mb_strtoupper(preg_replace('/\s+/u', ' ', trim($t))))->values();

        DB::transaction(function () use ($tipo, $textos, $empresaId) {
            TipoOrden::whereKey($tipo->id)->lockForUpdate()->first();
            TerminoOrden::where('tipo_orden_id', $tipo->id)->delete();
            foreach ($textos as $i => $texto) {
                $t = new TerminoOrden;
                $t->forceFill(['empresa_id' => $empresaId, 'tipo_orden_id' => $tipo->id, 'item' => $i + 1, 'texto' => $texto])->save();
            }
        });

        return response()->json(['message' => 'Guardado.', 'data' => $this->lista($empresaId)]);
    }

    /** Tipos de orden de la empresa con sus términos. */
    private function lista(int $empresaId)
    {
        $terminos = TerminoOrden::where('empresa_id', $empresaId)->orderBy('item')->get()->groupBy('tipo_orden_id');

        return TipoOrden::where('empresa_id', $empresaId)->orderBy('id')->get(['id', 'nombre', 'abreviatura', 'activo'])
            ->map(fn ($t) => [
                'id' => $t->id, 'nombre' => $t->nombre, 'abreviatura' => $t->abreviatura, 'activo' => $t->activo,
                'terminos' => ($terminos->get($t->id) ?? collect())->pluck('texto')->values(),
            ])->values();
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden escribir términos y condiciones.');

        return $empresaId;
    }
}
