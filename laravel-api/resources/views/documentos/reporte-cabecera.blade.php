{{-- Estilos y cabecera de los reportes de una obra (ReporteObraDocumento). $titulo, $f = fecha. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }} {{ $proyecto['codigo'] }}</title>
    <style>
        @page { margin: 26px 28px 36px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .t td, .t th { border: 0.6px solid #6b7280; padding: 3px 4px; vertical-align: middle; word-wrap: break-word; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .t th { background: #1f497d; color: #fff; }
        .am td { background: #ffff99; font-weight: bold; }
        .c { text-align: center; } .d { text-align: right; white-space: nowrap; } .total td { background: #f2f2f2; font-weight: bold; } .rojo { color: #c00000; font-weight: bold; }
        h2 { font-size: 9px; margin: 12px 0 5px; }
        .tarjetas td { border: 0.6px solid #6b7280; padding: 5px 8px; width: 20%; }
        .tarjetas b { font-size: 11px; }
        .junto { page-break-inside: avoid; }
        .muestra { display: inline-block; width: 9px; height: 6px; }
    </style>
</head>
<body>
<table class="t am">
    <tr>
        <td class="c" style="width: 20%; background: #fff;">@if ($logo)<img src="{{ $logo }}" style="max-width: 110px; max-height: 40px;">@else{{ $empresa->razon_social }}@endif</td>
        <td class="c" style="font-size: 12px;">{{ $titulo }}</td>
        <td class="c" style="width: 24%;">DEL {{ $f($desde) }} AL {{ $f($hasta) }}</td>
    </tr>
    <tr><td colspan="3">OBRA: {{ $proyecto['codigo'] }} — {{ $proyecto['nombre'] }}</td></tr>
</table>
