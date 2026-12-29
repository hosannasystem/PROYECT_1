{{-- Reporte diario de obra (ReporteDiarioDocumento). Mismo orden y secciones que el formato de la obra. $n = número sin ceros de más. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte diario {{ $fecha }}</title>
    <style>
        @page { margin: 24px 26px 34px 26px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .t td, .t th { border: 0.6px solid #6b7280; padding: 2px 4px; vertical-align: middle; word-wrap: break-word; }
        .t th { background: #d9d9d9; text-align: center; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .et { background: #d9d9d9; font-weight: bold; }
        .c { text-align: center; }
        .d { text-align: right; }
        .b td { font-weight: bold; }
        .tot td { background: #d9d9d9; font-weight: bold; }
        h2 { background: #595959; color: #fff; font-size: 7.5px; margin: 0; padding: 3px 5px; page-break-after: avoid; }
        .sep { margin-top: 7px; }
        .dos > tbody > tr > td { vertical-align: top; padding: 0; }
        .fotos td { width: 33.33%; border: 0.6px solid #6b7280; padding: 4px; text-align: center; vertical-align: top; }
        .fotos tr { page-break-inside: avoid; }
        .fotos img { max-width: 168px; max-height: 150px; }
        .com { border: 0.6px solid #6b7280; padding: 4px 6px; min-height: 34px; white-space: pre-line; }
        .firmas { page-break-inside: avoid; }
        .firmas td { width: 33.33%; border: 0.6px solid #6b7280; text-align: center; padding: 3px; }
        .firmas .hueco { height: 46px; }
    </style>
</head>
<body>
<table class="t">
    <tr>
        <td rowspan="4" class="c" style="width: 24%; font-weight: bold;">@if ($logo)<img src="{{ $logo }}" style="max-width: 125px; max-height: 44px;">@else{{ $empresa->razon_social }}@endif</td>
        <td rowspan="4" class="c" style="font-size: 14px; font-weight: bold;">REPORTE DIARIO DE OBRA</td>
        <td colspan="2" class="c" style="width: 25%; font-weight: bold;">{{ $codigo }}</td>
    </tr>
    <tr><td>Revisión</td><td class="c">1</td></tr>
    <tr><td>Fecha aprob.</td><td class="c">{{ $aprobado ?? '-' }}</td></tr>
    <tr><td>Estado</td><td class="c"><b>{{ $estado }}</b></td></tr>
</table>
<table class="t sep">
    <tr><td class="et" style="width: 13%;">Subcontratista</td><td>{{ $empresa->razon_social }}</td><td class="et" style="width: 10%;">Fecha</td><td class="c" style="width: 15%;">{{ $fecha }}</td></tr>
    <tr><td class="et">Contrato</td><td>{{ $proyecto->numero_contrato ?? '—' }}</td><td class="et">Reporte N°</td><td class="c">{{ $numero }}</td></tr>
    <tr><td class="et" rowspan="2">Proyecto</td><td rowspan="2">{{ $proyecto->nombre }}</td><td class="et">Turno</td><td class="c">{{ $turno }}</td></tr>
    <tr><td class="et">De</td><td class="c">{{ $horario }}</td></tr>
</table>

<table class="dos sep"><tbody><tr>
    <td style="width: 48.5%;">
        <h2>1. STAFF</h2>
        <table class="t">
            <tr><th>Cargo</th><th style="width: 17%;">Total</th><th style="width: 19%;">Total HH</th></tr>
            @forelse ($staff as $x)<tr><td>{{ $x['cargo'] }}</td><td class="c">{{ $x['total'] }}</td><td class="c">{{ $n($x['horas']) }}</td></tr>
            @empty<tr><td>-</td><td class="c">-</td><td class="c">-</td></tr>
            @endforelse
            <tr class="tot"><td>Sub total staff</td><td class="c">{{ array_sum(array_column($staff, 'total')) }}</td><td class="c">{{ $n(array_sum(array_column($staff, 'horas'))) }}</td></tr>
        </table>
        <h2 class="sep">2. MANO DE OBRA</h2>
        <table class="t">
            <tr><th>Descripción</th><th style="width: 17%;">HH APU</th><th style="width: 19%;">HH reales</th></tr>
            @forelse ($mano_obra as $x)<tr><td>{{ $x['descripcion'] }}</td><td class="c">{{ $n($x['apu']) }}</td><td class="c">{{ $n($x['reales']) }}</td></tr>
            @empty<tr><td>-</td><td class="c">-</td><td class="c">-</td></tr>
            @endforelse
            <tr class="tot"><td>Sub total mano de obra</td><td class="c">{{ $n(array_sum(array_column($mano_obra, 'apu'))) }}</td><td class="c">{{ $n(array_sum(array_column($mano_obra, 'reales'))) }}</td></tr>
        </table>
    </td>
    <td style="width: 3%;"></td>
    <td style="width: 48.5%;">
        <h2>3. MANO DE OBRA INDIRECTA</h2>
        <table class="t">
            <tr><th>Descripción</th><th style="width: 17%;">Total</th><th style="width: 19%;">Total HH</th></tr>
            @foreach ($indirecta as $x)<tr><td>{{ $x }}</td><td class="c">-</td><td class="c">-</td></tr>@endforeach
        </table>
        <h2 class="sep">4. VEHÍCULO DE TRANSPORTE DE STAFF</h2>
        <table class="t">
            <tr><th>Descripción</th><th style="width: 17%;">Total</th><th style="width: 19%;">Total HM</th></tr>
            <tr><td>&nbsp;</td><td class="c">-</td><td class="c">-</td></tr>
        </table>
        <h2 class="sep">5. EQUIPOS DIRECTOS EN OBRA</h2>
        <table class="t">
            <tr><th>Descripción</th><th style="width: 14%;">HM APU</th><th style="width: 16%;">HM opera (reales)</th><th style="width: 15%;">HM inopera</th><th style="width: 14%;">HM stand by</th></tr>
            @forelse ($equipos as $x)<tr><td>{{ $x['descripcion'] }}</td><td class="c">{{ $n($x['apu']) }}</td><td class="c">{{ $n($x['reales']) }}</td><td class="c">-</td><td class="c">-</td></tr>
            @empty<tr><td>-</td><td class="c">-</td><td class="c">-</td><td class="c">-</td><td class="c">-</td></tr>
            @endforelse
            <tr class="tot"><td>Total</td><td class="c">{{ $n(array_sum(array_column($equipos, 'apu'))) }}</td><td class="c">{{ $n(array_sum(array_column($equipos, 'reales'))) }}</td><td class="c">-</td><td class="c">-</td></tr>
        </table>
    </td>
</tr></tbody></table>

<h2 class="sep">6. ACTIVIDADES DIARIAS</h2>
<h2 style="border-top: 0.6px solid #fff;">6.1. PARTIDAS CONTRACTUALES</h2>
<table class="t">
    <thead><tr>
        <th style="width: 13%;">GRUPO DE PARTIDA</th><th style="width: 9%;">PARTIDA</th><th>DESCRIPCIÓN</th><th style="width: 5%;">Und</th><th style="width: 7.5%;">Metrado base</th><th style="width: 7.5%;">Metrado anterior</th>
        <th style="width: 7.5%;">Metrado actual</th><th style="width: 8.5%;">Metrado acumulado</th><th style="width: 7%;">% avance total</th><th style="width: 7.5%;">Saldo</th>
    </tr></thead>
    <tbody>
    @forelse ($partidas as $x)
        <tr @class(['b' => $x['titulo']])>
            <td style="font-size: 5.5px;">{{ $x['grupo'] }}</td><td>{{ $x['item'] }}</td><td style="padding-left: {{ 4 + ($x['nivel'] - 1) * 5 }}px;">{{ $x['descripcion'] }}</td>
            @if ($x['titulo'])<td></td><td></td><td></td><td></td><td></td><td></td><td></td>
            @else<td class="c">{{ $x['unidad'] }}</td><td class="d">{{ $n($x['metrado']) }}</td><td class="d">{{ $n($x['anterior']) }}</td><td class="d"><b>{{ $n($x['actual']) }}</b></td><td class="d">{{ $n($x['acumulado']) }}</td><td class="d">{{ $x['avance'] === null ? '' : number_format($x['avance'] * 100, 2).'%' }}</td><td class="d">{{ $n($x['saldo']) }}</td>
            @endif
        </tr>
    @empty
        <tr><td colspan="10" class="c">Sin partidas</td></tr>
    @endforelse
    </tbody>
</table>

<h2 class="sep">6.2. PANEL FOTOGRÁFICO</h2>
@if ($fotos)
    <table class="fotos">
        @foreach (array_chunk($fotos, 3, true) as $tres)
            <tr>
                @foreach ($tres as $i => $x)<td>@if ($x['imagen'])<img src="{{ $x['imagen'] }}"><br>@endif<b>Figura N° {{ $i + 1 }}:</b> {{ $x['titulo'] ?? 'sin título' }}</td>@endforeach
                @for ($k = count($tres); $k < 3; $k++)<td></td>@endfor
            </tr>
        @endforeach
    </table>
    @if ($aviso_fotos && ! array_filter(array_column($fotos, 'imagen')))<div class="com c" style="min-height: 0;">{{ $aviso_fotos }}</div>@endif
@else
    <div class="com c" style="min-height: 0;">Sin fotos</div>
@endif

<h2 class="sep">6.3. INSUMOS CONSUMIDOS (entregado, consumido total y saldo en campo hasta el {{ $fecha }})</h2>
<table class="t">
    <thead><tr>
        <th style="width: 9%;">PARTIDA</th><th>INSUMO</th><th style="width: 11%;">N.° de vale</th><th style="width: 7%;">Und</th><th style="width: 9%;">Según APU</th><th style="width: 9%;">Consumido hoy</th><th style="width: 9%;">Diferencia</th>
        <th style="width: 9%;">Entregado con vales</th><th style="width: 9%;">Consumido total</th><th style="width: 9%;">Saldo en campo</th>
    </tr></thead>
    <tbody>
    @forelse ($consumo['insumos'] as $x)
        <tr><td>{{ $x['item'] }}</td><td>{{ $x['descripcion'] }}</td><td>{!! nl2br(e($x['vales'])) !!}</td><td class="c">{{ $x['unidad'] }}</td><td class="d">{{ $x['apu'] === null ? '-' : $n($x['apu']) }}</td><td class="d"><b>{{ $n($x['cantidad']) }}</b></td><td class="d">{{ $x['diferencia'] === null ? '-' : $n($x['diferencia']) }}</td><td class="d">{{ $n($x['entregado']) }}</td><td class="d">{{ $n($x['total']) }}</td><td class="d"><b>{{ $n($x['saldo']) }}</b></td></tr>
    @empty
        <tr><td colspan="10" class="c">Sin insumos</td></tr>
    @endforelse
    </tbody>
</table>

<h2 class="sep">6.4. HERRAMIENTAS MANUALES</h2>
<table class="t">
    <thead><tr><th style="width: 9%;">PARTIDA</th><th>HERRAMIENTA</th><th style="width: 18%;">Cantidad</th></tr></thead>
    <tbody>
    @forelse ($consumo['herramientas'] as $x)
        <tr><td>{{ $x['item'] }}</td><td>{{ $x['nombre'] }}</td><td class="d">{{ $n($x['cantidad']) }}</td></tr>
    @empty
        <tr><td colspan="3" class="c">Sin herramientas</td></tr>
    @endforelse
    </tbody>
</table>

<h2 class="sep">6.5. PERSONAL POR PARTIDA</h2>
<table class="t">
    <thead><tr><th style="width: 9%;">PARTIDA</th><th style="width: 20%;">CARGO</th><th>NOMBRE</th><th style="width: 12%;">Horas</th></tr></thead>
    <tbody>
    @forelse ($personal as $x)
        <tr><td>{{ $x['item'] }}</td><td>{{ $x['cargo'] }}</td><td>{{ $x['nombre'] }}</td><td class="d">{{ $n($x['horas']) }}</td></tr>
    @empty
        <tr><td colspan="4" class="c">Sin nombres</td></tr>
    @endforelse
    </tbody>
</table>

<h2 class="sep">6.6. CUADRILLA POR PARTIDA</h2>
<table class="t">
    <thead><tr><th style="width: 9%;">PARTIDA</th><th style="width: 20%;">CARGO</th><th>MOTIVO DEL REFUERZO</th><th style="width: 10%;">Cuadrilla APU</th><th style="width: 10%;">Cuadrilla real</th><th style="width: 10%;">Refuerzo</th><th style="width: 12%;">HH reales</th></tr></thead>
    <tbody>
    @forelse ($cuadrillas as $x)
        <tr><td>{{ $x['item'] }}</td><td>{{ $x['cargo'] }}</td><td>{{ $x['motivo'] }}</td><td class="d">{{ $x['apu'] === null ? '-' : $n($x['apu']) }}</td><td class="d"><b>{{ $x['real'] }}</b></td><td class="d">{{ $x['refuerzo'] === null ? '-' : $x['refuerzo'] }}</td><td class="d">{{ $n($x['horas']) }}</td></tr>
    @empty
        <tr><td colspan="7" class="c">Sin cuadrilla real</td></tr>
    @endforelse
    </tbody>
</table>

@foreach ($comentarios as $i => $c)
    <h2 class="sep">{{ $i + 7 }}. COMENTARIOS DE {{ mb_strtoupper($c['titulo']) }}</h2>
    <div class="com">{{ $c['texto'] }}</div>
@endforeach

<div class="firmas sep">
    <h2>12. FIRMAS</h2>
    <table>
        @foreach (array_chunk($firmas, 3) as $tres)
            <tr>@foreach ($tres as $x)<td class="et">{{ $x['area'] }}</td>@endforeach</tr>
            <tr>@foreach ($tres as $x)<td class="hueco"></td>@endforeach</tr>
            <tr>@foreach ($tres as $x)<td @style(['text-align: left' => ! $x['nombre']])>{{ $x['nombre'] ?? 'Nombre:' }}</td>@endforeach</tr>
            <tr>@foreach ($tres as $x)<td>Fecha: {{ $fecha }}</td>@endforeach</tr>
        @endforeach
    </table>
</div>
</body>
</html>
