{{-- Resumen de metrados hasta una valorización (ResumenMetradosDocumento). Mismo orden que la hoja de la obra. $n = número con 2 a 4 decimales. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Resumen de metrados {{ $codigo }}</title>
    <style>
        @page { margin: 26px 28px 36px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .t td, .t th { border: 0.6px solid #6b7280; padding: 3px 4px; vertical-align: middle; word-wrap: break-word; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .am td { background: #ffff99; font-weight: bold; }
        .na { background: #fabf8f; } .az { background: #1f497d; color: #fff; } .ne { background: #000; color: #fff; }
        .c { text-align: center; } .d { text-align: right; } .tit { font-weight: bold; }
        .datos td { padding: 1.5px 4px; vertical-align: top; }
        .firmas { page-break-inside: avoid; margin-top: 58px; }
        .firmas td { width: 33.33%; text-align: center; padding: 0 18px; vertical-align: top; }
        .firmas div { border-top: 0.6px solid #111827; padding-top: 3px; }
    </style>
</head>
<body>
<table class="t am">
    <tr>
        <td class="c" style="width: 20%; background: #fff;">@if ($logo)<img src="{{ $logo }}" style="max-width: 110px; max-height: 40px;">@else{{ $empresa->razon_social }}@endif</td>
        <td colspan="2" class="c" style="font-size: 12px;">RESUMEN DE METRADOS EJECUTADO VAL. N° {{ $v->numero }}</td>
    </tr>
    <tr><td colspan="2">TIPO DE DOCUMENTO: VALORIZACIÓN</td><td class="c" style="width: 26%;">FECHA: {{ $v->hasta->format('d/m/Y') }}</td></tr>
    <tr><td colspan="3">CÓDIGO: {{ $codigo }}</td></tr>
</table>
@if ($estado)<p style="color: #c00000; font-weight: bold; margin: 6px 0 0 4px;">{{ $estado }}</p>@endif
<table class="datos" style="margin: 6px 0 8px;">
    @foreach ($cabecera as $que => $valor)<tr><td style="width: 120px; font-weight: bold;">{{ $que }}:</td><td>{{ $valor instanceof \Illuminate\Support\Carbon ? $valor->format('d/m/Y') : ($valor ?: '—') }}</td></tr>
    @endforeach
</table>
<table class="t">
    <thead>
        <tr>
            <th rowspan="2" class="na" style="width: 52px;">PARTIDA</th><th rowspan="2" class="na">DESCRIPCIÓN</th><th rowspan="2" class="na" style="width: 26px;">UND</th><th rowspan="2" class="na" style="width: 50px;">METRADO BASE</th>
            @foreach ($columnas as $c)<th class="ne" style="width: 68px;">{{ $c['titulo'] }}</th>@endforeach
            <th rowspan="2" class="az" style="width: 58px;">ACUMULADO</th><th rowspan="2" class="az" style="width: 50px;">SALDO</th>
        </tr>
        <tr>@foreach ($columnas as $c)<th class="na" style="font-size: 6px;">{{ $c['periodo'] }}</th>@endforeach</tr>
    </thead>
    <tbody>
    @forelse ($filas->where('va', true) as $f)
        <tr>
            <td class="{{ $f['es_titulo'] ? 'tit' : '' }}">{{ $f['item'] }}</td>
            <td class="{{ $f['es_titulo'] ? 'tit' : '' }}" style="padding-left: {{ 4 + 6 * ($f['nivel'] - 1) }}px;">{{ $f['descripcion'] }}</td>
            @if ($f['es_titulo'])
                <td></td><td></td>@foreach ($columnas as $c)<td></td>@endforeach<td></td><td></td>
            @else
                <td class="c">{{ $f['unidad'] }}</td><td class="d">{{ $n($f['metrado']) }}</td>
                @foreach ($columnas as $c)<td class="d">{{ (float) ($x = $suma($f, $c['numeros'])) > 0 ? $n($x) : '' }}</td>@endforeach
                <td class="d tit">{{ $n($f['acumulado']) }}</td><td class="d">{{ $n($f['saldo']) }}</td>
            @endif
        </tr>
    @empty
        <tr><td colspan="{{ 6 + count($columnas) }}" class="c">Sin metrados en estas fechas.</td></tr>
    @endforelse
    </tbody>
</table>
@if ($conforme)<p>{{ $conforme }}</p>@endif
<table class="firmas"><tr>
    @foreach ($firmas as $x)<td><div>{{ $x['nombre'] }}<br><b>{{ $x['area'] }}</b></div></td>@endforeach
</tr></table>
</body>
</html>
