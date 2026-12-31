{{-- Lo que falta pagar a los proveedores (PagosPendientesDocumento). $m = dinero, $f = fecha, $cuando = atraso. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Pagos por pagar</title>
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
        .t th.d { white-space: normal; }
        .t .total td { background: #ffff00; color: #000; font-weight: bold; }
        .gris { color: #6b7280; font-size: 7px; }
    </style>
</head>
<body>
<table class="cabecera">
    <tr>
        <td style="width: 90px;">@if ($logo)<img src="{{ $logo }}" alt="" style="max-width: 80px; max-height: 46px;">@endif</td>
        <td><div class="empresa">{{ $empresa->razon_social }}</div><div class="gris">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div></td>
        <td style="text-align: right;"><h1>PAGOS POR PAGAR A PROVEEDORES</h1><div>AL {{ $f($hoy) }}</div>@if ($filtros)<div>{{ $filtros }}</div>@endif<div class="gris">Impreso el {{ $impreso }}</div></td>
    </tr>
</table>

<table class="t">
    <thead><tr><th style="width: 7%;">N.º DE PROGRAMACIÓN</th><th style="width: 8%;">FECHA DE PAGO</th><th style="width: 15%;">PROVEEDOR</th><th style="width: 10%;">COMPROBANTE / ORDEN</th><th style="width: 8%;">PROYECTO</th><th style="width: 16%;">GLOSA</th><th style="width: 6%;">VENCE</th><th class="d" style="width: 7.5%;">MONTO DE COMPROBANTE</th><th class="d" style="width: 7.5%;">POR PAGAR AL PROVEEDOR</th><th class="d" style="width: 7.5%;">DETRACCIÓN POR PAGAR</th><th class="d" style="width: 7.5%;">SALDO A PAGAR</th></tr></thead>
    <tbody>
    @forelse ($data as $x)
        <tr><td>{{ $x['programacion']['numero'] }}</td><td>{{ $f($x['fecha_pago']) }}<br><span class="gris">{{ $cuando($x['fecha_pago']) }}</span></td><td>{{ $x['proveedor'] }}<br><span class="gris">RUC {{ $x['ruc'] }}</span></td><td>{{ $x['tipo'] }} {{ $x['serie'] }}-{{ $x['numero'] }}<br>{{ $x['orden']['tipo'] }} {{ $x['orden']['numero'] }}</td><td>{{ $x['proyecto'] ?? 'CORPORATIVO' }}</td><td>{{ $x['glosa'] ?? '—' }}</td><td>{{ $f($x['vencimiento']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['monto']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['por_pagar']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['detraccion_por_pagar']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['por_pagar'] + $x['detraccion_por_pagar']) }}</td></tr>
    @empty
        <tr><td colspan="11">No hay pagos pendientes.</td></tr>
    @endforelse
    @foreach ($totales as $x)
        <tr class="total"><td colspan="7">TOTAL {{ $x['moneda'] }} · {{ $x['comprobantes'] }} {{ $x['comprobantes'] === 1 ? 'comprobante' : 'comprobantes' }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['monto']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['por_pagar']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['detraccion']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['saldo']) }}</td></tr>
    @endforeach
    </tbody>
</table>

@if ($proveedores->count() > 1)
    <h2>Por proveedor</h2>
    <table class="t">
        <thead><tr><th style="width: 29%;">PROVEEDOR</th><th style="width: 11%;">RUC</th><th style="width: 10%;">COMPROBANTES</th><th class="d" style="width: 12.5%;">MONTO DE COMPROBANTE</th><th class="d" style="width: 12.5%;">POR PAGAR AL PROVEEDOR</th><th class="d" style="width: 12.5%;">DETRACCIÓN POR PAGAR</th><th class="d" style="width: 12.5%;">SALDO A PAGAR</th></tr></thead>
        <tbody>
        @foreach ($proveedores as $x)
            <tr><td>{{ $x['proveedor'] }}</td><td>{{ $x['ruc'] }}</td><td>{{ $x['comprobantes'] }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['monto']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['por_pagar']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['detraccion']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['saldo']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif
</body>
</html>
