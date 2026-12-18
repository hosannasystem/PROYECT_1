<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · Reingreso de material a almacén</div>
        <p style="font-size:15px; margin:0 0 14px;">{{ $mensaje }}</p>
        <table style="font-size:13px; border-collapse:collapse; width:100%; margin-bottom:12px;">
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Proveedor</td><td style="padding:3px 0;">{{ $r->proveedor->razon_social }} · RUC {{ $r->proveedor->ruc }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Requerimiento</td><td style="padding:3px 0;">{{ $e->requerimiento->numero }} ({{ $e->requerimiento->area_nombre }})</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Almacén</td><td style="padding:3px 0;">{{ $e->almacen->nombre }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Producto</td><td style="padding:3px 0;">{{ $i->descripcion }} · {{ rtrim(rtrim(number_format((float) $r->cantidad, 3, '.', ','), '0'), '.') }} {{ $i->unidadMedida?->abreviatura }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Observación del almacén</td><td style="padding:3px 0;">{{ $i->comentario }}</td></tr>
            @if ($r->fecha_compromiso)
                <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Fecha de compromiso</td><td style="padding:3px 0;">{{ $r->fecha_compromiso->format('d/m/Y') }}</td></tr>
            @endif
            @if ($r->comentario_proveedor)
                <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Comentario del proveedor</td><td style="padding:3px 0;">{{ $r->comentario_proveedor }}</td></tr>
            @endif
        </table>
        <p style="font-size:13px; margin:0 0 12px;">Archivo adjunto: {{ $nombre }}</p>
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. El PDF no se guarda en el sistema: consérvalo desde este correo.</p>
    </div>
</body>
</html>
