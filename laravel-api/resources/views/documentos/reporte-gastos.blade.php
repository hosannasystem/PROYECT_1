{{-- Reporte de gastos entre dos fechas (ReporteGastosDocumento). $m = monto, $pct = porcentaje, $f = fecha. --}}
@php
    $mayorMes = max(1, (float) $tiempo->max(fn ($x) => (float) $x['monto']));
    $mayorGrupo = max(1, (float) $grupos->max(fn ($g) => max((float) $g['presupuesto'], (float) $g['acumulado'])));
    $barra = fn ($n, $de, $color) => (float) $n > 0 ? '<div style="height: 6px; margin: 1px 0; background: '.$color.'; width: '.max(0.5, round((float) $n * 100 / $de, 2)).'%;"></div>' : '';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de gastos {{ $proyecto['codigo'] }}</title>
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
        <td class="c" style="font-size: 12px;">REPORTE DE GASTOS</td>
        <td class="c" style="width: 24%;">DEL {{ $f($desde) }} AL {{ $f($hasta) }}</td>
    </tr>
    <tr><td colspan="3">OBRA: {{ $proyecto['codigo'] }} — {{ $proyecto['nombre'] }}</td></tr>
</table>
<table class="tarjetas" style="margin-top: 8px;"><tr>
    @foreach (['Presupuesto' => 'presupuesto', 'Gastado en estas fechas' => 'periodo', 'Gastado acumulado' => 'acumulado', 'En trámite' => 'tramite', 'Saldo' => 'saldo'] as $t => $c)
        <td>{{ $t }}<br><b class="{{ (float) $total[$c] < 0 ? 'rojo' : '' }}">{{ $simbolo }} {{ $m($total[$c]) }}</b></td>
    @endforeach
</tr></table>
@foreach ($notas as $n)<p style="margin: 4px 0 0; color: #4b5563;">{{ $n }}</p>@endforeach

<h2>PRESUPUESTO CONTRA GASTADO ({{ $simbolo }}) &nbsp; <span class="muestra" style="background: #a5b4fc;"></span> Presupuesto &nbsp; <span class="muestra" style="background: #4f46e5;"></span> Gastado acumulado</h2>
<table class="t">
    <thead><tr><th style="width: 110px;">GRUPO</th><th></th><th style="width: 74px;">PRESUPUESTO</th><th style="width: 74px;">EN ESTAS FECHAS</th><th style="width: 74px;">ACUMULADO</th><th style="width: 66px;">EN TRÁMITE</th><th style="width: 74px;">SALDO</th><th style="width: 48px;">% GASTADO</th></tr></thead>
    <tbody>
    @foreach ($grupos as $g)
        <tr><td>{{ $g['texto'] }}</td><td>{!! $barra($g['presupuesto'], $mayorGrupo, '#a5b4fc').$barra($g['acumulado'], $mayorGrupo, '#4f46e5') !!}</td><td class="d">{{ $m($g['presupuesto']) }}</td><td class="d">{{ $m($g['periodo']) }}</td><td class="d">{{ $m($g['acumulado']) }}</td><td class="d">{{ $m($g['tramite']) }}</td><td class="d {{ (float) $g['saldo'] < 0 ? 'rojo' : '' }}">{{ $m($g['saldo']) }}</td><td class="d">{{ $pct($g['avance']) }}</td></tr>
    @endforeach
        <tr class="total"><td colspan="2">TOTAL</td>@foreach (['presupuesto', 'periodo', 'acumulado', 'tramite', 'saldo'] as $c)<td class="d">{{ $m($total[$c]) }}</td>@endforeach<td class="d">{{ $pct($total['avance']) }}</td></tr>
    </tbody>
</table>

<h2>GASTO POR {{ $por === 'dia' ? 'DÍA' : 'MES' }} ({{ $simbolo }})</h2>
<table class="t">
    <thead><tr><th style="width: 110px;">{{ $por === 'dia' ? 'DÍA' : 'MES' }}</th><th></th><th style="width: 90px;">GASTADO</th><th style="width: 90px;">ACUMULADO</th></tr></thead>
    <tbody>
    @foreach ($tiempo as $x)<tr><td>{{ $cuando($x['clave']) }}</td><td>{!! $barra($x['monto'], $mayorMes, '#4f46e5') !!}</td><td class="d">{{ $m($x['monto']) }}</td><td class="d">{{ $m($x['acumulado']) }}</td></tr>
    @endforeach
    </tbody>
</table>

@foreach (['PARTIDAS QUE MÁS GASTARON' => $partidas, 'GASTOS GENERALES' => $gastos] as $titulo => $lista)
    @if ($lista->isNotEmpty())
<div class="junto">
<h2>{{ $titulo }} ({{ $simbolo }})@if ($lista->count() > $tope): las {{ $tope }} primeras de {{ $lista->count() }}@endif</h2>
<table class="t">
    <thead><tr><th style="width: 60px;">ÍTEM</th><th>DESCRIPCIÓN</th><th style="width: 74px;">PRESUPUESTO</th><th style="width: 74px;">EN ESTAS FECHAS</th><th style="width: 74px;">ACUMULADO</th><th style="width: 66px;">EN TRÁMITE</th><th style="width: 74px;">SALDO</th><th style="width: 48px;">% GASTADO</th></tr></thead>
    <tbody>
    @foreach ($lista->take($tope) as $x)<tr><td>{{ $x['item'] }}</td><td>{{ $x['descripcion'] }}</td><td class="d">{{ $m($x['presupuesto']) }}</td><td class="d">{{ $m($x['periodo']) }}</td><td class="d">{{ $m($x['acumulado']) }}</td><td class="d">{{ $m($x['tramite']) }}</td><td class="d {{ $x['pasada'] ? 'rojo' : '' }}">{{ $m($x['saldo']) }}</td><td class="d">{{ $pct($x['avance']) }}</td></tr>
    @endforeach
    </tbody>
</table>
</div>
    @endif
@endforeach

@foreach ([['COMPRAS POR PROVEEDOR', $proveedores, 'PROVEEDOR', 'proveedor', 'ÓRDENES', 'ordenes'], ['COMPRAS FUERA DE PRESUPUESTO', $fuera, 'DE DÓNDE SALE', 'texto', 'COMPRAS', 'compras']] as [$titulo, $lista, $t1, $c1, $t2, $c2])
    @if ($lista->isNotEmpty())
<div class="junto">
<h2>{{ $titulo }} EN ESTAS FECHAS ({{ $simbolo }})@if ($lista->count() > $tope): los {{ $tope }} primeros de {{ $lista->count() }}@endif</h2>
<table class="t">
    <thead><tr><th>{{ $t1 }}</th><th style="width: 60px;">{{ $t2 }}</th><th style="width: 90px;">GASTADO</th><th style="width: 90px;">EN TRÁMITE</th></tr></thead>
    <tbody>
    @foreach ($lista->take($tope) as $x)<tr><td>{{ $x[$c1] }}</td><td class="c">{{ $x[$c2] }}</td><td class="d">{{ $m($x['gastado']) }}</td><td class="d">{{ $m($x['tramite']) }}</td></tr>
    @endforeach
    </tbody>
</table>
</div>
    @endif
@endforeach
</body>
</html>
