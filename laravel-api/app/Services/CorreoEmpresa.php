<?php

namespace App\Services;

use App\Mail\ActaEquipoMail;
use App\Mail\ComprobanteProveedorMail;
use App\Mail\GuiaAlmacenMail;
use App\Mail\OrdenProveedorMail;
use App\Mail\PruebaCorreoEnvioMail;
use App\Mail\ReingresoProveedorMail;
use App\Mail\ReporteDiarioMail;
use App\Mail\RequerimientoProveedorMail;
use App\Mail\ValorizacionProveedorMail;
use App\Models\Comprobante;
use App\Models\CorreoRecepcion;
use App\Models\Empresa;
use App\Models\EnvioAlmacen;
use App\Models\EquipoActa;
use App\Models\Orden;
use App\Models\Proyecto;
use App\Models\ReingresoAlmacen;
use App\Models\ReporteDiario;
use App\Models\RequerimientoEnvio;
use App\Models\ValorizacionProveedor;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envía correos con la cuenta de la empresa («Correo de envío» del
 * gerente): su Gmail + contraseña de aplicación, por smtp.gmail.com.
 * Si falla, devuelve un mensaje que el usuario entiende (nunca la clave).
 */
class CorreoEmpresa
{
    public function __construct(private RequerimientoPdf $pdf, private OrdenPdf $ordenPdf) {}

    /** Mailer SMTP con la cuenta de esa empresa. */
    public function mailer(Empresa $empresa): Mailer
    {
        $nombre = 'empresa_'.$empresa->id;
        config(["mail.mailers.$nombre" => [
            'transport' => 'smtp',
            'host' => config('services.correo_envio.host'),
            'port' => config('services.correo_envio.port'),
            'username' => $empresa->correo_envio,
            'password' => $empresa->correo_envio_clave,
            'timeout' => config('services.correo_envio.timeout'),
            'local_domain' => 'localhost',
        ]]);
        Mail::purge($nombre); // por si cambió la clave desde la última vez

        return Mail::mailer($nombre);
    }

    /** Correo de prueba. Devuelve null si salió o el motivo si no. */
    public function probar(Empresa $empresa, string $destino): ?string
    {
        try {
            $this->mailer($empresa)->to($destino)->send(new PruebaCorreoEnvioMail($empresa));

            return null;
        } catch (Throwable $e) {
            return $this->motivo($e, $empresa);
        }
    }

    /**
     * Le envía al proveedor el requerimiento (PDF con solo sus productos) y
     * lo anota en el envío: correo_enviado_en o correo_error.
     * Devuelve null si salió o el motivo si no.
     */
    public function enviarRequerimiento(RequerimientoEnvio $envio): ?string
    {
        $envio->loadMissing(['requerimiento.empresa', 'proveedor']);
        $req = $envio->requerimiento;
        $empresa = $req->empresa;
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        if (! filter_var($envio->proveedor->correo, FILTER_VALIDATE_EMAIL)) {
            $motivo = "El correo del proveedor no es válido ({$envio->proveedor->correo}).";
            $envio->forceFill(['correo_error' => $motivo])->save();

            return $motivo;
        }

        try {
            $pdf = $this->pdf->contenido($req, $envio->proveedor);
            $this->mailer($empresa)->to($envio->proveedor->correo, $envio->proveedor->razon_social)
                ->send(new RequerimientoProveedorMail($req, $envio->proveedor, $pdf));
            $envio->forceFill(['correo_enviado_en' => now(), 'correo_error' => null])->save();

            return null;
        } catch (Throwable $e) {
            $motivo = $this->motivo($e, $empresa);
            $envio->forceFill(['correo_error' => mb_substr($motivo, 0, 300)])->save();

            return $motivo;
        }
    }

    /**
     * Le envía al proveedor la orden (con su PDF) y lo anota en la orden:
     * correo_enviado_en o correo_error. Devuelve null si salió o el motivo si no.
     */
    public function enviarOrden(Orden $orden): ?string
    {
        $orden->loadMissing(['empresa', 'proveedor']);
        $empresa = $orden->empresa;
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        if (! filter_var($orden->proveedor->correo, FILTER_VALIDATE_EMAIL)) {
            $motivo = "El correo del proveedor no es válido ({$orden->proveedor->correo}).";
            $orden->forceFill(['correo_error' => $motivo])->save();

            return $motivo;
        }

        try {
            $pdf = $this->ordenPdf->contenido($orden);
            $this->mailer($empresa)->to($orden->proveedor->correo, $orden->proveedor->razon_social)
                ->send(new OrdenProveedorMail($orden, $pdf));
            $orden->forceFill(['correo_enviado_en' => now(), 'correo_error' => null])->save();

            return null;
        } catch (Throwable $e) {
            $motivo = $this->motivo($e, $empresa);
            $orden->forceFill(['correo_error' => mb_substr($motivo, 0, 300)])->save();

            return $motivo;
        }
    }

    /** La valorización aprobada de sus equipos, en PDF. Devuelve null si salió o el motivo si no. @param  array{nombre: string, contenido: string}  $pdf */
    public function enviarValorizacionEquipos(ValorizacionProveedor $v, string $destino, array $pdf): ?string
    {
        $empresa = Empresa::findOrFail($v->empresa_id);
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        try {
            $this->mailer($empresa)->to($destino, $v->hoja['contrato']['proveedor'])->send(new ValorizacionProveedorMail($empresa, "{$v->proyecto->codigo} — {$v->proyecto->nombre}", $v->hoja, $pdf));

            return null;
        } catch (Throwable $e) {
            return $this->motivo($e, $empresa);
        }
    }

    /**
     * Manda el comprobante del proveedor a los «Correos de recepción» de la
     * empresa: a cada uno, los archivos que recibe según «Recibe» (facturas:
     * los del comprobante y su informe; guías: los de la guía; ambos: todos). Un correo
     * que no tiene nada que recibir (solo guías y no hay guía) se salta.
     * Los archivos no se guardan: solo viajan en el correo.
     *
     * @param  array<string, array{nombre: string, contenido: string, mime: string}>  $archivos  factura_pdf, factura_xml, guia_pdf, guia_xml, informe_pdf
     * @return array{enviados: array<int, string>, errores: array<string, string>}
     */
    public function enviarComprobante(Comprobante $c, array $archivos): array
    {
        $c->loadMissing(['orden.empresa', 'proveedor', 'moneda']);
        $empresa = $c->orden->empresa;
        $resultado = ['enviados' => [], 'errores' => []];
        $deFactura = array_values(array_intersect_key($archivos, array_flip(['factura_pdf', 'factura_xml', 'informe_pdf'])));
        $deGuia = array_values(array_intersect_key($archivos, array_flip(['guia_pdf', 'guia_xml'])));
        foreach (CorreoRecepcion::where('empresa_id', $empresa->id)->where('activo', true)->orderBy('id')->get() as $destino) {
            $adjuntos = match ($destino->recibe) {
                'facturas' => $deFactura,
                'guias' => $deGuia,
                default => array_merge($deFactura, $deGuia),
            };
            if (! $adjuntos) {
                continue;
            }
            try {
                $this->mailer($empresa)->to($destino->correo)->send(new ComprobanteProveedorMail($c, $adjuntos));
                $resultado['enviados'][] = $destino->correo;
            } catch (Throwable $e) {
                $resultado['errores'][$destino->correo] = $this->motivo($e, $empresa);
            }
        }

        return $resultado;
    }

    /**
     * Aviso de que el proveedor anuló un comprobante, a los correos que lo
     * recibieron. Devuelve null si salió a todos o el motivo del primer error.
     */
    public function avisarAnulacion(Comprobante $c): ?string
    {
        $c->loadMissing(['orden.empresa', 'proveedor', 'moneda']);
        $empresa = $c->orden->empresa;
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        foreach ($c->correo_destinos ?? [] as $correo) {
            try {
                $this->mailer($empresa)->to($correo)->send(new ComprobanteProveedorMail($c, [], true));
            } catch (Throwable $e) {
                return $this->motivo($e, $empresa);
            }
        }

        return null;
    }

    /**
     * Manda el PDF de la guía al «correo de guías» del almacén (Bloque F).
     * El PDF no se guarda. Devuelve null si salió o el motivo si no.
     *
     * @param  array{nombre: string, contenido: string}  $pdf
     */
    public function enviarGuiaAlmacen(EnvioAlmacen $envio, array $pdf): ?string
    {
        $envio->loadMissing(['empresa', 'orden.tipoOrden', 'requerimiento', 'almacen', 'proveedor', 'items.unidadMedida']);
        $empresa = $envio->empresa;
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        if (! $envio->almacen->correo_guias) {
            return 'El almacén '.$envio->almacen->nombre.' no tiene «correo de guías»: pídele al gerente que lo escriba en «Almacenes».';
        }
        try {
            $this->mailer($empresa)->to($envio->almacen->correo_guias, $envio->almacen->nombre)->send(new GuiaAlmacenMail($envio, $pdf));

            return null;
        } catch (Throwable $e) {
            return $this->motivo($e, $empresa);
        }
    }

    /**
     * Manda la guía de un reingreso del proveedor (Bloque F) a los «Correos
     * de recepción» que reciben guías (guías o ambos). El PDF no se guarda.
     *
     * @param  array{nombre: string, contenido: string}  $pdf
     * @return array{enviados: array<int, string>, errores: array<string, string>}
     */
    public function enviarReingreso(ReingresoAlmacen $r, array $pdf): array
    {
        $r->loadMissing(['proveedor', 'item.unidadMedida', 'item.envio.empresa', 'item.envio.orden.tipoOrden', 'item.envio.requerimiento', 'item.envio.almacen']);
        $empresa = $r->item->envio->empresa;
        $resultado = ['enviados' => [], 'errores' => []];
        foreach (CorreoRecepcion::where('empresa_id', $empresa->id)->queRecibe('guias')->orderBy('id')->get() as $destino) {
            try {
                $this->mailer($empresa)->to($destino->correo)->send(new ReingresoProveedorMail($r, $pdf));
                $resultado['enviados'][] = $destino->correo;
            } catch (Throwable $e) {
                $resultado['errores'][$destino->correo] = $this->motivo($e, $empresa);
            }
        }

        return $resultado;
    }

    /**
     * Manda el acta de inspección con sus fotos al correo de equipos del
     * proyecto ($a->enviado_correo). El PDF no se guarda. Devuelve null si
     * salió o el motivo si no.
     *
     * @param  array{nombre: string, contenido: string}  $pdf
     */
    public function enviarActaEquipo(EquipoActa $a, array $pdf, int $fotos): ?string
    {
        $empresa = Empresa::findOrFail($a->empresa_id);
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        try {
            $this->mailer($empresa)->to($a->enviado_correo)->send(new ActaEquipoMail($empresa, $a, $pdf, $fotos));

            return null;
        } catch (Throwable $e) {
            return $this->motivo($e, $empresa);
        }
    }

    /**
     * El reporte diario aprobado, con sus fotos, a los correos de la obra (un
     * solo envío para todos). Devuelve null si salió o el motivo si no.
     *
     * @param  list<string>  $correos
     * @param  array{nombre: string, contenido: string}  $pdf
     */
    public function enviarReporteDiario(Proyecto $proyecto, ReporteDiario $r, array $correos, array $pdf, int $fotos, bool $corregido): ?string
    {
        $empresa = Empresa::findOrFail($proyecto->empresa_id);
        if (! $empresa->tieneCorreoEnvio()) {
            return 'El gerente aún no configuró el «Correo de envío» de la empresa.';
        }
        try {
            $this->mailer($empresa)->to($correos)->send(new ReporteDiarioMail($empresa, $proyecto, $r, $pdf, $fotos, $corregido));

            return null;
        } catch (Throwable $e) {
            return $this->motivo($e, $empresa);
        }
    }

    /** Qué pasó, en palabras simples (y en el log, el detalle técnico). */
    public function motivo(Throwable $e, Empresa $empresa): string
    {
        $texto = $e->getMessage();
        Log::warning('Correo de envío de la empresa '.$empresa->id.' falló: '.$texto);

        return match (true) {
            str_contains($texto, '535') || str_contains($texto, '534') || stripos($texto, 'Username and Password not accepted') !== false
                || stripos($texto, 'authenticat') !== false => 'Gmail no aceptó el correo o la contraseña de aplicación. Revisa que sea una contraseña de aplicación (16 letras) creada en esa misma cuenta y que la verificación en dos pasos esté activa.',
            stripos($texto, 'Connection could not be established') !== false || stripos($texto, 'timed out') !== false
                || stripos($texto, 'getaddrinfo') !== false || stripos($texto, 'Unable to connect') !== false => 'No se pudo conectar con el servidor de Gmail. Revisa la conexión a internet del servidor e inténtalo otra vez.',
            str_contains($texto, '550') || str_contains($texto, '553') || stripos($texto, 'does not comply with RFC') !== false => 'Gmail no aceptó el destinatario: revisa que el correo esté bien escrito.',
            str_contains($texto, '454') || str_contains($texto, '421') || str_contains($texto, '452') => 'Gmail está limitando los envíos de esta cuenta por ahora. Inténtalo más tarde.',
            default => 'No se pudo enviar el correo ('.mb_substr($texto, 0, 120).').',
        };
    }
}
