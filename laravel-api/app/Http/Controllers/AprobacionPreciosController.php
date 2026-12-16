<?php

namespace App\Http\Controllers;

use App\Models\CotizacionPrecioEnvio;
use App\Models\Empresa;
use App\Services\AprobacionPrecios;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Configuración «Aprobación de precios» (solo el gerente, permiso
 * aprobaciones.administrar): quién aprueba los precios de proveedores.
 * El cambio vale para los precios que se envíen después; los que ya
 * están por aprobar siguen con el modo con que se enviaron.
 */
class AprobacionPreciosController extends Controller
{
    public function index(Request $request)
    {
        return response()->json($this->respuesta($this->empresaDelUsuario($request)));
    }

    public function guardar(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $request->validate([
            'modo' => ['required', Rule::in(array_keys(CotizacionPrecioEnvio::MODOS))],
        ], [
            'modo.required' => 'Elige quién aprueba los precios.',
            'modo.in' => 'Esa opción no existe.',
        ]);

        Empresa::whereKey($empresaId)->update(['aprobacion_precios' => $data['modo']]);

        return response()->json(['message' => 'Guardado.'] + $this->respuesta($empresaId));
    }

    private function respuesta(int $empresaId): array
    {
        $modo = AprobacionPrecios::modo($empresaId);
        $admins = AprobacionPrecios::administradoresCorporativos($empresaId)
            ->with('area:id,nombre')->orderBy('nombre_completo')->get(['id', 'nombre_completo', 'area_id']);

        return [
            'modo' => $modo,
            'modos' => collect(CotizacionPrecioEnvio::MODOS)->map(fn ($texto, $valor) => ['valor' => $valor, 'texto' => $texto])->values(),
            // Quiénes aprobarían hoy como administrador corporativo.
            'administradores' => $admins->map(fn ($e) => [
                'id' => $e->id, 'nombre_completo' => $e->nombre_completo, 'area' => $e->area?->nombre,
            ])->values(),
            // Precios esperando decisión, por si el gerente cambia de opción.
            'por_aprobar' => CotizacionPrecioEnvio::where('estado', CotizacionPrecioEnvio::ENVIADO)
                ->whereHas('cotizacionPrecio.cotizacionProveedor.cotizacion', fn ($q) => $q->where('empresa_id', $empresaId))
                ->count(),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden configurar aprobaciones.');

        return $empresaId;
    }
}
