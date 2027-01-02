@php
    use App\Models\Requerimiento;
    $m = fn ($x) => $x === null ? '' : number_format((float) $x, 2);
    $f = fn ($x) => date('d/m/Y', strtotime($x));
    $d = $h['diario'];
    $g = ['anterior', 'actual', 'acumulado'];
    $numero = str_pad((string) $v->numero, 3, '0', STR_PAD_LEFT);
    $ancho = round(60 / count($d['fechas']), 3);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Valorización de hospedaje {{ $numero }}</title>
<style>
    @page { margin: 22px 22px 34px 22px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #111827; }
    .pagina { page-break-before: always; }
    .cabecera { width: 100%; margin-bottom: 4px; } .cabecera td { vertical-align: middle; }
    .logo img { max-width: 60px; max-height: 50px; }
    .iniciales { width: 46px; height: 31px; padding-top: 14px; text-align: center; background: #002060; color: #fff; font-size: 14px; font-weight: bold; }
    .empresa { font-size: 11px; font-weight: bold; } .datos { font-size: 7px; color: #4b5563; }
    h1 { font-size: 14px; margin: 0 0 6px; text-align: center; }
    .estado { text-align: center; color: #c00000; font-weight: bold; margin-bottom: 6px; }
    table.info { width: 100%; margin-bottom: 8px; } table.info td { padding: 2px 4px; vertical-align: top; }
    table.info td.t { font-weight: bold; white-space: nowrap; } table.info td.v { color: #0000ff; font-weight: bold; }
    table.val { width: 100%; border-collapse: collapse; } table.val th, table.val td { border: 0.5px solid #6b7280; padding: 3px; }
    table.val th { background: #c0c0c0; text-align: center; } table.val td { text-align: right; }
    table.val th.act { background: #ffc000; } table.val td.act { background: #daf0d0; }
    table.val .l { text-align: left; } table.val .c { text-align: center; } table.val tr.n td { font-weight: bold; }
    table.dia { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 6.5px; }
    table.dia th, table.dia td { border: 0.5px solid #111; padding: 2px 1px; text-align: center; overflow: hidden; }
    table.dia th, table.dia tr.n td { background: #d9d9d9; font-weight: bold; } table.dia td.l { text-align: left; padding-left: 3px; }
    table.dia tr { page-break-inside: avoid; }
    .gira { height: 46px; position: relative; } .gira div { position: absolute; left: 50%; bottom: 2px; width: 44px; height: 8px; line-height: 8px; margin-left: 4px; transform: rotate(-90deg); transform-origin: 0 100%; text-align: left; white-space: nowrap; font-size: 6px; }
    table.firmas { width: 100%; margin-top: 60px; page-break-inside: avoid; } table.firmas td { text-align: center; vertical-align: top; padding: 0 12px; }
    table.firmas .linea { border-top: 1px solid #111827; padding-top: 3px; font-weight: bold; min-height: 12px; }
</style>
</head>
<body>
@php ob_start() @endphp
<table class="cabecera"><tr>
    <td style="width: 70px;">@if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@else<div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>@endif</td>
    <td><div class="empresa">{{ $empresa->razon_social }}</div><div class="datos">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div></td>
</tr></table>
@php $cabecera = ob_get_clean() @endphp
{!! $cabecera !!}
<h1>HOJA RESUMEN DE VALORIZACIÓN</h1>
@if ($sin_aprobar)<div class="estado">{{ $sin_aprobar }}</div>@endif
<table class="info">
    <tr><td class="t">PROYECTO:</td><td class="v">{{ $v->proyecto->codigo }} — {{ $v->proyecto->nombre }}</td><td class="t">VALORIZACIÓN N°:</td><td class="v">{{ $numero }}</td><td class="t">FECHA:</td><td class="v">{{ $v->enviada_en->copy()->setTimezone(Requerimiento::ZONA)->format('d/m/Y') }}</td></tr>
    <tr><td class="t">PROVEEDOR:</td><td class="v">{{ $h['proveedor'] }}</td><td class="t">R.U.C. N°:</td><td class="v">{{ $h['ruc'] }}</td><td class="t">PERIODO VALORIZADO:</td><td class="v">{{ $f($h['desde']) }} al {{ $f($h['hasta']) }}</td></tr>
    <tr><td class="t">DESCRIPCIÓN DEL SERVICIO:</td><td class="v">SERVICIO DE HOSPEDAJE</td><td class="t">PEDIDOS:</td><td class="v">{{ implode(', ', $h['pedidos']) }}</td><td class="t">MONEDA:</td><td class="v">{{ $h['moneda'] }}</td></tr>
    <tr><td class="t">MONTO TOTAL PEDIDO:</td><td class="v">{{ $m($h['pie']['contratado']['facturar']) }} (+ I.G.V.)</td><td></td><td></td><td></td><td></td></tr>
</table>
<table class="val">
    <tr><th colspan="3"></th><th colspan="3">PRESUPUESTO</th><th colspan="2">ACUMULADO ANTERIOR</th><th colspan="2" class="act">PERIODO ACTUAL</th><th colspan="2">ACUMULADO ACTUAL</th></tr>
    <tr><th style="width: 4%">ÍTEM</th><th style="width: 22%">CONCEPTO</th><th style="width: 6%">UNID</th><th>Cantidad</th><th>Costo unitario</th><th>Total</th><th>Cantidad</th><th>Monto</th><th class="act">Cantidad</th><th class="act">Monto</th><th>Cantidad</th><th>Monto</th></tr>
    <tr class="n"><td class="c">1</td><td class="l" colspan="11">SERVICIO DE HOSPEDAJE</td></tr>
    @foreach ($h['resumen'] as $k => $r)
        <tr><td class="c">1.{{ $k + 1 }}</td><td class="l">{{ $r['concepto'] }}</td><td class="c">{{ $r['unidad'] }}</td><td>{{ $m($r['contratado']['cantidad']) }}</td><td>{{ $m($r['precio']) }}</td><td>{{ $m($r['contratado']['monto']) }}</td>
            @foreach ($g as $x)<td class="{{ $x === 'actual' ? 'act' : '' }}">{{ $m($r[$x]['cantidad']) }}</td><td class="{{ $x === 'actual' ? 'act' : '' }}">{{ $m($r[$x]['monto']) }}</td>@endforeach</tr>
    @endforeach
    @foreach (['facturar' => 'Total a Facturar', 'igv' => 'IGV '.$h['igv_pct'].'%', 'pagar' => 'TOTAL A PAGAR (Inc. IGV)'] as $k => $t)
        <tr class="n"><td class="l" colspan="5">{{ $t }}</td><td>{{ $m($h['pie']['contratado'][$k]) }}</td>@foreach ($g as $x)<td colspan="2" class="{{ $x === 'actual' ? 'act' : '' }}">{{ $m($h['pie'][$x][$k]) }}</td>@endforeach</tr>
    @endforeach
</table>
<table class="firmas"><tr>
    @foreach ($firmas as $e)<td style="width: 33%;"><div class="linea">{{ $e['nombre'] ?: ' ' }}</div>{{ $e['accion'] }}@if ($e['cuando'])<br>En el sistema: {{ $e['cuando'] }}@endif</td>@endforeach
</tr></table>

<div class="pagina"></div>
{!! $cabecera !!}
<h1>RESUMEN DE ALOJAMIENTO DIARIO</h1>
@if ($sin_aprobar)<div class="estado">{{ $sin_aprobar }}</div>@endif
<table class="info">
    <tr><td class="t">PROYECTO:</td><td class="v">{{ $v->proyecto->codigo }} — {{ $v->proyecto->nombre }}</td><td class="t">PERIODO:</td><td class="v">{{ $f($h['desde']) }} al {{ $f($h['hasta']) }}</td></tr>
    <tr><td class="t">PROVEEDOR:</td><td class="v">{{ $h['proveedor'] }}</td><td class="t">MES:</td><td class="v">{{ $v->mes_texto }}</td></tr>
</table>
<table class="dia">
    <thead><tr><th style="width: 3%">ÍTEM</th><th style="width: 7%">DNI</th><th style="width: 22%">NOMBRE Y APELLIDOS</th><th style="width: 8%">N° DE HABITACIÓN</th>@foreach ($d['fechas'] as $x)<th style="width: {{ $ancho }}%"><div class="gira"><div>{{ $f($x) }}</div></div></th>@endforeach</tr></thead>
    <tbody>
    @foreach ($d['personas'] as $k => $p)
        <tr><td>{{ $k + 1 }}</td><td>{{ $p['dni'] }}</td><td class="l">{{ $p['nombre'] }}</td><td>{{ $p['habitacion'] }}</td>@foreach ($p['noches'] as $x)<td>{{ $x }}</td>@endforeach</tr>
    @endforeach
    <tr class="n"><td colspan="4">TOTAL DE CONSUMOS (PERSONAS)</td>@foreach ($d['total'] as $x)<td>{{ $x }}</td>@endforeach</tr>
    @foreach ($d['habitaciones'] as $r)
        <tr class="n"><td colspan="4">HABITACIONES QUE SE PAGAN: {{ $r['concepto'] }}</td>@foreach ($r['noches'] as $x)<td>{{ $x }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
@if ($d['notas'])
    <div style="margin-top: 8px;"><b>OBSERVACIONES:</b>@foreach ($d['notas'] as $nota)<div>{{ $nota }}</div>@endforeach</div>
@endif
</body>
</html>
