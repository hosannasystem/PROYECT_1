<?php

namespace App\Services;

use App\Mail\OrdenProveedorMail;
use App\Mail\PruebaCorreoEnvioMail;
use App\Mail\RequerimientoProveedorMail;
use App\Models\Empresa;
use App\Models\Orden;
use App\Models\RequerimientoEnvio;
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

    /** Qué pasó, en palabras simples (y en el log, el detalle técnico). */
    public function motivo(Throwable $e, Empresa $empresa): string
    {
        $texto = $e->getMessage();
        Log::warning('Correo de envío de la empresa '.$empresa->id.' falló: '.$texto);

        return match (true) {
            str_contains($texto, '535') || str_contains($texto, '534') || stripos($texto, 'Username and Password not accepted') !== false
                || stripos($texto, 'authenticat') !== false
                => 'Gmail no aceptó el correo o la contraseña de aplicación. Revisa que sea una contraseña de aplicación (16 letras) creada en esa misma cuenta y que la verificación en dos pasos esté activa.',
            stripos($texto, 'Connection could not be established') !== false || stripos($texto, 'timed out') !== false
                || stripos($texto, 'getaddrinfo') !== false || stripos($texto, 'Unable to connect') !== false
                => 'No se pudo conectar con el servidor de Gmail. Revisa la conexión a internet del servidor e inténtalo otra vez.',
            str_contains($texto, '550') || str_contains($texto, '553') || stripos($texto, 'does not comply with RFC') !== false
                => 'Gmail no aceptó el destinatario: revisa que el correo esté bien escrito.',
            str_contains($texto, '454') || str_contains($texto, '421') || str_contains($texto, '452')
                => 'Gmail está limitando los envíos de esta cuenta por ahora. Inténtalo más tarde.',
            default => 'No se pudo enviar el correo ('.mb_substr($texto, 0, 120).').',
        };
    }
}
