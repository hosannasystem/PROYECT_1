<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\ValorizacionProveedorFlujo as Flujo;
use Illuminate\Http\Request;

/**
 * «Valorización a proveedores» (solo el gerente, permiso
 * aprobaciones.administrar): quién la elabora y quién la aprueba en cada
 * proyecto o adicional (opción A, B, C, D o E).
 */
class ValorizacionProveedorFlujoController extends Controller
{
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $proyectos = Proyecto::where('empresa_id', $empresaId)
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
        $padres = $proyectos->pluck('codigo', 'id');
        $flujos = Flujo::where('empresa_id', $empresaId)->get()->keyBy('proyecto_id');

        return response()->json([
            'opciones' => collect(Flujo::OPCIONES)->map(fn ($o, $valor) => [
                'valor' => $valor, 'elabora' => Flujo::NOMBRES[$o['elabora']], 'aprueban' => array_map(fn ($p) => Flujo::NOMBRES[$p], $o['aprueban']),
            ])->values(),
            'proyectos' => $proyectos->map(fn (Proyecto $p) => $this->fila($p, $padres[$p->proyecto_padre_id] ?? null, $flujos[$p->id] ?? null))->values(),
        ]);
    }

    public function guardar(Request $request, Proyecto $proyecto)
    {
        abort_unless($proyecto->empresa_id === $this->empresaDelUsuario($request), 404);
        $data = $request->validate(['opcion' => ['present', 'nullable', 'string']], ['opcion.*' => 'Elige una opción, de la A a la E.']);
        Flujo::configurar($request->user(), $proyecto, $data['opcion']);

        // Todo de nuevo: cambiar un proyecto principal cambia también sus adicionales sin opción propia.
        return $this->index($request);
    }

    private function fila(Proyecto $p, ?string $padreCodigo, ?Flujo $propio): array
    {
        $opcion = Flujo::opcionDe($p);
        $papel = fn (string $x) => ['texto' => Flujo::NOMBRES[$x], 'personas' => Flujo::personas($x, $p)];

        return PresupuestoController::proyecto($p, $padreCodigo) + [
            'opcion' => $propio?->opcion,
            // La que se usa: la propia o, en un adicional, la del proyecto principal.
            'opcion_efectiva' => $opcion,
            'elabora' => $opcion ? $papel(Flujo::OPCIONES[$opcion]['elabora']) : null,
            'aprueban' => $opcion ? array_map($papel, Flujo::OPCIONES[$opcion]['aprueban']) : [],
            'actualizado_nombre' => $propio?->actualizado_nombre,
            'actualizado_en' => $propio?->updated_at?->toIso8601String(),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden configurar aprobaciones.');

        return $empresaId;
    }
}
