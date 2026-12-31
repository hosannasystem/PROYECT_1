<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:24px; background:#f4f5f7; font-family:Arial, Helvetica, sans-serif; color:#1f2937;">
    <div style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:10px; padding:24px; border:1px solid #e5e7eb;">
        <div style="font-size:13px; color:#6b7280; margin-bottom:12px;">{{ $empresa->razon_social }} · RUC {{ $empresa->ruc }}</div>
        <p style="font-size:15px; margin:0 0 12px;">
            Hola <b>{{ $hoja['contrato']['proveedor'] }}</b>, te enviamos la valorización aprobada de tus equipos.
        </p>
        <table style="font-size:14px; margin:0 0 14px; border-collapse:collapse;">
            @foreach ([['Valorización', 'N° '.str_pad((string) $hoja['numero'], 2, '0', STR_PAD_LEFT)], ['Proyecto', $proyecto], ['Contrato', $hoja['contrato']['numero']], ['Periodo', $f($hoja['desde']).' al '.$f($hoja['hasta'])], ['Total a pagar (inc. IGV)', $hoja['contrato']['simbolo'].' '.number_format($hoja['pie']['actual']['pagar'], 2)]] as [$t, $v])
                <tr><td style="padding:3px 16px 3px 0; color:#6b7280;">{{ $t }}</td><td style="padding:3px 0;"><b>{{ $v }}</b></td></tr>
            @endforeach
        </table>
        <p style="font-size:14px; margin:0 0 18px;">Adjuntamos el PDF con el detalle y el resumen de horómetro como sustento. Si tienes usuario en el portal de proveedores, entra a «Mis valorizaciones» para aprobarla u observarla.</p>
        <p style="font-size:12px; color:#9ca3af; margin:0;">Este correo lo envió el sistema de {{ $empresa->razon_social }}. Por favor no respondas a este mensaje.</p>
    </div>
</body>
</html>
