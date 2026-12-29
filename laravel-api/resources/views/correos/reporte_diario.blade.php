<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · Reporte diario de obra</div>
        <p style="font-size:15px; margin:0 0 14px;">Se envía el <b>reporte diario del {{ $r->fecha->format('d/m/Y') }}</b>{{ $corregido ? ', corregido' : '' }}, ya aprobado.</p>
        <table style="font-size:13px; border-collapse:collapse; width:100%; margin-bottom:12px;">
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Obra</td><td style="padding:3px 0;">{{ $proyecto->codigo }} — {{ $proyecto->nombre }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Lo envió</td><td style="padding:3px 0;">{{ $r->enviado_nombre }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Lo aprobó</td><td style="padding:3px 0;">{{ $r->revisado_nombre }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Fotos</td><td style="padding:3px 0;">{{ $fotos }}</td></tr>
        </table>
        <p style="font-size:13px; margin:0 0 12px;">Archivo adjunto: {{ $nombre }}</p>
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. Las fotos no se guardan en el sistema: consérvalas desde este correo.</p>
    </div>
</body>
</html>
