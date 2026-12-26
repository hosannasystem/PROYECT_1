<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }}</title>
    <style>
        @page { margin: 22px 24px 36px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #1f2937; }
        .cabecera { width: 100%; border-bottom: 2px solid #002060; padding-bottom: 6px; margin-bottom: 8px; }
        .cabecera td { vertical-align: middle; }
        .logo { width: 54px; height: 54px; }
        .logo img { max-width: 54px; max-height: 54px; }
        .iniciales { width: 50px; height: 34px; padding-top: 16px; text-align: center; background: #002060; color: #fff; font-size: 15px; font-weight: bold; }
        .empresa { font-size: 12px; font-weight: bold; color: #002060; }
        .datos { font-size: 7.5px; color: #4b5563; }
        .titulo { text-align: right; }
        .titulo h1 { font-size: 13px; margin: 0; color: #002060; }
        .titulo .sub { font-size: 8.5px; color: #374151; margin-top: 2px; }
        .titulo .fecha { font-size: 7px; color: #6b7280; margin-top: 3px; }
        table.listado { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.listado th { background: #002060; color: #fff; font-weight: bold; padding: 4px 3px; border: 0.5px solid #9ca3af; text-align: left; font-size: 7px; }
        table.listado td { padding: 3px; border: 0.5px solid #d1d5db; vertical-align: top; word-wrap: break-word; }
        table.listado tr:nth-child(even) td { background: #f3f4f6; }
        table.listado tr.atenuada td { color: #9ca3af; }
        table.listado tr.total-amarillo td { background: #ffff00; color: #000; font-weight: bold; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .vacio { text-align: center; color: #6b7280; padding: 14px; }
        .total { margin-top: 6px; font-size: 7px; color: #6b7280; }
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
                <h1>{{ $titulo }}</h1>
                @if ($subtitulo)<div class="sub">{{ $subtitulo }}</div>@endif
                <div class="fecha">Impreso el {{ $fecha }}</div>
            </td>
        </tr>
    </table>

    <table class="listado">
        <thead>
            <tr>
                @foreach ($columnas as $columna)
                    <th style="width: {{ $columna['ancho'] }};">{{ $columna['titulo'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr class="{{ ! empty($fila['total']) ? 'total-amarillo' : (! empty($fila['atenuada']) ? 'atenuada' : '') }}">
                    @foreach ($fila['celdas'] as $celda)
                        <td>{{ $celda }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="vacio" colspan="{{ count($columnas) }}">No hay registros.</td></tr>
            @endforelse
        </tbody>
    </table>

    @php $cuantas = count(array_filter($filas, fn ($f) => empty($f['total']))); @endphp
    <div class="total">Total: {{ $cuantas }} {{ $cuantas === 1 ? 'registro' : 'registros' }}</div>
    @foreach ($pie ?? [] as $linea)
        <div class="total">{{ $linea }}</div>
    @endforeach
</body>
</html>
