{{-- La valorización para cobrar (ValorizacionDocumento): pago, montos por partida y control. $m = monto con 2 decimales, $n = metrado, $pct = parte del total. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Valorización {{ $codigo }}</title>
    <style>
        @page { margin: 26px 28px 36px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .t td, .t th { border: 0.6px solid #6b7280; padding: 3px 4px; vertical-align: middle; word-wrap: break-word; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .chico td, .chico th { font-size: 6.2px; padding: 2px 2.5px; }
        .am td { background: #ffff99; font-weight: bold; }
        .t th { background: #1f497d; color: #fff; }
        .c { text-align: center; } .d { text-align: right; white-space: nowrap; } .tit { font-weight: bold; } .gris td { background: #f2f2f2; } .total td { background: #ffff99; font-weight: bold; }
        .datos td { padding: 1.5px 4px; vertical-align: top; }
        h2 { font-size: 9px; margin: 12px 0 5px; }
        .aparte { page-break-before: always; }
        .junto { page-break-inside: avoid; }
        .firmas { page-break-inside: avoid; margin-top: 52px; }
        .firmas td { width: 33.33%; text-align: center; padding: 0 18px; vertical-align: top; }
        .firmas div { border-top: 0.6px solid #111827; padding-top: 3px; }
    </style>
</head>
<body>
<table class="t am">
    <tr>
        <td class="c" style="width: 20%; background: #fff;">@if ($logo)<img src="{{ $logo }}" style="max-width: 110px; max-height: 40px;">@else{{ $empresa->razon_social }}@endif</td>
        <td colspan="2" class="c" style="font-size: 12px;">VALORIZACIÓN N° {{ $v->numero }}</td>
    </tr>
    <tr><td colspan="2">PERIODO: {{ $periodo }}</td><td class="c" style="width: 26%;">CÓDIGO: {{ $codigo }}</td></tr>
</table>
@if ($estado)<p style="color: #c00000; font-weight: bold; margin: 6px 0 0 4px;">{{ $estado }}</p>@endif
<table class="datos" style="margin: 6px 0 4px;">
    @foreach (array_chunk($cabecera, 2, true) as $par)<tr>@foreach ($par as $que => $valor)<td style="width: 105px; font-weight: bold;">{{ $que }}:</td><td style="width: 270px;">{{ $valor instanceof \Illuminate\Support\Carbon ? $valor->format('d/m/Y') : ($valor ?: '—') }}</td>@endforeach</tr>
    @endforeach
</table>

<h2>RESUMEN DE PAGO ({{ $moneda }})</h2>
<table class="t">
    <thead><tr><th>CONCEPTO</th>@if ($v->numero > 1)<th style="width: 110px;">ACUMULADO ANTERIOR</th>@endif<th style="width: 110px;">VALORIZACIÓN {{ $v->numero }}</th>@if ($v->numero > 1)<th style="width: 110px;">ACUMULADO ACTUAL</th>@endif</tr></thead>
    <tbody>
    @foreach ($pago as $x)
        <tr class="{{ $x['clave'] === 'cancelar' ? 'total' : ($x['fuerte'] ? 'gris tit' : '') }}">
            <td>{{ $x['texto'] }}@if ($x['nota'])<br><span style="color: #4b5563;">{{ $x['nota'] }}</span>@endif</td>
            @if ($v->numero > 1)<td class="d">{{ $m($x['anterior']) }}</td>@endif<td class="d">{{ $m($x['actual']) }}</td>@if ($v->numero > 1)<td class="d">{{ $m(bcadd($x['anterior'], $x['actual'], 2)) }}</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>
@if ($adelantos->isNotEmpty())
<div class="junto">
<h2>ADELANTOS DE LA OBRA, SIN IGV ({{ $moneda }})</h2>
<table class="t">
    <tr><th>ADELANTO</th><th style="width: 110px;">RECIBIDO</th><th style="width: 110px;">DESCONTADO</th><th style="width: 110px;">FALTA DESCONTAR</th></tr>
    @foreach ($adelantos as $a)<tr><td>{{ $a['nombre'] }}</td><td class="d">{{ $m($a['recibido']) }}</td><td class="d">{{ $m($a['descontado']) }}</td><td class="d tit">{{ $m($a['saldo']) }}</td></tr>
    @endforeach
</table>
</div>
@endif

<h2 class="aparte">MONTOS POR PARTIDA ({{ $moneda }})</h2>
<table class="t chico">
    <thead>
        <tr><th rowspan="2" style="width: 36px;">ÍTEM</th><th rowspan="2">DESCRIPCIÓN</th><th rowspan="2" style="width: 20px;">UND</th><th colspan="3">PRESUPUESTO</th>@foreach ($grupos as $g)<th colspan="3">{{ $g }}</th>@endforeach</tr>
        <tr><th style="width: 38px;">METRADO</th><th style="width: 40px;">PRECIO</th><th style="width: 48px;">TOTAL</th>@foreach ($grupos as $g)<th style="width: 38px;">METRADO</th><th style="width: 46px;">TOTAL</th><th style="width: 38px;">%</th>@endforeach</tr>
    </thead>
    <tbody>
    @forelse ($filas->where('va', true) as $f)
        <tr class="{{ $f['es_titulo'] ? 'tit' : '' }}">
            <td>{{ $f['item'] }}</td><td style="padding-left: {{ 3 + 4 * ($f['nivel'] - 1) }}px;">{{ $f['descripcion'] }}</td>
            <td class="c">{{ $f['es_titulo'] ? '' : $f['unidad'] }}</td><td class="d">{{ $f['es_titulo'] ? '' : $n($f['metrado']) }}</td><td class="d">{{ $f['es_titulo'] ? '' : $n($f['precio']) }}</td><td class="d">{{ $m($f['presupuesto']) }}</td>
            @foreach ($grupos as $g => $x)<td class="d">{{ $f['es_titulo'] || ! (float) $f["metrado_$g"] ? '' : $n($f["metrado_$g"]) }}</td><td class="d">{{ (float) $f[$g] ? $m($f[$g]) : '' }}</td><td class="d">{{ (float) $f[$g] ? $pct($f[$g], $f['presupuesto']) : '' }}</td>@endforeach
        </tr>
    @empty
        <tr><td colspan="{{ 6 + 3 * count($grupos) }}" class="c">Sin metrados en estas fechas.</td></tr>
    @endforelse
    @foreach ($pie as $x)
        <tr class="gris {{ in_array($x['clave'], ['costo_directo', 'subtotal', 'total'], true) ? 'tit' : '' }}">
            <td colspan="5">{{ mb_strtoupper($x['concepto']) }}{{ $x['porcentaje'] === null ? '' : ' ('.number_format($x['porcentaje'], 2).' %)' }}</td><td class="d">{{ $m($x['presupuesto']) }}</td>
            @foreach ($grupos as $g => $t)<td></td><td class="d">{{ $m($x[$g]) }}</td><td class="d">{{ $pct($x[$g], $x['presupuesto']) }}</td>@endforeach
        </tr>
    @endforeach
    </tbody>
</table>

<h2 class="aparte">CONTROL DE VALORIZACIONES ({{ $moneda }})</h2>
<table class="t">
    <thead><tr><th style="width: 22px;">N°</th><th style="width: 66px;">PERIODO</th>@foreach ($control as [$t])<th>{{ $t }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($vals as $x)
        <tr><td class="c">{{ $x->numero }}</td><td>{{ $x->desde->format('d/m/Y') }} al {{ $x->hasta->format('d/m/Y') }}</td>@foreach ($control as $c => [, $signo])<td class="d">{{ $m($signo * (float) $pagos[$x->id][$c] ?: 0) }}</td>@endforeach</tr>
    @endforeach
        <tr class="total"><td colspan="2">TOTAL</td>@foreach ($control as $c => [, $signo])<td class="d">{{ $m($signo * (float) $pagos->reduce(fn ($t, $p) => bcadd($t, $p[$c], 2), '0') ?: 0) }}</td>@endforeach</tr>
    </tbody>
</table>

<h2>PROGRAMADO CONTRA EJECUTADO, SIN IGV</h2>
@if ($avance->isEmpty())
<p>La obra no tiene un cronograma conforme.</p>
@else
<table class="t">
    <thead>
        <tr><th rowspan="2" style="width: 22px;">N°</th><th rowspan="2" style="width: 66px;">PERIODO</th><th colspan="3">PROGRAMADO</th><th colspan="3">EJECUTADO</th><th colspan="3">DIFERENCIA</th></tr>
        <tr>@foreach ([1, 2] as $x)<th>% PERIODO</th><th>% ACUMULADO</th><th>ACUMULADO ({{ $moneda }})</th>@endforeach<th>%</th><th>{{ $moneda }}</th><th>LA OBRA VA</th></tr>
    </thead>
    <tbody>
    @foreach ($vals as $x)
        @php($a = $avance[$x->id])
        <tr>
            <td class="c">{{ $x->numero }}</td><td>{{ $x->desde->format('d/m/Y') }} al {{ $x->hasta->format('d/m/Y') }}</td>
            @foreach ([$a['programado'], $a['ejecutado']] as $y)<td class="d">{{ $m($y['periodo']) }} %</td><td class="d">{{ $m($y['acumulado']) }} %</td><td class="d">{{ $m($y['monto_acumulado']) }}</td>@endforeach
            <td class="d">{{ $m($a['diferencia']) }} %</td><td class="d">{{ $m($a['diferencia_monto']) }}</td><td class="c tit">{{ $a['texto'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif
@if ($conforme)<p>{{ $conforme }}</p>@endif
<table class="firmas"><tr>
    @foreach ($firmas as $x)<td><div>{{ $x['nombre'] }}<br><b>{{ $x['area'] }}</b></div></td>@endforeach
</tr></table>
</body>
</html>
