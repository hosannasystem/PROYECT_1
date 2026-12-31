<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Valorización de equipos n.º {{ $h['numero'] }}</title>
    <style>
        @page { margin: 22px 22px 34px 22px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #111827; }
        .pagina { page-break-before: always; }
        .cabecera { width: 100%; margin-bottom: 4px; }
        .cabecera td { vertical-align: middle; }
        .logo img { max-width: 60px; max-height: 50px; }
        .iniciales { width: 46px; height: 31px; padding-top: 14px; text-align: center; background: #002060; color: #fff; font-size: 14px; font-weight: bold; }
        .empresa { font-size: 11px; font-weight: bold; }
        .datos { font-size: 7px; color: #4b5563; }
        h1 { font-size: 14px; margin: 0 0 6px; text-align: center; }
        .estado { text-align: center; color: #c00000; font-weight: bold; margin-bottom: 6px; }
        table.info { width: 100%; margin-bottom: 8px; }
        table.info td { padding: 2px 4px; vertical-align: top; }
        table.info td.t { font-weight: bold; white-space: nowrap; }
        table.info td.v { color: #0000ff; font-weight: bold; }
        table.val { width: 100%; border-collapse: collapse; }
        table.val th, table.val td { border: 0.5px solid #6b7280; padding: 3px; }
        table.val th { background: #c0c0c0; text-align: center; }
        table.val td { text-align: right; }
        table.val th.act { background: #ffc000; }
        table.val td.act { background: #daf0d0; }
        table.val .l { text-align: left; } table.val .c { text-align: center; }
        table.val tr.n td { font-weight: bold; }
        table.eq { font-size: 6px; } table.eq th { background: #d666cc; padding: 3px 1px; } table.eq td { padding: 4px 2px; }
        .gris { background: #d9d9d9; } .azul { color: #0000ff; }
        table.lado { width: 100%; margin-top: 8px; } table.lado > tbody > tr > td { vertical-align: top; }
        .nota { color: #c00000; margin-top: 5px; }
        table.firmas { width: 100%; margin-top: 60px; page-break-inside: avoid; }
        table.firmas td { text-align: center; vertical-align: top; padding: 0 12px; }
        table.firmas .linea { border-top: 1px solid #111827; padding-top: 3px; font-weight: bold; min-height: 12px; }
        @include('documentos.partes.horometro-estilos')
        table.hoja { font-size: 6.5px; }
    </style>
</head>
<body>
    @php
        $c = $h['contrato'];
        $m = fn ($v) => $v === null ? '' : number_format($v, 2);
        $menos = fn ($v) => $v > 0 ? '-'.number_format($v, 2) : number_format($v, 2);
        $g = ['anterior', 'actual', 'acumulado'];
        $igv = rtrim(rtrim(number_format($c['igv'], 2), '0'), '.');
    @endphp
    <table class="cabecera"><tr>
        <td style="width: 70px;">@if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@else<div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>@endif</td>
        <td><div class="empresa">{{ $empresa->razon_social }}</div><div class="datos">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div></td>
    </tr></table>
    <h1>HOJA RESUMEN DE VALORIZACIÓN</h1>
    @if ($sin_aprobar)<div class="estado">{{ $sin_aprobar }}</div>@endif
    <table class="info">
        <tr><td class="t">PROYECTO:</td><td class="v">{{ $proyecto->codigo }} — {{ $proyecto->nombre }}</td><td class="t">VALORIZACIÓN N°:</td><td class="v">{{ str_pad($h['numero'], 3, '0', STR_PAD_LEFT) }}</td><td class="t">FECHA:</td><td class="v">{{ $f($h['fecha']) }}</td></tr>
        <tr><td class="t">CONTRATISTA:</td><td class="v">{{ $c['proveedor'] }}</td><td class="t">R.U.C. N°:</td><td class="v">{{ $c['proveedor_ruc'] }}</td><td class="t">PERIODO VALORIZADO:</td><td class="v">{{ $f($h['desde']) }} al {{ $f($h['hasta']) }}</td></tr>
        <tr><td class="t">DESCRIPCIÓN DEL SERVICIO:</td><td class="v">{{ $c['descripcion'] }}</td><td class="t">N° DE CONTRATO:</td><td class="v">{{ $c['numero'] }}</td><td class="t">VIGENCIA:</td><td class="v">{{ $f($c['desde']) }} al {{ $f($c['hasta']) }}</td></tr>
        <tr><td class="t">MONTO TOTAL DEL CONTRATO:</td><td class="v">{{ $m($h['pie']['contratado']['total']) }} (+ I.G.V.)</td><td class="t">MONEDA:</td><td class="v">{{ $c['moneda'] }}</td><td></td><td></td></tr>
    </table>
    <table class="val">
        <tr><th colspan="3"></th><th colspan="3">PRESUPUESTO</th><th colspan="2">ACUMULADO ANTERIOR</th><th colspan="2" class="act">PERIODO ACTUAL</th><th colspan="2">ACUMULADO ACTUAL</th></tr>
        <tr><th style="width: 4%">ÍTEM</th><th style="width: 22%">CONCEPTO</th><th style="width: 5%">UNID</th><th>Cantidad</th><th>Costo unitario</th><th>Total</th><th>Cantidad</th><th>Monto</th><th class="act">Cantidad</th><th class="act">Monto</th><th>Cantidad</th><th>Monto</th></tr>
        <tr class="n"><td class="c">1</td><td class="l" colspan="11">ALQUILER DE EQUIPOS</td></tr>
        @foreach ($h['resumen'] as $k => $r)
            <tr><td class="c">1.{{ $k + 1 }}</td><td class="l">{{ $r['concepto'] }}</td><td class="c">{{ $r['unidad'] }}</td><td>{{ $m($r['contratado']['cantidad']) }}</td><td>{{ $m($r['contratado']['precio']) }}</td><td>{{ $m($r['contratado']['monto']) }}</td>
                @foreach ($g as $x)<td class="{{ $x === 'actual' ? 'act' : '' }}">{{ $m($r[$x]['cantidad']) }}</td><td class="{{ $x === 'actual' ? 'act' : '' }}">{{ $m($r[$x]['monto']) }}</td>@endforeach</tr>
        @endforeach
        @foreach (['total' => 'Total', 'penalidad' => 'PENALIDAD POR DISPONIBILIDAD'] + ($ajustes ? ['ajustes' => 'OTRAS CONSIDERACIONES'] : []) + ['adelanto' => 'ADELANTO', 'amortizacion' => 'AMORTIZACIÓN DEL ADELANTO', 'facturar' => 'Total a Facturar', 'igv' => "IGV $igv%", 'pagar' => 'TOTAL A PAGAR (Inc. IGV)'] as $k => $t)
            @php $z = in_array($k, ['penalidad', 'amortizacion'], true) ? $menos : $m; @endphp
            <tr class="n"><td class="l" colspan="5">{{ $t }}</td><td>{{ $z($h['pie']['contratado'][$k] ?? 0) }}</td>@foreach ($g as $x)<td colspan="2" class="{{ $x === 'actual' ? 'act' : '' }}">{{ $z($h['pie'][$x][$k] ?? 0) }}</td>@endforeach</tr>
        @endforeach
    </table>
    @foreach ($notas as $nota)<div class="nota">{{ $nota }}</div>@endforeach
    <table class="firmas"><tr>
        @foreach ($firmas as $e)<td><div class="linea">{{ $e['nombre'] ?: ' ' }}</div>{{ $e['accion'] }}<br>{{ $e['papel'] }}@if ($e['cuando'])<br>En el sistema: {{ $e['cuando'] }}@endif</td>@endforeach
        <td><div class="linea">{{ $c['proveedor'] }}</div>PROVEEDOR</td>
    </tr></table>

    <div class="pagina"></div>
    <table class="cabecera"><tr>
        <td style="width: 70px;">@if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@endif</td>
        <td style="text-align: right;"><div class="empresa">{{ $empresa->razon_social }}</div><div class="datos">{{ $empresa->direccion }}<br>RUC: {{ $empresa->ruc }}</div></td>
    </tr></table>
    <h1>VALORIZACIÓN DE EQUIPOS</h1>
    @if ($sin_aprobar)<div class="estado">{{ $sin_aprobar }}</div>@endif
    <table class="info">
        <tr><td class="t">Proyecto:</td><td class="v">{{ $proyecto->codigo }} — {{ $proyecto->nombre }}</td><td class="t">Val. N°:</td><td class="v">{{ str_pad($h['numero'], 2, '0', STR_PAD_LEFT) }}</td><td class="t">Inicio Periodo:</td><td class="v">{{ $f($h['desde']) }}</td></tr>
        <tr><td class="t">Contrato N°:</td><td class="v">{{ $c['numero'] }}</td><td class="t">Fecha:</td><td class="v">{{ $f($h['fecha']) }}</td><td class="t">Fin Periodo:</td><td class="v">{{ $f($h['hasta']) }}</td></tr>
        <tr><td class="t">Contratista / Proveedor:</td><td class="v">{{ $c['proveedor'] }} · RUC {{ $c['proveedor_ruc'] }}</td><td class="t">Periodo:</td><td class="v">{{ $h['periodo'] }}</td><td class="t">Días del Periodo:</td><td class="v">{{ $h['dias'] }}</td></tr>
        <tr><td class="t">Descripción:</td><td class="v" colspan="5">{{ $c['descripcion'] }}</td></tr>
    </table>
    <table class="val eq">
        <tr>@foreach (['Código', 'Descripción Equipo', 'Serie / Placa', 'Divisa', "Tarifa {$c['moneda']} / HR", 'Horas Mínimas Contract.', 'Inicio Valoriz.', 'Fin Valoriz.', 'Días Efec.', 'Días no Dispon.', 'Días Dispon.', 'Horas Mínimas Equiv.', 'Dispon. Física (%)', 'Horómetro Inicial', 'Horómetro Final', 'Horas Trabaj.', 'Horas Pagadas', 'HORAS MÍNIMAS A PAGAR', 'Monto Valorizado', 'Penalidad', "Neto a Pagar ({$c['moneda']})"] as $t)<th>{{ $t }}</th>@endforeach</tr>
        @foreach ($h['equipos'] as $e)
            <tr><td class="c" style="white-space: nowrap;">{{ $e['codigo'] }}</td><td class="l">{{ $e['equipo'] }}</td><td></td><td class="c">{{ $c['moneda'] }}</td><td class="gris azul">{{ $m($e['precio']) }}</td><td class="azul">{{ $m($e['horas_minimas']) }}</td><td class="gris">{{ $f($h['desde']) }}</td><td class="gris">{{ $f($h['hasta']) }}</td>
                <td>{{ $e['dias'] }}</td><td class="azul">{{ $m($e['dias_no_disponibles']) }}</td><td>{{ $m($e['dias_disponibles']) }}</td><td>{{ $m($e['minimas_equivalentes']) }}</td><td>{{ $m($e['disponibilidad']) }}%</td><td class="gris azul">{{ $m($e['inicial']) }}</td><td class="gris azul">{{ $m($e['final']) }}</td>
                <td>{{ $m($e['trabajadas']) }}</td><td>{{ $m($e['pagadas']) }}</td><td class="azul">{{ $m($e['minimas_pagar']) }}</td><td>{{ $m($e['monto']) }}</td><td>{{ $menos($e['penalidad']) }}</td><td><b>{{ $m($e['neto']) }}</b></td></tr>
        @endforeach
    </table>
    @php $a = $h['pie']['actual']; @endphp
    <table class="lado"><tr>
        <td style="width: 64%; padding-right: 20px;">
            <b>CONSIDERACIONES:</b>
            @foreach ($h['equipos'] as $e)
                <div style="margin-top: 4px;"><b>{{ $e['codigo'] }}</b>
                    <br>No se considera (HM): <span class="azul">{{ $m($e['calentamiento']) }}</span> HM por calentamiento de equipo
                    <br>No se considera (HM): <span class="azul">{{ $m($e['mantenimiento']) }}</span> HM por salida a mantenimiento y otros tiempos no productivos
                    @if (abs($e['salto']) >= 0.01)<br>No se considera (HM): <span class="azul">{{ $m($e['salto']) }}</span> HM que avanzó el horómetro sin parte diario aprobado @endif
                    @foreach ($e['consideraciones'] ?? [] as $o)<br>{{ $consideracion($o['tipo']) }} <span class="azul">{{ $m($o['cantidad']) }}</span> {{ $o['descripcion'] }}@endforeach
                    @if ($e['observacion'])<br>Observación: {{ $e['observacion'] }}@endif
                </div>
            @endforeach
        </td>
        <td>
            <table class="val">
                @foreach (array_filter([['Subtotal', $a['total'] - $a['penalidad'] + ($a['ajustes'] ?? 0), true], ['Adelanto', $a['adelanto'], $a['adelanto'] > 0], ['Amortización del adelanto', -$a['amortizacion'], $a['amortizacion'] > 0], ["IGV $igv%", $a['igv'], true]], fn ($x) => $x[2]) as [$t, $x])<tr class="n"><td class="l">{{ $t }}</td><td>{{ $m($x) }}</td></tr>@endforeach
                <tr class="n"><td class="l gris">TOTAL</td><td class="gris">{{ $c['simbolo'] }} {{ $m($a['pagar']) }}</td></tr>
            </table>
            <table class="val" style="margin-top: 10px;">
                <tr><th>Disponibilidad</th><th>Penalidad al monto subtotal</th></tr>
                <tr><td class="l">85% a menos de 90%</td><td>2.5%</td></tr><tr><td class="l">80% a menos de 85%</td><td>5.0%</td></tr><tr><td class="l">Menor a 80%</td><td>7.5%</td></tr>
            </table>
        </td>
    </tr></table>
    <table class="firmas"><tr>
        <td style="width: 50%;"><div class="linea" style="margin: 0 60px;">{{ $c['proveedor'] }}</div>PROVEEDOR</td>
        <td>@if ($e = $firmas[0] ?? null)<div class="linea" style="margin: 0 60px;">{{ $e['nombre'] ?: ' ' }}</div>{{ $e['accion'] }}<br>{{ $e['papel'] }}@endif</td>
    </tr></table>

    @foreach ($horometros as $r)
        <div class="pagina"></div>
        <h1 style="font-size: 12px;">{{ $r['titulo'] }} — SUSTENTO DE LA VALORIZACIÓN N° {{ str_pad($h['numero'], 2, '0', STR_PAD_LEFT) }}</h1>
        @include('documentos.partes.horometro')
    @endforeach
</body>
</html>
