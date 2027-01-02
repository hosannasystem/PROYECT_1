<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\EnlaceProveedor;
use App\Models\RubroProveedor;
use Illuminate\Http\Request;

/**
 * «Crear link para proveedor» (paso 2 de Logística). Solo los empleados con
 * el módulo Logística. El link no vence: se desactiva o se elimina cuando
 * se quiera; los proveedores que ya se registraron con él se quedan.
 * Cada uno solo ve y toca los de su empresa.
 */
class EnlaceProveedorController extends Controller
{
    /** Todos los links de la empresa, del más nuevo al más viejo. */
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);

        $enlaces = EnlaceProveedor::where('empresa_id', $empresaId)
            ->withCount('proveedores')
            ->with(['creadoPor:id,email', 'rubros'])
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $enlaces->map(fn ($e) => $this->paraLista($e))]);
    }

    public function crear(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $data = $this->validar($request);
        $rubros = RubroProveedor::elegidos($empresaId, $data['rubros'] ?? []);

        $usuario = $request->user();
        $enlace = EnlaceProveedor::crear(
            $empresaId,
            $data['nombre'] ?? null,
            $usuario instanceof CuentaEmpleado ? $usuario->id : null,
        );
        $enlace->rubros()->sync($rubros);
        $enlace->loadCount('proveedores')->load(['creadoPor:id,email', 'rubros']);

        return response()->json(['data' => $this->paraLista($enlace)], 201);
    }

    /** Cambia el nombre, los rubros (valen para los que se registren desde ahora) y/o lo activa o desactiva. */
    public function actualizar(Request $request, int $id)
    {
        $enlace = $this->buscar($request, $id);
        $data = $this->validar($request, true);

        if (array_key_exists('nombre', $data)) {
            $enlace->nombre = $data['nombre'];
        }
        if (array_key_exists('activo', $data)) {
            $enlace->activo = $data['activo'];
        }
        if (array_key_exists('rubros', $data)) {
            $enlace->rubros()->sync(RubroProveedor::elegidos($enlace->empresa_id, $data['rubros'] ?? [], $enlace->rubros()->pluck('rubros_proveedor.id')->all()));
        }
        $enlace->save();
        $enlace->loadCount('proveedores')->load(['creadoPor:id,email', 'rubros']);

        return response()->json(['data' => $this->paraLista($enlace)]);
    }

    /** Elimina el link: deja de servir. Los proveedores registrados con él se quedan. */
    public function eliminar(Request $request, int $id)
    {
        $this->buscar($request, $id)->delete();

        return response()->json(['message' => 'Link eliminado.']);
    }

    // ---------- Ayudas ----------

    private function validar(Request $request, bool $parcial = false): array
    {
        $data = $request->validate([
            'nombre' => ['nullable', 'string', 'max:100'],
            'activo' => [$parcial ? 'sometimes' : 'prohibited', 'boolean'],
            'rubros' => ['sometimes', 'array', 'max:100'],
            'rubros.*' => ['integer'],
        ], [], ['nombre' => 'nombre del link', 'activo' => 'estado']);

        if (array_key_exists('nombre', $data)) {
            $nombre = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $data['nombre'])));
            $data['nombre'] = $nombre === '' ? null : $nombre;
        }

        return $data;
    }

    private function buscar(Request $request, int $id): EnlaceProveedor
    {
        $enlace = EnlaceProveedor::where('empresa_id', $this->empresaDelUsuario($request))->find($id);
        abort_if($enlace === null, 404, 'Este link no existe o no pertenece a tu empresa.');

        return $enlace;
    }

    private function paraLista(EnlaceProveedor $e): array
    {
        return [
            'id' => $e->id,
            'nombre' => $e->nombre,
            'url' => rtrim(config('app.frontend_url'), '/').'/registro-proveedor/'.$e->token,
            'activo' => $e->activo,
            'rubros' => $e->rubros->map->only(['id', 'nombre'])->values(),
            'proveedores_count' => $e->proveedores_count ?? 0,
            'creado_por' => $e->creadoPor?->email,
            'created_at' => $e->created_at?->toIso8601String(),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden crear links para proveedores.');

        return $empresaId;
    }
}
