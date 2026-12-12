<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: 'Helvetica', sans-serif; font-size: 11px; color: #1F2937; }
        .titulo { font-size: 16px; font-weight: bold; margin-bottom: 10px; }
        .bloque-qr { margin-top: 24px; text-align: center; }
        .bloque-qr .texto { font-size: 8px; color: #9CA3AF; margin-top: 4px; }
    </style>
</head>
<body>
    <div class="titulo">{{ $titulo ?? 'Documento de ejemplo' }}</div>

    <p>Reemplazá este contenido por el layout real del documento que necesite tu dominio
    (datos del registro, firmas, lo que corresponda).</p>

    @if(!empty($qrSvg))
        <div class="bloque-qr">
            {!! $qrSvg !!}
            <div class="texto">Escaneá para verificar la autenticidad de este documento</div>
        </div>
    @endif
</body>
</html>
