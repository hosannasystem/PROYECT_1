<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    <style>
        @page { margin: 20px 22px 36px 22px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7px; color: #1f2937; }
        .cabecera { width: 100%; border-bottom: 2px solid #002060; padding-bottom: 6px; margin-bottom: 8px; }
        .cabecera td { vertical-align: middle; }
        .logo img { max-width: 54px; max-height: 54px; }
        .iniciales { width: 50px; height: 34px; padding-top: 16px; text-align: center; background: #002060; color: #fff; font-size: 15px; font-weight: bold; }
        .empresa { font-size: 12px; font-weight: bold; color: #002060; }
        .datos { font-size: 7.5px; color: #4b5563; }
        .titulo { text-align: right; }
        .titulo h1 { font-size: 13px; margin: 0; color: #002060; }
        .titulo .sub { font-size: 9px; color: #374151; margin-top: 2px; }
        .titulo .fecha { font-size: 7px; color: #6b7280; margin-top: 3px; }
        table.tareo { width: 100%; border-collapse: collapse; }
        table.tareo th, table.tareo td { border: 0.5px solid #94a3b8; padding: 2px 2px; text-align: center; }
        table.tareo th { font-weight: bold; font-size: 6.5px; }
        th.azul { background: #0b1f5c; color: #fff; }
        th.rojo { background: #dc2626; color: #fff; }
        th.naranja { background: #f59e0b; color: #111827; }
        th.domingo { background: #fcd34d; color: #111827; }
        td.izq { text-align: left; }
        td.letra { font-weight: bold; width: 14px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .pie { margin-top: 10px; width: 100%; }
        .pie td { vertical-align: top; padding-right: 16px; }
        .chip { display: inline-block; border: 0.5px solid #94a3b8; padding: 1px 4px; font-weight: bold; margin-right: 3px; }
        .leyenda span.item { display: inline-block; margin: 0 10px 4px 0; }
        .firma { border-top: 0.5px solid #374151; padding-top: 3px; width: 260px; margin-top: 18px; }
    </style>
</head>
<body>
    <table class="cabecera">
        <tr>
            <td style="width: 60px;">
                @if ($logo)
                    <div class="logo"><img src="{{ $logo }}" alt=""></div>
                @else
                    <div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>
                @endif
            </td>
            <td>
                <div class="empresa">{{ $empresa->razon_social }}</div>
                <div class="datos">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div>
            </td>
            <td class="titulo">
                <h1>TAREO · {{ $proyecto }}</h1>
                <div class="sub">{{ $r['regimen_texto'] }} · {{ $mes }} · {{ $r['estado_texto'] }}</div>
                <div class="fecha">Impreso el {{ $fecha }}</div>
            </td>
        </tr>
    </table>

    <table class="tareo">
        <thead>
            <tr>
                <th class="rojo" colspan="{{ count($fijas) }}">{{ $titulo }}</th>
                <th class="naranja" colspan="{{ count($dias) }}">{{ $mes }}</th>
                @if (count($conteo))<th class="azul" colspan="{{ count($conteo) }}">CONTEO DE DÍAS</th>@endif
            </tr>
            <tr>
                @foreach ($fijas as $f)<th class="azul">{{ $f }}</th>@endforeach
                @foreach ($dias as $d)<th class="{{ $d['domingo'] ? 'domingo' : 'naranja' }}">{{ $d['dia'] }}<br>{{ $d['inicial'] }}</th>@endforeach
                @foreach ($conteo as $l)<th class="azul">{{ $l['descripcion'] }}<br>({{ $l['abreviatura'] }})</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>
                    @foreach ($fila['fijas'] as $i => $v)<td class="{{ $i === 2 || $i === 4 ? 'izq' : '' }}">{{ $v }}</td>@endforeach
                    @foreach ($dias as $d)
                        @php $c = $fila['dias'][$d['fecha']] ?? null; [$fondo, $tinta] = $color($c['abreviatura'] ?? null); @endphp
                        <td class="letra" style="{{ $c ? "background:#$fondo;color:#$tinta;" : '' }}">{{ $c['abreviatura'] ?? '' }}</td>
                    @endforeach
                    @foreach ($fila['conteo'] as $n)<td>{{ $n }}</td>@endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($fijas) + count($dias) + count($conteo) }}">No hay trabajadores en este tareo.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="pie">
        <tr>
            <td class="leyenda">
                <b>LEYENDA:</b><br><br>
                @foreach ($r['leyenda'] as $l)
                    @if ($l['activo'])
                        @php [$fondo, $tinta] = $color($l['abreviatura']); @endphp
                        <span class="item"><span class="chip" style="background:#{{ $fondo }};color:#{{ $tinta }};">{{ $l['abreviatura'] }}</span>{{ $l['descripcion'] }}</span>
                    @endif
                @endforeach
            </td>
            <td style="width: 300px;">
                <div class="firma"><b>ELABORADO POR:</b> {{ $elaborado }}</div>
                <div class="firma"><b>APROBADO POR:</b> {{ $aprobado }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
