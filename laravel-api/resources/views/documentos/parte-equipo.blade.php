{{-- Parte de equipo diario (ParteEquipoPdf). Los mismos datos y colores que HojaParte.vue. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Parte de equipo diario N.° {{ $p['numero'] }}</title>
    <style>
        @page { margin: 30px 32px 38px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .cab .logo { width: 20%; text-align: center; font-weight: bold; vertical-align: middle; }
        .cab .logo img { max-width: 110px; max-height: 54px; }
        .cab .tit { background: #00b0f0; color: #fff; font-weight: bold; font-size: 11px; text-align: center; padding: 6px; }
        .cab .pro { background: #e5e7eb; text-align: center; padding: 4px; }
        .cab .num { text-align: center; font-weight: bold; font-size: 10px; padding-top: 5px; }
        .dos { margin-top: 9px; }
        .dos > tr > td, .dos > tbody > tr > td { width: 49%; vertical-align: top; padding: 0; }
        .dos > tr > td.sep, .dos > tbody > tr > td.sep { width: 2%; }
        .t { margin-top: 9px; }
        .dos .t { margin-top: 0; }
        .t th { text-align: left; padding: 4px 5px; color: #fff; }
        .t td { border: 0.6px solid #cbd5e1; padding: 4px 5px; word-wrap: break-word; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .azul th { background: #0070c0; width: 36%; }
        .oscuro th { background: #002060; }
        .act th { background: #00602c; }
        .act .g td { background: #00803c; color: #fff; }
        .tie th { background: #8a7a55; }
        .tie .g td { background: #2e75b6; color: #fff; }
        .via th { background: #6b7280; }
        .cel th { background: #00b0f0; text-align: center; }
        .c, .t th.c { text-align: center; }
        .d { text-align: right; white-space: nowrap; }
        .nota { font-size: 6.8px; color: #6b7280; font-weight: normal; }
        .fuerte td { background: #f0f9ff; font-weight: bold; }
        .rojo { color: #dc2626; } .verde { color: #15803d; }
        .estado { margin-top: 9px; }
        .estado .e { background: #833c0b; color: #fff; padding: 4px 6px; width: 45%; }
        .estado .v { text-align: right; font-weight: bold; }
        .horas { width: 60%; page-break-inside: avoid; }
        .obs { border: 0.6px solid #cbd5e1; padding: 5px 6px; min-height: 26px; white-space: pre-line; }
        .rot { background: #002060; color: #fff; padding: 4px 6px; margin-top: 9px; page-break-after: avoid; }
        .firmas { margin-top: 34px; page-break-inside: avoid; }
        .firmas td { text-align: center; padding: 0 12px; line-height: 1.6; vertical-align: top; }
        .firmas .l { border-top: 0.8px solid #1e40af; padding-top: 3px; }
        .pie { margin-top: 10px; font-size: 6.8px; color: #6b7280; }
    </style>
</head>
<body>
<table class="cab">
    <tr><td class="logo" rowspan="3">@if ($logo)<img src="{{ $logo }}">@else{{ $empresa->razon_social }}@endif</td><td class="tit">PARTE DE EQUIPO DIARIO</td></tr>
    <tr><td class="pro">PROYECTO: {{ $p['proyecto']['codigo'] }} — {{ $p['proyecto']['nombre'] }}</td></tr>
    <tr><td class="num">NÚMERO {{ $p['numero'] }} · {{ mb_strtoupper($p['situacion_texto']) }}</td></tr>
</table>

<table class="dos"><tr>
    <td>
        <table class="t azul">
            @foreach ([['FECHA', $dia($p['fecha'])], ['EQUIPO', $p['equipo']], ['CÓDIGO', $p['codigo']], ['OPERADOR', $p['operador']], ['TURNO', $p['turno']], [$pesado ? 'HORÓMETRO INICIAL' : 'KM INICIAL', $p['lectura_inicial']], [$pesado ? 'HORÓMETRO FINAL' : 'KM FINAL', $p['lectura_final']], [$pesado ? 'TOTAL HORAS' : 'TOTAL KM', $p['total']]] as [$k, $v])
                <tr><th>{{ $k }}</th><td>{{ $v }}</td></tr>
            @endforeach
        </table>
    </td>
    <td class="sep"></td>
    <td>
        <table class="t oscuro">
            <tr><th class="c">COMBUSTIBLE</th><th class="c">GALÓN</th><th class="c">TABLERO</th></tr>
            @foreach (['inicio' => 'INICIO', 'final' => 'FINAL'] as $m => $x)
                <tr><td class="c">{{ $x }}</td><td class="c">{{ $p['combustible']["{$m}_galon"] }}</td><td class="c">{{ $p['combustible']["{$m}_tablero"] }}</td></tr>
            @endforeach
        </table>
        <table class="estado"><tr><td class="e">ESTADO DE EQUIPO</td><td class="v">{{ implode(' · ', array_filter([$p['estado'], $p['estado_nombre']])) }}</td></tr></table>
    </td>
</tr></table>

@if ($alLado)<table class="dos"><tr><td>@endif
@if ($conActividades)
    <table class="t act">
        <thead><tr><th style="width: 20%;">ÍTEM</th><th>ACTIVIDADES DE CONTROL</th><th style="width: 15%;">HORAS</th></tr></thead>
        <tbody>
        @forelse (collect($p['actividades'])->groupBy('grupo') as $g => $filas)
            <tr class="g"><td>{{ $loop->iteration }}</td><td colspan="2">{{ $g }}</td></tr>
            @foreach ($filas as $a)<tr><td><b>{{ $a['codigo'] }}</b></td><td>{{ $a['nombre'] }}</td><td>{{ $hm($a['minutos']) }}</td></tr>@endforeach
        @empty
            <tr><td colspan="3" class="c">Ninguna</td></tr>
        @endforelse
        </tbody>
    </table>
@endif
@if ($alLado)</td><td class="sep"></td><td>@endif
    <table class="t tie">
        <thead><tr><th style="width: 18%;">CÓDIGO</th><th>TIEMPO NO PRODUCTIVO</th><th style="width: 15%;">HORAS</th></tr></thead>
        <tbody>
        @forelse (collect($p['tiempos'])->groupBy('grupo') as $g => $filas)
            <tr class="g"><td colspan="3">{{ $g }}</td></tr>
            @foreach ($filas as $t)
                <tr><td><b>{{ $t['codigo'] }}</b></td><td>{{ $t['nombre'] }}@if ($t['tramos'])<br><span class="nota">Horómetro: {{ implode(' · ', array_map(fn ($x) => "{$x[0]} a {$x[1]}", $t['tramos'])) }}{{ $t['apagado'] ? ' · motor apagado '.$hm($t['apagado']) : '' }}</span>@endif</td><td>{{ $hm($t['minutos']) }}</td></tr>
            @endforeach
        @empty
            <tr><td colspan="3" class="c">Ninguno</td></tr>
        @endforelse
        </tbody>
    </table>
@if ($alLado)</td></tr></table>@endif

<table class="t oscuro horas">
    <tr><th colspan="2">RESUMEN DE HORAS</th></tr>
    @foreach ($resumen as [$texto, $nota, $valor, $clase])
        <tr class="{{ $clase === 'fuerte' ? 'fuerte' : '' }}"><td>{{ $texto }}@if ($nota)<br><span class="nota">{{ $nota }}</span>@endif</td><td class="d {{ $clase }}" style="width: 22%;">{{ $valor }}</td></tr>
    @endforeach
</table>

@if (! $pesado)
    <table class="t via">
        <thead><tr><th style="width: 7%;">ÍTEM</th><th>DESCRIPCIÓN</th><th>ORIGEN</th><th>DESTINO</th><th style="width: 9%;">KM</th><th style="width: 9%;">VIAJES</th></tr></thead>
        <tbody>
        @forelse ($p['viajes'] as $v)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $v['descripcion'] }}</td><td>{{ $v['origen'] }}</td><td>{{ $v['destino'] }}</td><td>{{ $v['km'] }}</td><td>{{ $v['viajes'] }}</td></tr>
        @empty
            <tr><td colspan="6" class="c">Sin viajes</td></tr>
        @endforelse
        </tbody>
    </table>
@endif

@if ($p['abastecimientos'])
    <table class="t oscuro">
        <thead><tr><th colspan="6" class="c" style="background: #00b0f0;">ABASTECIMIENTO DE COMBUSTIBLE</th></tr><tr>@foreach (['FECHA', 'U.M.', 'CANTIDAD', 'INTERNO', 'EXTERNO', 'N.° VALE'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($p['abastecimientos'] as $a)
            <tr><td>{{ $dia($a['fecha']) }}</td><td>{{ $a['unidad'] }}</td><td>{{ $a['cantidad'] }}</td><td>{{ $a['interno'] }}</td><td>{{ $a['externo'] }}</td><td>{{ $a['vale'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

<div class="rot">OBSERVACIONES</div>
<div class="obs">{{ $p['observaciones'] ?: '—' }}</div>

<table class="firmas"><tr>
    <td><div class="l">REALIZADO POR<br>@if ($p['realizado'])<b>{{ $p['realizado']['nombre'] }}</b><br>{{ $p['realizado']['cargo'] }}<br>{{ $cuando($p['realizado']['en']) }}@else<b>{{ $p['operador'] }}</b><br>falta que lo termine o acepte @endif</div></td>
    @foreach ($p['firmas'] as $f)
        <td><div class="l">{{ $f['nombre'] ? 'APROBADO POR' : 'FALTA APROBAR' }}<br>@if ($f['nombre'])<b>{{ $f['nombre'] }}</b><br>@endif{{ mb_strtoupper($f['rol']) }}@if ($f['en'])<br>{{ $cuando($f['en']) }}@endif</div></td>
    @endforeach
</tr></table>
@if ($p['realizado'] && $p['digitado'])<div class="pie">Llenado por {{ $p['digitado']['nombre'] }}; aceptado por {{ $p['aceptado_nombre'] ? "{$p['aceptado_nombre']} por el operador" : 'el operador' }}.</div>@endif
</body>
</html>
