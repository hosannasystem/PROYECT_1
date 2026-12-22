<?php

namespace App\Http\Controllers;

use App\Models\CuentaEmpleado;
use App\Models\RrhhConfiguracion;
use App\Models\Trabajador;
use Illuminate\Http\Request;

/**
 * «Configuración de RRHH» de la empresa: mensajes de condiciones para el
 * trabajador, requisitos de ingreso y código/versión/fecha de los formatos
 * impresos y leyenda de tareo. La edita Recursos Humanos (/empleado/rrhh-configuracion, áreas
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

    /** Nombre de quien lo cambió (su lugar de trabajo en Recursos Humanos). */
    private function quien(Request $request): string
    {
        $cuenta = $request->user();
        $e = $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->first();

        return $e?->nombre_completo ?? $cuenta->email;
    }
}
