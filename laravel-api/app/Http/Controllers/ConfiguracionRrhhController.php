<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\RrhhConfiguracion;
use App\Models\Trabajador;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * «Configuración de RRHH» de la empresa: mensajes de condiciones para el
 * trabajador, requisitos de ingreso y código/versión/fecha de los formatos
 * impresos, leyendas de tareo y de estado de personal, e indicadores de conducta. La edita Recursos Humanos (/empleado/rrhh-configuracion, áreas
 * con el módulo Recursos Humanos); el gerente solo la ve
 * (/staff/rrhh-configuracion).
 */
class ConfiguracionRrhhController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();

        return response()->json(RrhhConfiguracion::datos($actor->empresa_id) + [
            'puede_editar' => $actor instanceof CuentaEmpleado,
        ]);
    }

    public function guardarMensajes(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        $cambio = RrhhConfiguracion::guardarMensajes($empresa, $request->input('mensajes'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + [
            'puede_editar' => true,
            'message' => $cambio
                ? 'Mensajes guardados. Los trabajadores tendrán que volver a leerlos y aceptarlos.'
                : 'No hubo cambios en los mensajes.',
        ]);
    }

    public function guardarRequisitos(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarRequisitos($empresa, $request->input('requisitos'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Requisitos guardados.']);
    }

    public function guardarFormatos(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarFormatos($empresa, $request->input('formatos'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Formatos guardados.']);
    }

    public function guardarLeyenda(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarLeyenda($empresa, $request->input('leyenda'), $request->input('horas_mes'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Leyenda de tareo guardada.']);
    }

    public function guardarLeyendaRooster(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarLeyendaRooster($empresa, $request->input('leyenda_rooster'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Leyenda del rooster guardada.']);
    }

    public function guardarCategorias(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarCategorias($empresa, $request->input('categorias'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Categorías guardadas.']);
    }

    public function guardarCargos(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarCargos($empresa, $request->input('cargos'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Cargos guardados.']);
    }

    public function guardarIndicadores(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarIndicadores($empresa, $request->input('indicadores'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Tabla de indicadores guardada.']);
    }

    public function guardarLeyendaEstado(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarLeyendaEstado($empresa, $request->input('leyenda_estado'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Leyenda de estado de personal guardada.']);
    }

    public function guardarRoosters(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarRoosters($empresa, $request->input('roosters'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Roosters guardados.']);
    }

    public function guardarPlazo(Request $request)
    {
        $empresa = $request->user()->empresa_id;
        RrhhConfiguracion::guardarPlazoFeriados($empresa, $request->input('plazo_justificacion'), $request->input('feriados'), $this->quien($request));

        return response()->json(RrhhConfiguracion::datos($empresa) + ['puede_editar' => true, 'message' => 'Plazo y feriados guardados.']);
    }

    /**
     * Horario de trabajo (turnos) de un proyecto. Recursos Humanos ve y
     * edita los proyectos cuya lista de trabajadores maneja; el gerente ve
     * todos los proyectos principales.
     */
    public function turnos(Request $request)
    {
        [$proyectos, $p] = $this->proyectoTurnos($request, (int) $request->query('proyecto_id'));

        return response()->json($this->respuestaTurnos($request, $proyectos, $p));
    }

    public function guardarTurnos(Request $request)
    {
        [$proyectos, $p] = $this->proyectoTurnos($request, (int) $request->input('proyecto_id'));
        abort_unless($p, 422, 'Elige el proyecto.');
        RrhhConfiguracion::guardarTurnos($p, $request->input('turnos'), $this->quien($request));

        return response()->json($this->respuestaTurnos($request, $proyectos, $p) + ['message' => "Horario de trabajo de {$p->codigo} guardado."]);
    }

    /** @return array{0: Collection, 1: ?Proyecto} */
    private function proyectoTurnos(Request $request, int $id): array
    {
        $actor = $request->user();
        $proyectos = $actor instanceof CuentaEmpleado
            ? Trabajador::proyectosDe($actor)
            : Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->orderBy('codigo')->get();
        if ($id) {
            $p = $proyectos->firstWhere('id', $id);
            abort_unless($p, 404, 'No manejas ese proyecto.');
        } else {
            $p = $proyectos->first();
        }

        return [$proyectos, $p];
    }

    private function respuestaTurnos(Request $request, $proyectos, ?Proyecto $p): array
    {
        return [
            'proyectos' => $proyectos->map(fn ($x) => ['id' => $x->id, 'codigo' => $x->codigo, 'nombre' => $x->nombre])->values(),
            'proyecto_id' => $p?->id,
            'turnos' => $p ? RrhhConfiguracion::turnos($p->id) : [],
            'puede_editar' => $request->user() instanceof CuentaEmpleado,
        ];
    }

    /** Nombre de quien lo cambió (su lugar de trabajo en Recursos Humanos). */
    private function quien(Request $request): string
    {
        $cuenta = $request->user();
        $e = $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->first();

        return $e?->nombre_completo ?? $cuenta->email;
    }
}
