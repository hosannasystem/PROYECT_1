<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · Equipos</div>
        <p style="font-size:15px; margin:0 0 14px;">Se envía el <b>acta de inspección de {{ $a->clase }}</b> N.° {{ $a->numero }}{{ $a->envios > 0 ? ', corregida' : '' }}. Está por aprobar.</p>
        <table style="font-size:13px; border-collapse:collapse; width:100%; margin-bottom:12px;">
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Equipo</td><td style="padding:3px 0;">{{ $a->equipo_codigo }} — {{ $a->equipo_nombre }} ({{ $a->tipo }})</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Proyecto</td><td style="padding:3px 0;">{{ $a->proyecto->codigo }} — {{ $a->proyecto->nombre }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Fecha de {{ $a->clase }}</td><td style="padding:3px 0;">{{ $a->fecha->format('d/m/Y') }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Elaborado por</td><td style="padding:3px 0;">{{ $a->enviado_nombre }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Fotos</td><td style="padding:3px 0;">{{ $fotos }}</td></tr>
        </table>
        <p style="font-size:13px; margin:0 0 12px;">Archivo adjunto: {{ $nombre }}</p>
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. El PDF y las fotos no se guardan en el sistema: consérvalos desde este correo.</p>
    </div>
</body>
</html>
