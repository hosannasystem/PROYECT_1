<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\FichaTrabajador;
use App\Models\Requerimiento;
use App\Models\RrhhConfiguracion;
use App\Models\Trabajador;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Los formatos de ingreso del trabajador en PDF, YA LLENADOS con los datos
 * de su ficha: «Registro de datos del colaborador», «Registro de inducción
 * de ingreso», «Elección del sistema pensionario», «Declaración jurada de
 * domicilio» y «Declaración jurada de renta de quinta categoría».
 *
 * Se arman en memoria cada vez que se piden y se entregan al navegador:
 * NO se guardan en el servidor. Llevan el logo, la razón social y el RUC de
 * la empresa, y el código/versión/fecha que Recursos Humanos puso en
 * «Configuración de RRHH». Firma y huella se ponen a mano sobre lo impreso.
 */
class FichaTrabajadorPdf
{
    /** tipo => nombre del archivo que se descarga */
    public const TIPOS = [
        'ficha' => 'ficha-de-datos',
        'induccion' => 'registro-de-induccion',
        'pensionario' => 'eleccion-sistema-pensionario',
        'domicilio' => 'dj-domicilio',
        'quinta' => 'dj-renta-quinta',
    ];

    /** Recorrido de áreas de la inducción (como el formato modelo). */
    public const INDUCCION = [
        'Recursos Humanos' => ['RIT', 'Hoja de movimiento, relevos', 'Papeleta de salida', 'EPS/ESSALUD', 'MOF'],
        'SSOMAC' => ['Política SIG SSOMAC', 'Política sobre alcohol y drogas', 'RISSO', 'Recomendaciones de seguridad', 'Plan de emergencia'],
        'Logística' => ['Entrega de EPP', 'Entrega de mercadería a almacén', 'Requerimiento de productos o servicios', 'Proceso de compras y servicios'],
        'Contabilidad/Caja' => ['Procedimiento de solicitud de viáticos', 'Procedimiento de entregas a rendir', 'Solicitud de facturas'],
        'Jefe de Área' => ['Procedimientos de trabajo'],
    ];

    public const MESES = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /**
     * @param  string  $tipo  uno de TIPOS o 'todos' (los 5 en un solo PDF)
     * @param  bool  $conRemuneracion  si quien lo pide puede ver la remuneración
     */
    public function generar(FichaTrabajador $ficha, ?Trabajador $trabajador, string $tipo, bool $conRemuneracion): Response
    {
        $nombre = ($tipo === 'todos' ? 'formatos-de-ingreso' : self::TIPOS[$tipo]).'-'.$ficha->numero_documento.'.pdf';

        return response($this->contenido($ficha, $trabajador, $tipo, $conRemuneracion), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            // Datos personales: que ningún intermediario ni el navegador lo guarde en caché.
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function contenido(FichaTrabajador $ficha, ?Trabajador $trabajador, string $tipo, bool $conRemuneracion): string
    {
        return Pdf::loadHTML($this->html($ficha, $trabajador, $tipo, $conRemuneracion))
            ->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true)->output();
    }

    /** La página ya llenada, antes de pasarla a PDF (también sirve para las pruebas). */
    public function html(FichaTrabajador $ficha, ?Trabajador $trabajador, string $tipo, bool $conRemuneracion): string
    {
        $tipos = $tipo === 'todos' ? array_keys(self::TIPOS) : [$tipo];
        $empresa = Empresa::with('distrito.provincia.departamento')->findOrFail($ficha->empresa_id);
        $ficha->loadMissing(['nacimientoDistrito.provincia.departamento', 'domicilioDistrito.provincia.departamento']);

        return view('documentos.rrhh.formatos', [
            'tipos' => $tipos,
            'f' => $ficha,
            'd' => $this->datos($ficha, $trabajador, $conRemuneracion),
            'empresa' => $empresa,
            'departamentoFiscal' => $empresa->distrito?->provincia?->departamento?->nombre,
            'logo' => ReporteListadoPdf::logoEnLinea($empresa),
            'formatos' => collect(array_keys(self::TIPOS))->mapWithKeys(fn ($t) => [$t => self::control($ficha->empresa_id, $t)])->all(),
            'induccion' => self::INDUCCION,
            'induccionFechas' => $ficha->fechasInduccionPdf(),
            'niveles' => FichaTrabajador::NIVELES,
            'afps' => FichaTrabajador::AFPS,
        ])->render();
    }

    /** Código, versión y fecha («Junio 2023») del formato, de la configuración de RRHH. */
    public static function control(int $empresaId, string $tipo): array
    {
        $c = RrhhConfiguracion::formato($empresaId, $tipo);
        $fecha = $c['fecha_aprobacion'] ? Carbon::parse($c['fecha_aprobacion']) : null;

        return [
            'codigo' => $c['codigo'],
            'version' => $c['version'],
            'fecha' => $fecha ? ucfirst(self::MESES[$fecha->month]).' '.$fecha->year : null,
        ];
    }

    /** Lo ya preparado para las vistas (textos, fechas y lugares). */
    private function datos(FichaTrabajador $f, ?Trabajador $t, bool $conRemuneracion): array
    {
        $lugar = function ($distrito) {
            return [
                'distrito' => $distrito?->nombre,
                'provincia' => $distrito?->provincia?->nombre,
                'departamento' => $distrito?->provincia?->departamento?->nombre,
            ];
        };
        $nac = $lugar($f->nacimientoDistrito);
        $dom = $lugar($f->domicilioDistrito);
        $domicilioCompleto = collect([
            $f->domicilio_direccion,
            $dom['distrito'] ? 'DISTRITO '.$dom['distrito'] : null,
            $dom['provincia'] ? 'PROVINCIA '.$dom['provincia'] : null,
            $dom['departamento'] ? 'DEPARTAMENTO '.$dom['departamento'] : null,
        ])->filter()->implode(', ');
        $hoy = Carbon::now(Requerimiento::ZONA);
        $fecha = fn ($x) => $x ? Carbon::parse($x)->format('d/m/Y') : '';
        $nacimiento = $f->fecha_nacimiento;

        $familiares = collect($f->familiares ?? []);

        return [
            'nombre' => $f->nombreCompleto(),
            'documento' => FichaTrabajador::TIPOS_DOCUMENTO[$f->tipo_documento] ?? 'DNI',
            'nacimiento' => $nac,
            'domicilio' => $dom,
            'domicilio_completo' => $domicilioCompleto,
            'fecha_nacimiento' => $fecha($nacimiento),
            'nac_dia' => $nacimiento?->format('d'),
            'nac_mes' => $nacimiento ? mb_strtoupper(self::MESES[$nacimiento->month]) : null,
            'nac_anio' => $nacimiento?->format('Y'),
            'fecha_afiliacion' => $fecha($f->fecha_afiliacion),
            'fecha_inicio' => $fecha($f->fecha_inicio_laboral),
            'remuneracion' => $conRemuneracion && $f->remuneracion !== null ? number_format((float) $f->remuneracion, 2, '.', ',') : null,
            'cargo' => $t?->cargo,
            'proyecto' => $t?->proyecto?->nombre,
            // Lugar y fecha de firma: el lugar que puso en la ficha y el día en que se imprime.
            'lugar_firma' => $f->lugar_firma,
            'dia' => $hoy->format('d'),
            'mes' => self::MESES[$hoy->month],
            'anio' => $hoy->format('Y'),
            'esposo' => $familiares->firstWhere('parentesco', 'esposo'),
            'conviviente' => $familiares->firstWhere('parentesco', 'conviviente'),
            'hijos' => $familiares->where('parentesco', 'hijo')->values()->all(),
            'fechaLista' => $fecha,
        ];
    }
}
