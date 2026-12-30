{{-- Reporte del personal entre dos fechas (ReportePersonalDocumento). $m = monto u horas, $n = personas, $pct = porcentaje, $f = fecha. --}}
@php
    $barra = fn ($x, $de, $color) => (float) $x > 0 ? '<div style="height: 6px; margin: 1px 0; background: '.$color.'; width: '.min(100, max(0.5, round((float) $x * 100 / max($de, 0.01), 2))).'%;"></div>' : '';
    $rojo = fn ($x) => (float) $x > 0 ? 'rojo' : '';
    $mayor = $tiempo->max('personas') ?: 1;
    $horasMayor = max(1, (float) $horas_cargos->max(fn ($x) => max((float) $x['reales'], (float) $x['apu'])));
@endphp
@include('documentos.reporte-cabecera', ['titulo' => 'REPORTE DEL PERSONAL'])
<table class="tarjetas" style="margin-top: 8px;"><tr>
    <td>Personas que trabajaron<br><b>{{ $total['personas'] }}</b></td>
    <td>Promedio por día<br><b>{{ $n($total['promedio']) }}</b> ({{ $total['dias'] }} {{ $total['dias'] === 1 ? 'día' : 'días' }} con gente)</td>
    <td>Horas trabajadas<br><b>{{ $m($total['horas']) }}</b></td>
    <td>Asistencia<br><b>{{ $pct($total['porcentaje']) }}</b> ({{ $total['faltas'] }} {{ $total['faltas'] === 1 ? 'falta' : 'faltas' }})</td>
    <td>{{ $con_mensual ? 'Costo de planillas' : 'Costo de planilla quincenal' }}<br><b>{{ $total['costo'] === null ? '—' : 'S/ '.$m($total['costo']) }}</b></td>
</tr></table>
@foreach ($notas as $x)<p style="margin: 4px 0 0; color: #4b5563;">{{ $x }}</p>@endforeach

<h2>{{ $por === 'dia' ? 'PERSONAS POR DÍA (SOLO LOS DÍAS CON GENTE)' : 'PROMEDIO DE PERSONAS POR DÍA, MES A MES' }}</h2>
@if (! $total['personas'])
<p>Nadie trabajó en estas fechas, según el tareo.</p>
@else
<table class="t">
    <thead><tr><th style="width: 90px;">{{ $por === 'dia' ? 'DÍA' : 'MES' }}</th><th></th><th style="width: 52px;">PERSONAS</th><th style="width: 56px;">HORAS</th>@foreach ($columnas as $c)<th style="width: 52px;">{{ $c }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($tiempo->where('personas', '>', 0) as $x)<tr><td>{{ $cuando($x['clave']) }}</td><td>{!! $barra($x['personas'], $mayor, '#4f46e5') !!}</td><td class="d">{{ $n($x['personas']) }}</td><td class="d">{{ $m($x['horas']) }}</td>@foreach ($x['cargos'] as $y)<td class="d">{{ $n($y) }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
@endif

@if ($meses->isNotEmpty())
<div class="junto">
<h2>ASISTENCIA Y FALTAS: DÍAS DE TODAS LAS PERSONAS</h2>
<table class="t">
    <thead><tr><th style="width: 90px;">MES</th><th>PERSONAS</th><th>TRABAJÓ</th><th>FALTÓ</th><th>JUSTIFICADAS</th><th>% ASISTENCIA</th>@foreach ($letras as $l)<th title="{{ $l['descripcion'] }}">{{ $l['abreviatura'] }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($meses as $x)<tr><td>{{ $cuando($x['mes']) }}</td><td class="d">{{ $x['personas'] }}</td><td class="d">{{ $x['asistio'] }}</td><td class="d {{ $rojo($x['faltas']) }}">{{ $x['faltas'] }}</td><td class="d">{{ $x['justificadas'] }}</td><td class="d">{{ $pct($x['porcentaje']) }}</td>@foreach ($letras as $l)<td class="d">{{ $x['letras'][$l['id']] ?? 0 }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
<p style="margin: 4px 0 0;">{{ $letras->map(fn ($l) => $l['abreviatura'].' = '.$l['descripcion'])->join(' · ') }}</p>
</div>
@endif

@if ($partidas->isNotEmpty())
<div class="junto">
<h2>HORAS USADAS CONTRA LAS DEL APU &nbsp; <span class="muestra" style="background: #a5b4fc;"></span> APU &nbsp; <span class="muestra" style="background: #4f46e5;"></span> Usadas</h2>
<table class="t">
    <thead><tr><th style="width: 130px;">CARGO</th><th></th><th style="width: 80px;">USADAS</th><th style="width: 80px;">APU</th><th style="width: 80px;">DIFERENCIA</th><th style="width: 60px;">% USADO</th></tr></thead>
    <tbody>
    @foreach ($horas_cargos as $x)<tr><td>{{ $x['cargo'] }}</td><td>{!! $barra($x['apu'], $horasMayor, '#a5b4fc').$barra($x['reales'], $horasMayor, '#4f46e5') !!}</td><td class="d">{{ $m($x['reales']) }}</td><td class="d">{{ $m($x['apu']) }}</td><td class="d {{ $rojo($x['diferencia']) }}">{{ $m($x['diferencia']) }}</td><td class="d">{{ $pct($x['uso']) }}</td></tr>
    @endforeach
        <tr class="total"><td colspan="2">TOTAL</td><td class="d">{{ $m($horas_total['reales']) }}</td><td class="d">{{ $m($horas_total['apu']) }}</td><td class="d">{{ $m($horas_total['diferencia']) }}</td><td class="d">{{ $pct($horas_total['uso']) }}</td></tr>
    </tbody>
</table>
</div>
<div class="junto">
<h2>POR PARTIDA, PRIMERO LA QUE MÁS HORAS USÓ DE MÁS @if ($partidas->count() > $tope)(las {{ $tope }} primeras de {{ $partidas->count() }})@endif</h2>
<table class="t">
    <thead><tr><th style="width: 80px;">ÍTEM</th><th>PARTIDA</th><th style="width: 80px;">USADAS</th><th style="width: 80px;">APU</th><th style="width: 80px;">DIFERENCIA</th><th style="width: 60px;">% USADO</th></tr></thead>
    <tbody>
    @foreach ($partidas->take($tope) as $x)<tr><td>{{ $x['obra'] ? $x['obra'].' · ' : '' }}{{ $x['item'] }}</td><td>{{ $x['descripcion'] }}</td><td class="d">{{ $m($x['reales']) }}</td><td class="d">{{ $m($x['apu']) }}</td><td class="d {{ $rojo($x['diferencia']) }}">{{ $m($x['diferencia']) }}</td><td class="d">{{ $pct($x['uso']) }}</td></tr>
    @endforeach
    </tbody>
</table>
</div>
@endif

@foreach (['quincenas' => 'PLANILLA POR QUINCENA (S/)', 'cargos' => 'PLANILLA QUINCENAL POR CARGO (S/)', 'mensual' => 'PLANILLA MENSUAL, RÉGIMEN GENERAL (S/)'] as $c => $titulo)
    @if ($planilla[$c]->isNotEmpty())
<div class="junto">
<h2>{{ $titulo }}</h2>
<table class="t" style="width: 60%;">
    <thead><tr><th>{{ ['quincenas' => 'QUINCENA', 'cargos' => 'CARGO', 'mensual' => 'MES'][$c] }}</th><th style="width: 80px;">PERSONAS</th><th style="width: 100px;">MONTO</th></tr></thead>
    <tbody>@foreach ($planilla[$c] as $x)<tr><td>{{ $c === 'quincenas' ? $que($x['desde']) : ($c === 'cargos' ? $x['cargo'] : $cuando($x['mes'])) }}</td><td class="d">{{ $x['personas'] }}</td><td class="d">{{ $m($x['monto']) }}</td></tr>@endforeach</tbody>
</table>
</div>
    @endif
@endforeach

@foreach (['ingresos' => ['INGRESOS', 'ingreso'], 'salidas' => ['SALIDAS', 'salida']] as $c => [$titulo, $campo])
<div class="junto">
<h2>{{ $titulo }} EN ESTAS FECHAS: {{ $$c->count() }}</h2>
@if ($$c->isNotEmpty())
<table class="t" style="width: 60%;">
    <thead><tr><th style="width: 70px;">FECHA</th><th>NOMBRE</th><th style="width: 70px;">DNI</th><th style="width: 110px;">CARGO</th></tr></thead>
    <tbody>@foreach ($$c as $x)<tr><td>{{ $f($x[$campo]) }}</td><td>{{ $x['nombre'] }}</td><td>{{ $x['dni'] }}</td><td>{{ $x['cargo'] }}</td></tr>@endforeach</tbody>
</table>
@endif
</div>
@endforeach

@if ($personas->isNotEmpty())
<h2>PERSONAS</h2>
<table class="t">
    <thead><tr><th>NOMBRE</th><th style="width: 64px;">DNI</th><th style="width: 100px;">CARGO</th><th style="width: 60px;">HORAS</th><th style="width: 54px;">TRABAJÓ</th><th style="width: 48px;">FALTÓ</th><th style="width: 68px;">JUSTIFICADAS</th><th style="width: 68px;">% ASISTENCIA</th>@if ($con_pagos)<th style="width: 80px;">PAGADO (S/)</th>@endif</tr></thead>
    <tbody>
    @foreach ($personas as $x)<tr><td>{{ $x['nombre'] }}</td><td>{{ $x['dni'] }}</td><td>{{ $x['cargo'] }}</td><td class="d">{{ $m($x['horas']) }}</td><td class="d">{{ $x['asistio'] }}</td><td class="d {{ $rojo($x['faltas']) }}">{{ $x['faltas'] }}</td><td class="d">{{ $x['justificadas'] }}</td><td class="d">{{ $pct($x['porcentaje']) }}</td>@if ($con_pagos)<td class="d">{{ $m($x['pagado']) }}</td>@endif</tr>
    @endforeach
    </tbody>
</table>
@endif
</body>
</html>
