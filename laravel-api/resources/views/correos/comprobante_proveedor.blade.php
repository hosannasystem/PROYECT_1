<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · Comprobantes de proveedores</div>
        @if ($anulado)
            <p style="font-size:15px; margin:0 0 12px; color:#b91c1c;"><b>Comprobante ANULADO por el proveedor.</b></p>
            <p style="font-size:14px; margin:0 0 12px;">{{ $mensaje }}</p>
            <p style="font-size:14px; margin:0 0 12px;"><b>Motivo:</b> {{ $c->motivo_anulacion }}</p>
        @else
            <p style="font-size:15px; margin:0 0 14px;">{{ $mensaje }}</p>
        @endif
        <table style="font-size:13px; border-collapse:collapse; width:100%; margin-bottom:12px;">
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">N.º de registro</td><td style="padding:3px 0;">{{ $c->numero_registro }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Proveedor</td><td style="padding:3px 0;">{{ $c->proveedor->razon_social }} · RUC {{ $c->proveedor->ruc }}</td></tr>
            <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Comprobante</td><td style="padding:3px 0;">{{ $c->tipo_comprobante }} {{ $c->serie_numero }} del {{ $c->fecha_emision->format('d/m/Y') }}</td></tr>
            @if ($c->fecha_vencimiento)
                <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Vencimiento</td><td style="padding:3px 0;">{{ $c->fecha_vencimiento->format('d/m/Y') }}</td></tr>
            @endif
            @if ($c->detraccion !== null)
                <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Detracción</td><td style="padding:3px 0;">
                    {{ $c->detraccion_tasa !== null ? rtrim(rtrim($c->detraccion_tasa, '0'), '.').' % · ' : '' }}detracción {{ number_format((float) $c->detraccion, 2) }} · corriente {{ number_format((float) $c->corriente, 2) }} · cuenta {{ $c->detraccion_cuenta }}
                </td></tr>
            @endif
            @if ($c->guia_serie)
                <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Guía</td><td style="padding:3px 0;">{{ $c->guia_serie }}-{{ $c->guia_numero }} del {{ $c->guia_fecha->format('d/m/Y') }}</td></tr>
            @endif
            @if ($c->informe_numero)
                <tr><td style="padding:3px 8px 3px 0; color:#6b7280;">Informe</td><td style="padding:3px 0;">{{ $c->informe_numero }} del {{ $c->informe_fecha->format('d/m/Y') }}</td></tr>
            @endif
        </table>
        @if ($nombres)
            <p style="font-size:13px; margin:0 0 12px;">Archivos adjuntos: {{ implode(', ', $nombres) }}</p>
        @endif
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. Los archivos no se guardan en el sistema: consérvalos desde este correo.</p>
    </div>
</body>
</html>
