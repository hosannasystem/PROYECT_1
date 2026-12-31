{{-- Reporte de pagos a proveedores (ReportePagosDocumento). $m = dinero, $f = fecha. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de pagos</title>
    <style>
        @page { margin: 22px 24px 36px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; }
        .cabecera { border-bottom: 2px solid #002060; margin-bottom: 8px; }
        .cabecera td { vertical-align: middle; padding-bottom: 6px; }
        .empresa { font-size: 12px; font-weight: bold; color: #002060; }
        h1 { font-size: 13px; margin: 0; color: #002060; }
        h2 { font-size: 9.5px; margin: 12px 0 4px; color: #002060; }
        .t { table-layout: fixed; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .t th { background: #002060; color: #fff; padding: 4px 3px; border: 0.5px solid #9ca3af; text-align: left; font-size: 7px; }
        .t td { padding: 3px; border: 0.5px solid #d1d5db; vertical-align: top; word-wrap: break-word; }
        .t .d { text-align: right; white-space: nowrap; }
        .t .total td { background: #ffff00; color: #000; font-weight: bold; }
        .gris { color: #6b7280; font-size: 7px; }
    </style>
</head>
<body>
<table class="cabecera">
    <tr>
        <td style="width: 90px;">@if ($logo)<img src="{{ $logo }}" alt="" style="max-width: 80px; max-height: 46px;">@endif</td>
        <td><div class="empresa">{{ $empresa->razon_social }}</div><div class="gris">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div></td>
        <td style="text-align: right;"><h1>REPORTE DE PAGOS</h1><div>{{ $subtitulo }}</div>@if ($filtros)<div>{{ $filtros }}</div>@endif<div class="gris">Impreso el {{ $impreso }}</div></td>
    </tr>
</table>

@foreach ([['Por proveedor', $proveedores, 'PROVEEDOR', 'proveedor', 'RUC', 'ruc', '34%', '14%'], ['Por proyecto', $proyectos, 'PROYECTO', 'proyecto', 'NOMBRE', 'proyecto_nombre', '14%', '34%']] as [$titulo, $grupo, $t1, $c1, $t2, $c2, $a1, $a2])
    <h2>{{ $titulo }}</h2>
    <table class="t">
        <thead><tr><th style="width: {{ $a1 }};">{{ $t1 }}</th><th style="width: {{ $a2 }};">{{ $t2 }}</th><th style="width: 7%;">PAGOS</th><th class="d" style="width: 15%;">AL PROVEEDOR</th><th class="d" style="width: 15%;">DETRACCIÓN</th><th class="d" style="width: 15%;">TOTAL PAGADO</th></tr></thead>
        <tbody>
        @forelse ($grupo as $x)
            <tr><td>{{ $x[$c1] }}</td><td>{{ $x[$c2] }}</td><td>{{ $x['pagos'] }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['al_proveedor']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['detraccion']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['total']) }}</td></tr>
        @empty
            <tr><td colspan="6">No hay pagos en estas fechas.</td></tr>
        @endforelse
        @foreach ($totales as $x)
            <tr class="total"><td colspan="2">TOTAL {{ $x['moneda'] }}</td><td>{{ $x['pagos'] }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['al_proveedor']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['detraccion']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['total']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endforeach

@if ($data->isNotEmpty())
    <h2>Detalle de los pagos</h2>
    <table class="t">
        <thead><tr><th style="width: 7%;">FECHA</th><th style="width: 17%;">PROVEEDOR</th><th style="width: 8%;">COMPROBANTE</th><th style="width: 9%;">ORDEN</th><th style="width: 16%;">GLOSA</th><th style="width: 7%;">PROYECTO</th><th style="width: 8%;">PAGO</th><th style="width: 9%;">N.º DE OPERACIÓN</th><th style="width: 10%;">SALE DE LA CUENTA</th><th class="d" style="width: 9%;">MONTO</th></tr></thead>
        <tbody>
        @foreach ($data as $x)
            <tr><td>{{ $f($x['fecha']) }}</td><td>{{ $x['proveedor'] }}<br><span class="gris">RUC {{ $x['ruc'] }}</span></td><td>{{ $x['comprobante'] }}</td><td>{{ $x['orden'] }}</td><td>{{ $x['glosa'] ?? '—' }}</td><td>{{ $x['proyecto'] }}</td><td>{{ $x['pago'] }}</td><td>{{ $x['operacion'] }}</td><td>{{ $x['sale_de'] ?? '—' }}@if ($x['salio'])<br><span class="gris">Salió {{ $x['salio'] }}</span>@endif</td><td class="d">{{ $x['moneda'] }} {{ $m($x['monto']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif
</body>
</html>
