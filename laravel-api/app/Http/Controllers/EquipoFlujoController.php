<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\EquipoCorreo;
use App\Models\EquipoFlujo;
use App\Models\Proyecto;
use App\Services\AccesoEquipos;
use Illuminate\Http\Request;

/**
 * «Aprobación de equipos» (solo el gerente, permiso
 * aprobaciones.administrar): quién aprueba los partes diarios y las hojas de
 * parada de cada proyecto o adicional (opción A, B o C), y a qué correo se
 * envían sus actas de inspección.
 */
class EquipoFlujoController extends Controller
{
    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $proyectos = Proyecto::where('empresa_id', $empresaId)
            ->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
        $padres = $proyectos->pluck('codigo', 'id');
        $correos = EquipoCorreo::where('empresa_id', $empresaId)->pluck('correo', 'proyecto_id');
        $flujos = EquipoFlujo::where('empresa_id', $empresaId)->get()->keyBy('proyecto_id');

        return response()->json([
            'opciones' => collect(EquipoFlujo::OPCIONES)->map(fn ($pasos, $valor) => [
                'valor' => $valor,
                'pasos' => array_map(fn ($p) => ['valor' => $p, 'texto' => EquipoFlujo::APRUEBAN[$p]], $pasos),
            ])->values(),
            'proyectos' => $proyectos->map(fn (Proyecto $p) => $this->fila($p, $padres[$p->proyecto_padre_id] ?? null, $flujos[$p->id] ?? null) + [
                'correo' => $correos[$p->id] ?? null,
                'correo_principal' => $correos[$p->proyecto_padre_id] ?? null,
            ])->values(),
        ]);
    }

    public function guardar(Request $request, Proyecto $proyecto)
    {
        abort_unless($proyecto->empresa_id === $this->empresaDelUsuario($request), 404);
        $data = $request->validate(['opcion' => ['present', 'nullable', 'string']], ['opcion.*' => 'Elige la opción A, B o C.']);
        EquipoFlujo::configurar($request->user(), $proyecto, $data['opcion']);

        // Todo de nuevo: cambiar un proyecto principal cambia también sus adicionales sin opción propia.
        return $this->index($request);
    }

    public function guardarCorreo(Request $request, Proyecto $proyecto)
    {
        abort_unless($proyecto->empresa_id === $this->empresaDelUsuario($request), 404);
        EquipoCorreo::registrar($request->user(), $proyecto, $request->input('correo'));

        return $this->index($request);
    }

    private function fila(Proyecto $p, ?string $padreCodigo, ?EquipoFlujo $propio): array
    {
        return PresupuestoController::proyecto($p, $padreCodigo) + [
            'estado_texto' => $p->estado_texto,
            'opcion' => $propio?->opcion,
            // La que se usa: la propia o, en un adicional, la del proyecto principal.
            'opcion_efectiva' => EquipoFlujo::opcionDe($p),
            'pasos' => array_map(fn ($paso) => [
                'texto' => EquipoFlujo::APRUEBAN[$paso],
                'personas' => EquipoFlujo::aprobadores($paso, $p)->orderBy('nombre_completo')->get()->map(fn (Empleado $e) => $e->nombre_completo)->unique()->values(),
            ], EquipoFlujo::pasos($p)),
            'tiene_asistente' => AccesoEquipos::tieneAsistente($p),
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
