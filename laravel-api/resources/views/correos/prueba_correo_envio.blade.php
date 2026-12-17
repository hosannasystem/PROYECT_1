<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <p style="font-size:15px; margin:0 0 12px;"><b>¡Funciona!</b></p>
        <p style="font-size:14px; margin:0;">
            El correo de envío de <b>{{ $empresa->razon_social }}</b> ({{ $empresa->correo_envio }}) está bien configurado.
            Desde ahora los requerimientos se enviarán a los proveedores desde esta cuenta.
        </p>
    </div>
</body>
</html>
