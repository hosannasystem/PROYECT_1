<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · RUC {{ $empresa->ruc }}</div>
        <p style="font-size:15px; margin:0 0 12px;">
            Hola <b>{{ $proveedor->razon_social }}</b>, te hemos enviado el Requerimiento N° <b>{{ $requerimiento->numero }}</b>, para tu atención.
        </p>
        <p style="font-size:14px; margin:0 0 12px;">
            Adjuntamos el PDF con los productos que te corresponden. Para dar tu <b>OK</b> o dejar un comentario, ingresa a tu portal de proveedor con tu RUC y clave:
        </p>
        <p style="margin:0 0 18px;">
            <a href="{{ $portal }}" style="display:inline-block; background:#002060; color:#ffffff; text-decoration:none; padding:10px 18px; border-radius:6px; font-size:14px;">Ir a mi portal de proveedor</a>
        </p>
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. Por favor no respondas a este mensaje.</p>
    </div>
</body>
</html>
