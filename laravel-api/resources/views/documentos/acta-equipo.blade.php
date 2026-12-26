{{-- Acta de inspección de equipo (ActaEquipoDocumento). Se arma en memoria: no se guarda. $fotos = imágenes en línea; vacío al descargarla. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $a->titulo() }}</title>
    <style>
        @page { margin: 26px 28px 36px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .cab td { border: 0.8px solid #6b7280; vertical-align: middle; }
        .cab .logo { width: 22%; text-align: center; padding: 5px; font-weight: bold; font-size: 9px; }
        .cab .logo img { max-width: 130px; max-height: 46px; }
        .cab .tit { text-align: center; font-size: 14px; font-weight: bold; background: #002060; color: #fff; }
        .cab .num { width: 22%; text-align: center; font-size: 8.5px; line-height: 1.6; }
        .datos { margin-top: 7px; }
        .datos td { border: 0.6px solid #6b7280; padding: 3px 5px; }
        .datos .et { background: #e5e7eb; font-weight: bold; width: 12%; }
        h2 { background: #00b050; color: #fff; font-size: 8.5px; margin: 9px 0 0; padding: 4px 6px; page-break-after: avoid; }
        .t th { background: #002060; color: #fff; padding: 3px 4px; text-align: left; font-size: 7px; }
        .t th.c { text-align: center; }
        .t td { border: 0.6px solid #94a3b8; padding: 3px 4px; word-wrap: break-word; }
        .t thead { display: table-header-group; }
        .t tr { page-break-inside: avoid; }
        .t .i { width: 4%; text-align: right; }
        .t .g td { color: #dc2626; font-weight: bold; background: #fef2f2; }
        .mal { color: #dc2626; font-weight: bold; }
        .obs { border: 0.6px solid #94a3b8; padding: 5px 6px; min-height: 24px; white-space: pre-line; }
        .fotos td { width: 33.33%; border: 0.6px solid #94a3b8; padding: 5px; text-align: center; vertical-align: top; }
        .fotos img { max-width: 235px; max-height: 190px; }
        .fotos tr { page-break-inside: avoid; }
        .firmas { margin-top: 26px; page-break-inside: avoid; }
        .firmas td { width: 50%; text-align: center; line-height: 1.6; padding: 0 60px; }
        .firmas .l { border-top: 0.8px solid #1e40af; padding-top: 3px; }
        .pie { margin-top: 8px; font-size: 6.5px; color: #6b7280; }
    </style>
</head>
<body>
<table class="cab"><tr>
    <td class="logo">@if ($logo)<img src="{{ $logo }}">@else{{ $empresa->razon_social }}@endif</td>
    <td class="tit">ACTA DE INSPECCIÓN DE EQUIPO<br>{{ $clase }}</td>
    <td class="num"><b>N.° {{ $a->numero }}</b><br>FECHA DE {{ $clase }}: {{ $a->fecha->format('d/m/Y') }}<br>{{ $situacion }}</td>
</tr></table>
<table class="datos">
    <tr><td class="et">EMPRESA</td><td>{{ $empresa->razon_social }}</td><td class="et">RUC</td><td>{{ $empresa->ruc }}</td></tr>
    <tr><td class="et">PROYECTO</td><td>{{ $a->proyecto->codigo }} — {{ $a->proyecto->nombre }}</td><td class="et">EQUIPO</td><td>{{ $a->equipo_codigo }} — {{ $a->equipo_nombre }} ({{ mb_strtoupper($a->tipo) }})</td></tr>
</table>

@foreach ($tablas as $n => $t)
    <h2>{{ $n + 1 }}. {{ $t['titulo'] }}</h2>
    <table class="t">
        <thead><tr><th class="i">ÍTEM</th>@foreach ($t['columnas'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($t['filas'] as $f)
            @if ($f['titulo'])
                <tr class="g"><td class="i">{{ $f['numero'] }}</td><td colspan="{{ count($t['columnas']) }}">{{ $f['valores'][0] }}</td></tr>
            @else
                <tr><td class="i">{{ $f['numero'] }}</td>@foreach ($f['valores'] as $v)<td @class(['mal' => in_array($v, ['MAL', 'NO', 'NO TIENE'], true)])>{{ $v }}</td>@endforeach</tr>
            @endif
        @empty
            <tr><td colspan="{{ count($t['columnas']) + 1 }}" style="text-align: center;">Sin ítems</td></tr>
        @endforelse
        </tbody>
    </table>
@endforeach

<h2>7. GALERÍA DE FOTOS</h2>
@if ($fotos)
    <table class="fotos">
        @foreach (array_chunk($a->fotos, 3, true) as $grupo)
            <tr>
                @foreach ($grupo as $i => $x)<td><img src="{{ $fotos[$i] }}"><br><b>{{ $i + 1 }}. {{ $x['nombre'] }}</b><br>{{ $x['comentario'] }}</td>@endforeach
                @for ($k = count($grupo); $k < 3; $k++)<td></td>@endfor
            </tr>
        @endforeach
    </table>
@else
    <table class="t">
        <thead><tr><th class="i">ÍTEM</th><th>NOMBRE</th><th>COMENTARIO</th></tr></thead>
        <tbody>
        @forelse ($a->fotos as $i => $x)<tr><td class="i">{{ $i + 1 }}</td><td>{{ $x['nombre'] }}</td><td>{{ $x['comentario'] }}</td></tr>
        @empty<tr><td colspan="3" style="text-align: center;">Sin fotos</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($a->fotos && $a->enviado_correo)<div class="pie">Las fotos se enviaron al correo {{ $a->enviado_correo }}; no se guardan en el sistema.</div>@endif
@endif

<h2>OBSERVACIONES ENTREGADAS POR EL PROVEEDOR</h2>
<div class="obs">{{ $a->observaciones ?: '—' }}</div>

<table class="firmas"><tr>
    @foreach ($firmas as $f)
        <td><div class="l"><b>{{ $f['nombre'] ?: '—' }}</b><br>{{ $f['cargo'] }}<br>{{ $f['en'] }}<br>{{ $f['texto'] }}</div></td>
    @endforeach
</tr></table>
</body>
</html>
