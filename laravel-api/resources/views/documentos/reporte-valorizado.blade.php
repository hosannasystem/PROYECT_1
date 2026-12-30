{{-- Reporte de lo valorizado entre dos fechas (ReporteValorizadoDocumento). $m = monto, $pct = porcentaje, $f = fecha. --}}
@php
    $mayor = max(1, (float) $valorizaciones->max(fn ($v) => max((float) $v['neto'], (float) $v['gastado'])));
    $barra = fn ($n, $de, $color) => (float) $n > 0 ? '<div style="height: 6px; margin: 1px 0; background: '.$color.'; width: '.min(100, max(0.5, round((float) $n * 100 / $de, 2))).'%;"></div>' : '';
    $rojo = fn ($n) => (float) $n < 0 ? 'rojo' : '';
@endphp
@include('documentos.reporte-cabecera', ['titulo' => 'REPORTE DE LO VALORIZADO'])
<table class="tarjetas" style="margin-top: 8px;"><tr>
    @foreach (['Contrato sin IGV' => 'contrato', 'Valorizado en estas fechas' => 'periodo', 'Valorizado acumulado' => 'acumulado', 'Saldo por valorizar' => 'saldo', 'Resultado acumulado' => 'resultado'] as $t => $c)
        <td>{{ $t }}<br><b class="{{ $rojo($total[$c]) }}">{{ $simbolo }} {{ $m($total[$c]) }}</b>@if ($c === 'acumulado') ({{ $pct($total['avance']) }})@endif</td>
    @endforeach
</tr></table>
@foreach ($notas as $n)<p style="margin: 4px 0 0; color: #4b5563;">{{ $n }}</p>@endforeach
@if ($valorizaciones->isEmpty())
<p style="margin-top: 12px; font-weight: bold;">Ninguna valorización cierra en estas fechas.</p>
@else
<div class="junto">
<h2>VALORIZADO CONTRA GASTADO ({{ $simbolo }}) &nbsp; <span class="muestra" style="background: #059669;"></span> Valorizado neto &nbsp; <span class="muestra" style="background: #4f46e5;"></span> Gastado</h2>
<table class="t">
    <thead><tr><th style="width: 130px;">VALORIZACIÓN</th><th style="width: 58px;">ESTADO</th><th></th><th style="width: 72px;">NETO</th><th style="width: 72px;">GASTADO</th><th style="width: 72px;">RESULTADO</th><th style="width: 76px;">NETO ACUM.</th><th style="width: 76px;">GASTADO ACUM.</th><th style="width: 76px;">RESULTADO ACUM.</th></tr></thead>
    <tbody>
    @foreach ($valorizaciones as $v)
        <tr><td>Val. {{ $v['numero'] }}: {{ $f($v['desde']) }} al {{ $f($v['hasta']) }}</td><td class="c">{{ $estados[$v['estado']] }}</td><td>{!! $barra($v['neto'], $mayor, '#059669').$barra($v['gastado'], $mayor, '#4f46e5') !!}</td>
            @foreach (['neto', 'gastado', 'resultado', 'neto_acumulado', 'gastado_acumulado', 'resultado_acumulado'] as $c)<td class="d {{ $rojo($v[$c]) }}">{{ $m($v[$c]) }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
</div>
<div class="junto">
<h2>PROGRAMADO CONTRA EJECUTADO @if (! $avisos['sin_cronograma'])&nbsp; <span class="muestra" style="background: #a5b4fc;"></span> Programado &nbsp; <span class="muestra" style="background: #059669;"></span> Ejecutado @endif</h2>
@if ($avisos['sin_cronograma'])
<p>La obra no tiene un cronograma conforme para comparar.</p>
@else
<table class="t">
    <thead><tr><th style="width: 130px;">VALORIZACIÓN</th><th></th><th style="width: 68px;">PROGRAMADO</th><th style="width: 68px;">EJECUTADO</th><th style="width: 68px;">DIFERENCIA</th><th style="width: 90px;">PROGRAMADO ({{ $simbolo }})</th><th style="width: 90px;">EJECUTADO ({{ $simbolo }})</th></tr></thead>
    <tbody>
    @foreach ($valorizaciones as $v)
        <tr><td>Al {{ $f($v['hasta']) }}</td><td>{!! $barra($v['programado']['acumulado'], 100, '#a5b4fc').$barra($v['ejecutado']['acumulado'], 100, '#059669') !!}</td><td class="d">{{ $pct($v['programado']['acumulado']) }}</td><td class="d">{{ $pct($v['ejecutado']['acumulado']) }}</td><td class="d {{ $rojo($v['diferencia']) }}">{{ $pct($v['diferencia']) }}</td><td class="d">{{ $m($v['programado']['monto_acumulado']) }}</td><td class="d">{{ $m($v['ejecutado']['monto_acumulado']) }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
</div>
<div class="junto">
<h2>DE LO VALORIZADO A LO QUE SE COBRA ({{ $simbolo }})</h2>
<table class="t">
    <thead><tr><th>VALORIZACIÓN</th>@foreach ($columnas as $c)<th style="width: 62px;">{{ $c[0] }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($valorizaciones as $v)<tr><td>Val. {{ $v['numero'] }}</td>@foreach ($columnas as $c => $x)<td class="d">{{ $m($x[1] * (float) $v['pago'][$c]) }}</td>@endforeach</tr>
    @endforeach
        <tr class="total"><td>TOTAL</td>@foreach ($columnas as $c => $x)<td class="d">{{ $m($x[1] * (float) $pago[$c]) }}</td>@endforeach</tr>
    </tbody>
</table>
@foreach ($adelantos as $a)<p style="margin: 4px 0 0;">{{ $a['clave'] === 'directo' ? 'Adelanto directo' : 'Adelanto de materiales' }}: recibido {{ $m($a['recibido']) }}, descontado {{ $m($a['descontado']) }}, falta descontar {{ $m($a['saldo']) }}.</p>@endforeach
</div>
@endif

@foreach (['PARTIDAS VALORIZADAS' => $partidas->filter(fn ($p) => (float) $p['acumulado'] != 0)->values(), 'LO QUE MÁS FALTA VALORIZAR' => $partidas->sortByDesc(fn ($p) => (float) $p['saldo'])->filter(fn ($p) => (float) $p['saldo'] > 0)->values()] as $titulo => $lista)
    @if ($lista->isNotEmpty())
<div class="junto">
<h2>{{ $titulo }}, A COSTO DIRECTO ({{ $simbolo }})@if ($lista->count() > $tope): las {{ $tope }} primeras de {{ $lista->count() }}@endif</h2>
<table class="t">
    <thead><tr><th style="width: 60px;">ÍTEM</th><th>DESCRIPCIÓN</th><th style="width: 80px;">PRESUPUESTO</th><th style="width: 80px;">EN ESTAS FECHAS</th><th style="width: 80px;">ACUMULADO</th><th style="width: 80px;">FALTA</th><th style="width: 54px;">% AVANCE</th></tr></thead>
    <tbody>
    @foreach ($lista->take($tope) as $x)<tr><td>{{ $x['item'] }}</td><td>{{ $x['descripcion'] }}</td><td class="d">{{ $m($x['presupuesto']) }}</td><td class="d">{{ $m($x['periodo']) }}</td><td class="d">{{ $m($x['acumulado']) }}</td><td class="d">{{ $m($x['saldo']) }}</td><td class="d">{{ $pct($x['avance']) }}</td></tr>
    @endforeach
    </tbody>
</table>
</div>
    @endif
@endforeach
</body>
</html>
