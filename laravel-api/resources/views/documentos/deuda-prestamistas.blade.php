{{-- Las cuotas que faltan pagar a los prestamistas (DeudaPrestamistasDocumento). $m = dinero, $f = fecha, $cuando = atraso. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Deuda a prestamistas</title>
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
        <td style="text-align: right;"><h1>DEUDA A PRESTAMISTAS</h1><div>AL {{ $f($hoy) }}</div>@if ($filtros)<div>{{ $filtros }}</div>@endif<div class="gris">Impreso el {{ $impreso }}</div></td>
    </tr>
</table>

<table class="t">
    <thead><tr><th style="width: 11%;">VENCE</th><th style="width: 24%;">PRESTAMISTA</th><th style="width: 29%;">PRÉSTAMO</th><th style="width: 6%;">CUOTA</th><th class="d" style="width: 10%;">MONTO</th><th class="d" style="width: 9%;">INTERÉS</th><th class="d" style="width: 11%;">TOTAL A PAGAR</th></tr></thead>
    <tbody>
    @forelse ($data as $x)
        <tr><td>{{ $f($x['vencimiento']) }}<br><span class="gris">{{ $cuando($x['vencimiento']) }}</span></td><td>{{ $x['prestamista'] }}<br><span class="gris">{{ strlen($x['documento']) === 8 ? 'DNI' : 'RUC' }} {{ $x['documento'] }}</span></td><td>{{ $x['descripcion'] }}<br><span class="gris">{{ $x['fin'] }}</span></td><td>{{ $x['numero'] }} de {{ $x['cuotas'] }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['monto']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['interes']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['total']) }}</td></tr>
    @empty
        <tr><td colspan="7">No hay cuotas por pagar.</td></tr>
    @endforelse
    @foreach ($totales as $x)
        <tr class="total"><td colspan="4">TOTAL {{ $x['moneda'] }} · {{ $x['cuotas'] }} {{ $x['cuotas'] === 1 ? 'cuota' : 'cuotas' }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['monto']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['interes']) }}</td><td class="d">{{ $x['moneda'] }} {{ $m($x['total']) }}</td></tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
