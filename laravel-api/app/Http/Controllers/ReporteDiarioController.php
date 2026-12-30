<?php

namespace App\Http\Controllers;

use App\Models\Cronograma;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\ReporteDiarioCorreo;
use App\Services\PanelReporteDiario;
use App\Services\RegularizacionExcel;
use App\Services\RegularizacionReportes;
use App\Services\ReporteDiarioDocumento;
use App\Services\ReportesDiarios;
use Illuminate\Http\Request;

/** «Reporte diario» de cada obra: Producción lo llena, Control de proyecto lo revisa, cada área escribe su comentario; el residente y el gerente lo ven. */
class ReporteDiarioController extends Controller
{
    public function opciones(Request $request)
    {
        $actor = $request->user();
        $proyectos = $actor instanceof CuentaEmpleado ? ReportesDiarios::proyectos($actor)
            : Proyecto::visiblesPara($actor)->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
        $listos = Cronograma::whereIn('proyecto_id', $proyectos->pluck('id'))->whereNotNull('conforme_en')->pluck('proyecto_id')->flip();
        $codigos = Proyecto::whereIn('id', $proyectos->pluck('proyecto_padre_id')->filter())->pluck('codigo', 'id');

        return response()->json(['hoy' => ReportesDiarios::hoy(), 'proyectos' => $proyectos
            ->map(fn (Proyecto $p) => PresupuestoController::proyecto($p, $codigos[$p->proyecto_padre_id] ?? null) + ['listo' => $listos->has($p->id)])->values()]);
    }

    public function mes(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);
        $request->validate(['mes' => ['required', 'date_format:Y-m']], ['mes.*' => 'Elige el mes.']);

        return response()->json($this->datosMes($request, $proyecto));
    }

    private function datosMes(Request $request, Proyecto $proyecto): array
    {
        $actor = $request->user();
        $llena = $actor instanceof CuentaEmpleado ? ReportesDiarios::llena($actor, $proyecto) : null;

        return ReportesDiarios::mes($proyecto, $request->input('mes')) + ['regularizacion' => RegularizacionReportes::vista($proyecto)
            + ['puede' => $actor instanceof CuentaEmpleado && Presupuesto::editor($actor, $proyecto) !== null, 'llena' => $llena !== null, 'envia' => $llena !== null && ! $llena->digitador]];
    }

    /** Control de proyecto abre las fechas pasadas que se van a llenar o corregir. */
    public function regularizar(Request $request, Proyecto $proyecto)
    {
        $quien = PresupuestoController::editor($request, $proyecto);
        $x = $request->validate(['mes' => ['required', 'date_format:Y-m'], 'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d'], 'motivo' => ['nullable', 'string']],
            ['desde.*' => 'Elige desde qué día.', 'hasta.*' => 'Elige hasta qué día.']);
        RegularizacionReportes::abrir($quien, $proyecto, $x['desde'], $x['hasta'], $x['motivo'] ?? '');

        return response()->json($this->datosMes($request, $proyecto));
    }

    /** Producción: todos los días que se regularizan en un Excel, para llenarlo y subirlo. */
    public function excelRegularizacion(Request $request, Proyecto $proyecto)
    {
        $this->quienLlena($request, $proyecto);

        return self::descarga(RegularizacionExcel::modelo($proyecto));
    }

    /** Revisa el Excel (sin guardar) o, con guardar = true, lo guarda si no tiene errores; con enviar = true, además lo manda a revisión. */
    public function subirRegularizacion(Request $request, Proyecto $proyecto)
    {
        $quien = $this->quienLlena($request, $proyecto);
        $request->validate(['archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls'], 'guardar' => ['nullable', 'boolean'], 'enviar' => ['nullable', 'boolean'], 'huella' => ['nullable', 'string']],
            ['archivo.required' => 'Elige el archivo de Excel.', 'archivo.max' => 'El archivo pesa demasiado (máximo 10 MB).', 'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls).']);
        $r = RegularizacionExcel::importar($quien, $proyecto, $request->file('archivo')->getRealPath(), $guardar = $request->boolean('guardar'), $request->boolean('enviar'), $request->input('huella'));

        return $guardar && ! $r['guardado'] ? response()->json(['message' => 'El Excel tiene errores: no se guardó nada.'] + $r, 422) : response()->json($r);
    }

    public function terminarRegularizacion(Request $request, Proyecto $proyecto, int $regularizacion)
    {
        $quien = PresupuestoController::editor($request, $proyecto);
        $request->validate(['mes' => ['required', 'date_format:Y-m']]);
        RegularizacionReportes::terminar($quien, $proyecto, $regularizacion);

        return response()->json($this->datosMes($request, $proyecto));
    }

    public function show(Request $request, Proyecto $proyecto, string $fecha)
    {
        $this->revisarAcceso($request, $proyecto);

        return $this->dia($request, $proyecto, self::fecha($fecha));
    }

    public function guardar(Request $request, Proyecto $proyecto, string $fecha)
    {
        $quien = $this->quienLlena($request, $proyecto);
        $request->validate([
            'cambios' => ['required', 'integer', 'min:0'], 'enviar' => ['nullable', 'boolean'],
            'filas' => ['present', 'array', 'max:3000'], 'filas.*' => ['array'], 'filas.*.partida_id' => ['required', 'integer'],
            'filas.*.metrado' => ['nullable', 'regex:/^[^\n]{0,30}$/'], 'filas.*.motivo' => ['nullable', 'string'],
            'filas.*.horas' => ['nullable', 'array', 'max:200'], 'filas.*.personal' => ['nullable', 'array', 'max:1000'], 'filas.*.insumos' => ['nullable', 'array', 'max:500'], 'filas.*.herramientas' => ['nullable', 'array', 'max:200'],
        ]);
        ReportesDiarios::guardar($quien, $proyecto, self::fecha($fecha), $request->integer('cambios'), $request->input('filas'), $request->boolean('enviar'));

        return $this->dia($request, $proyecto, $fecha);
    }

    public function eliminar(Request $request, Proyecto $proyecto, string $fecha)
    {
        $this->quienLlena($request, $proyecto);
        $request->validate(['cambios' => ['required', 'integer', 'min:0']]);
        ReportesDiarios::eliminar($proyecto, self::fecha($fecha), $request->integer('cambios'));

        return $this->dia($request, $proyecto, $fecha);
    }

    public function revisar(Request $request, Proyecto $proyecto, string $fecha)
    {
        $actor = $request->user();
        $quien = $actor instanceof CuentaEmpleado ? Presupuesto::editor($actor, $proyecto) : null;
        abort_unless($quien, 403, 'El reporte diario lo revisa Control de proyecto.');
        $data = $request->validate(['cambios' => ['required', 'integer', 'min:0'], 'aprobar' => ['required', 'boolean'], 'observacion' => ['nullable', 'string', 'max:1000']],
            ['observacion.max' => 'La observación es muy larga (máximo 1000 letras).']);
        $fecha = self::fecha($fecha);
        $data['aprobar'] ? ReportesDiarios::aprobar($quien, $proyecto, $fecha, (int) $data['cambios'])
            : ReportesDiarios::observar($quien, $proyecto, $fecha, (int) $data['cambios'], $data['observacion'] ?? null);

        return $this->dia($request, $proyecto, $fecha);
    }

    // ───────────────────────── Descargar ─────────────────────────

    public function pdf(Request $request, Proyecto $proyecto, string $fecha)
    {
        $this->revisarAcceso($request, $proyecto);

        return self::descarga(ReporteDiarioDocumento::pdf($proyecto, self::fecha($fecha)), 'application/pdf');
    }

    public function excel(Request $request, Proyecto $proyecto, string $fecha)
    {
        $this->revisarAcceso($request, $proyecto);

        return self::descarga(ReporteDiarioDocumento::excel($proyecto, self::fecha($fecha)));
    }

    public function excelMes(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);
        $request->validate(['mes' => ['required', 'date_format:Y-m']], ['mes.*' => 'Elige el mes.']);

        return self::descarga(ReporteDiarioDocumento::excelMes($proyecto, $request->input('mes')));
    }

    /** @param  array{nombre: string, contenido: string}  $archivo */
    public static function descarga(array $archivo, string $tipo = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
    {
        return response($archivo['contenido'], 200, ['Content-Type' => $tipo, 'Content-Disposition' => 'attachment; filename="'.$archivo['nombre'].'"', 'Cache-Control' => 'no-store']);
    }

    // ───────────────────────── Correos de la obra (gerente) ─────────────────────────

    public function correos(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);

        return response()->json(['correos' => ReporteDiarioCorreo::propios($proyecto->id), 'max' => ReporteDiarioCorreo::MAX,
            'del_principal' => $proyecto->proyecto_padre_id ? ReporteDiarioCorreo::propios($proyecto->proyecto_padre_id) : [],
            'envio_listo' => Empresa::findOrFail($proyecto->empresa_id)->tieneCorreoEnvio()]);
    }

    public function guardarCorreos(Request $request, Proyecto $proyecto)
    {
        $this->revisarAcceso($request, $proyecto);
        $request->validate(['correos' => ['present', 'array', 'max:20']]);
        ReporteDiarioCorreo::registrar($request->user(), $proyecto, $request->input('correos'));

        return $this->correos($request, $proyecto);
    }

    // ───────────────────────── Fotos y comentarios ─────────────────────────

    public function foto(Request $request, Proyecto $proyecto, string $fecha, int $foto)
    {
        $this->revisarAcceso($request, $proyecto);

        return response(PanelReporteDiario::foto($proyecto, self::fecha($fecha), $foto), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function subirFoto(Request $request, Proyecto $proyecto, string $fecha)
    {
        $quien = $this->quienLlena($request, $proyecto);
        $request->validate(['cambios' => ['required', 'integer', 'min:0'], 'foto' => ['required', 'file']], ['foto.*' => 'Elige la foto.']);
        PanelReporteDiario::subir($quien, $proyecto, self::fecha($fecha), $request->integer('cambios'), $request->file('foto'));

        return $this->dia($request, $proyecto, $fecha);
    }

    public function titularFoto(Request $request, Proyecto $proyecto, string $fecha, int $foto)
    {
        $quien = $this->quienLlena($request, $proyecto);
        $request->validate(['cambios' => ['required', 'integer', 'min:0'], 'titulo' => ['nullable', 'string']]);
        PanelReporteDiario::titular($quien, $proyecto, self::fecha($fecha), $request->integer('cambios'), $foto, $request->input('titulo'));

        return $this->dia($request, $proyecto, $fecha);
    }

    public function quitarFoto(Request $request, Proyecto $proyecto, string $fecha, int $foto)
    {
        $quien = $this->quienLlena($request, $proyecto);
        $request->validate(['cambios' => ['required', 'integer', 'min:0']]);
        PanelReporteDiario::quitar($quien, $proyecto, self::fecha($fecha), $request->integer('cambios'), $foto);

        return $this->dia($request, $proyecto, $fecha);
    }

    public function comentar(Request $request, Proyecto $proyecto, string $fecha)
    {
        $request->validate(['area' => ['required', 'string', 'in:'.implode(',', array_keys(PanelReporteDiario::COMENTAN))], 'texto' => ['nullable', 'string']]);
        $actor = $request->user();
        $quien = $actor instanceof CuentaEmpleado ? PanelReporteDiario::comenta($actor, $proyecto, $request->input('area')) : null;
        abort_unless($quien, 403, 'Cada área escribe solo su comentario.');
        PanelReporteDiario::comentar($quien, $proyecto, self::fecha($fecha), $request->input('area'), $request->input('texto'));

        return $this->dia($request, $proyecto, $fecha);
    }

    private function dia(Request $request, Proyecto $proyecto, string $fecha)
    {
        $actor = $request->user();
        $llena = $actor instanceof CuentaEmpleado ? ReportesDiarios::llena($actor, $proyecto) : null;

        return response()->json(ReportesDiarios::dia($proyecto, $fecha, $actor instanceof CuentaEmpleado ? $actor : null) + [
            'puede_llenar' => $llena !== null, 'puede_enviar' => $llena !== null && ! $llena->digitador,
            'puede_revisar' => $revisa = $actor instanceof CuentaEmpleado && Presupuesto::editor($actor, $proyecto) !== null,
            'correos_obra' => $revisa ? ReporteDiarioCorreo::de($proyecto) : [], // a dónde irá al aprobarlo
        ]);
    }

    private function revisarAcceso(Request $request, Proyecto $proyecto): void
    {
        $actor = $request->user();
        if ($actor instanceof CuentaEmpleado) {
            abort_unless(ReportesDiarios::puedeVer($actor, $proyecto), 403, 'No tienes acceso al reporte diario de esta obra.');
        } else {
            abort_unless($proyecto->esVisiblePara($actor), 404);
        }
    }

    private function quienLlena(Request $request, Proyecto $proyecto): Empleado
    {
        $actor = $request->user();
        $quien = $actor instanceof CuentaEmpleado ? ReportesDiarios::llena($actor, $proyecto) : null;
        abort_unless($quien, 403, 'El reporte diario lo llena Producción de esa obra.');

        return $quien;
    }

    private static function fecha(string $fecha): string
    {
        [$a, $m, $d] = array_map('intval', explode('-', $fecha));
        abort_unless(checkdate($m, $d, $a), 404, 'Esa fecha no existe.');

        return $fecha;
    }
}
