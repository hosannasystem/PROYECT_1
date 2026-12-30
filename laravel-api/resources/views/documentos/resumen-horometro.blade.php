<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $r['titulo'] }}</title>
    <style>
        @page { margin: 20px 20px 34px 20px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5px; color: #1f2937; }
        .cabecera { width: 100%; border-bottom: 2px solid #002060; padding-bottom: 5px; margin-bottom: 6px; }
        .cabecera td { vertical-align: middle; }
        .logo img { max-width: 48px; max-height: 48px; }
        .iniciales { width: 46px; height: 31px; padding-top: 14px; text-align: center; background: #002060; color: #fff; font-size: 14px; font-weight: bold; }
        .empresa { font-size: 11px; font-weight: bold; color: #002060; }
        .datos { font-size: 7px; color: #4b5563; }
        .titulo { text-align: right; }
        .titulo h1 { font-size: 13px; margin: 0; color: #002060; }
        table.ficha { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 7.5px; }
        table.ficha td { border: 0.5px solid #9ca3af; padding: 3px 5px; }
        table.ficha td.t, th { background: #002060; color: #fff; font-weight: bold; }
        table.hoja { width: 100%; border-collapse: collapse; }
        table.hoja th { border: 0.5px solid #9ca3af; padding: 2px 1px; text-align: center; font-size: 5.5px; }
        table.hoja td { border: 0.5px solid #9ca3af; padding: 1.5px 2px; text-align: right; word-wrap: break-word; }
        table.hoja td.c { text-align: center; }
        table.hoja td.o { text-align: left; font-size: 5.5px; }
        table.hoja td.corte { border-left: 2px solid #002060; }
        .k2 { background: #bdd7ee; } .k5 { background: #ffe699; } .k8 { background: #c6e0b4; }
        tr.total td { font-weight: bold; border-top: 1.5px solid #002060; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        table.ambos { border-collapse: collapse; margin-top: 8px; font-size: 7.5px; page-break-inside: avoid; }
        table.ambos th, table.ambos td { border: 0.5px solid #9ca3af; padding: 3px 8px; }
        table.ambos td { text-align: right; font-weight: bold; }
        .aviso { margin: 0 0 6px; color: #c00000; font-weight: bold; font-size: 7.5px; }
        .nota { margin-top: 6px; color: #6b7280; }
    </style>
</head>
<body>
    @php $n = fn ($v) => $v === null ? '' : number_format($v, 2); @endphp
    <table class="cabecera">
        <tr>
            <td style="width: 54px;">@if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@else<div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>@endif</td>
            <td><div class="empresa">{{ $empresa->razon_social }}</div><div class="datos">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div></td>
            <td class="titulo"><h1>{{ $r['titulo'] }}</h1><div class="datos">Impreso el {{ $fecha }}</div></td>
        </tr>
    </table>
    <table class="ficha">
        <tr><td class="t">PROYECTO</td><td>{{ $proyecto->codigo }} — {{ $proyecto->nombre }}</td><td class="t">PROVEEDOR</td><td>{{ $r['proveedor'] ?: '—' }}@if ($r['proveedor_ruc']) · RUC {{ $r['proveedor_ruc'] }}@endif</td><td class="t">DESDE</td><td>{{ $f($r['desde']) }}</td></tr>
        <tr><td class="t">EQUIPO</td><td>{{ $r['equipo'] }} ({{ $r['tipo'] }})</td><td class="t">CÓDIGO</td><td>{{ $r['codigo'] }}</td><td class="t">HASTA</td><td>{{ $f($r['hasta']) }}</td></tr>
    </table>
    @if ($r['aviso'])<div class="aviso">{{ $r['aviso'] }}</div>@endif

    <table class="hoja">
        <thead>
            <tr>@foreach (['DÍA', 'NOCHE'] as $t)<th colspan="11">TURNO {{ $t }}</th>@endforeach</tr>
            <tr>@foreach ([1, 2] as $t)<th rowspan="2" style="width: 2.4%">DÍA</th><th colspan="3">HORÓMETRO</th><th colspan="3">HORAS PRODUCTIVAS</th><th colspan="3">TIEMPO NO PRODUCTIVO</th><th rowspan="2" style="width: 10.4%">OBSERVACIONES</th>@endforeach</tr>
            <tr>@foreach ([1, 2] as $t)@foreach ([1, 2, 3] as $g)<th style="width: 4.3%">INICIAL</th><th style="width: 4.3%">FINAL</th><th style="width: 3.8%">TOTAL</th>@endforeach @endforeach</tr>
        </thead>
        <tbody>
            @foreach ($r['dias'] as $d)
                @foreach ($d['filas'] as $i => $fila)
                    <tr>
                        @foreach (['dia', 'noche'] as $t)
                            <td class="c {{ $t === 'noche' ? 'corte' : '' }}">{{ $i === 0 ? $d['dia'] : '' }}</td>
                            @for ($k = 0; $k < 9; $k++)<td class="k{{ $k }}">{{ $n($fila[$t][$k] ?? null) }}</td>@endfor
                            <td class="o">{{ $fila[$t][9] ?? '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            @endforeach
            <tr class="total">
                @foreach (['dia', 'noche'] as $t)
                    <td class="c {{ $t === 'noche' ? 'corte' : '' }}" colspan="3">TOTAL</td><td class="k2">{{ $n($r['totales'][$t]['horometro']) }}</td>
                    <td colspan="2"></td><td class="k5">{{ $n($r['totales'][$t]['productivas']) }}</td>
                    <td colspan="2"></td><td class="k8">{{ $n($r['totales'][$t]['no_productivas']) }}</td><td></td>
                @endforeach
            </tr>
        </tbody>
    </table>
    <table class="ambos">
        <tr><th>TOTAL DE LOS DOS TURNOS</th><th>HORÓMETRO</th><th>HORAS PRODUCTIVAS</th><th>TIEMPO NO PRODUCTIVO</th></tr>
        <tr><td style="text-align: left;">HORAS</td><td class="k2">{{ $n($r['totales']['ambos']['horometro']) }}</td><td class="k5">{{ $n($r['totales']['ambos']['productivas']) }}</td><td class="k8">{{ $n($r['totales']['ambos']['no_productivas']) }}</td></tr>
    </table>
    <div class="nota">Solo cuentan los partes diarios aprobados. El tiempo con el motor apagado no se resta, porque el horómetro no avanza.</div>
</body>
</html>
