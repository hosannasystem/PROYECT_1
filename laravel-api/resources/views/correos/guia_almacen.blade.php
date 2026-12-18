<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · Envío de material a almacén</div>
        <p style="font-size:15px; margin:0 0 14px;">{{ $mensaje }}</p>
        <table style="font-size:13px; border-collapse:collapse; width:100%; margin-bottom:12px;">
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Almacén</td><td style="padding:3px 0;">{{ $e->almacen->nombre }} ({{ $e->almacen->codigo }})</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Guía</td><td style="padding:3px 0;">{{ $e->guia }} del {{ $e->guia_fecha->format('d/m/Y') }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Proveedor</td><td style="padding:3px 0;">{{ $e->proveedor->razon_social }} · RUC {{ $e->proveedor->ruc }}</td></tr>
        </table>
        <table style="font-size:13px; border-collapse:collapse; width:100%; margin-bottom:12px;">
            <tr style="background:#f3f4f6;">
                <th style="padding:5px; text-align:center; border:1px solid #e5e7eb;">Ítem</th>
                <th style="padding:5px; text-align:left; border:1px solid #e5e7eb;">Descripción</th>
                <th style="padding:5px; text-align:center; border:1px solid #e5e7eb;">U.M.</th>
                <th style="padding:5px; text-align:right; border:1px solid #e5e7eb;">Cantidad</th>
            </tr>
            @foreach ($e->items as $i)
                <tr>
                    <td style="padding:5px; text-align:center; border:1px solid #e5e7eb;">{{ $i->item }}</td>
                    <td style="padding:5px; border:1px solid #e5e7eb;">{{ $i->descripcion }}</td>
                    <td style="padding:5px; text-align:center; border:1px solid #e5e7eb;">{{ $i->unidadMedida?->abreviatura }}</td>
                    <td style="padding:5px; text-align:right; border:1px solid #e5e7eb;">{{ rtrim(rtrim(number_format((float) $i->cantidad, 3, '.', ','), '0'), '.') }}</td>
                </tr>
            @endforeach
        </table>
        <p style="font-size:13px; margin:0 0 12px;">Archivo adjunto: {{ $nombre }}</p>
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. El PDF no se guarda en el sistema: consérvalo desde este correo.</p>
    </div>
</body>
</html>
