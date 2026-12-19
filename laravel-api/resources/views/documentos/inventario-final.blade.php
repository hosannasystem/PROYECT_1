<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Inventario {{ $tipo === 'final' ? 'final' : 'de transferencia' }} {{ $almacen }}</title>
    <style>
        @page { margin: 22px 24px 36px 24px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; }
        .datos { width: 100%; margin-bottom: 6px; }
        .datos td { padding: 1.5px 3px; vertical-align: top; }
        .datos .et { font-weight: bold; width: 110px; }
        .datos .v { font-weight: bold; }
        .logo img { max-width: 60px; max-height: 50px; }
        .titulo { font-size: 12px; font-weight: bold; text-align: right; }
        .sub { text-align: right; font-size: 8px; color: #374151; }
        .gris { background: #bfbfbf; font-weight: bold; }
        .resp { width: 100%; margin: 4px 0 6px 0; }
        .resp td { padding: 2px 4px; }
        .tipo { width: 100%; margin-bottom: 6px; }
        .tipo td { padding: 2px 4px; font-weight: bold; }
        .marcado { border: 1px solid #111827; padding: 1px 4px; }
        table.items { width: 100%; table-layout: fixed; }
        table.items th { background: #bfbfbf; font-weight: bold; padding: 4px 3px; border: 0.5px solid #6b7280; text-align: left; font-size: 7px; }
        table.items td { padding: 3px; border: 0.5px solid #9ca3af; text-align: center; word-wrap: break-word; }
        table.items td.izq { text-align: left; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .vacio { color: #6b7280; padding: 12px; }
        .firmas { width: 100%; margin-top: 34px; page-break-inside: avoid; }
        .firmas td { width: 25%; padding: 0 10px; vertical-align: top; }
        .linea { border-top: 1.5px solid #111827; padding-top: 3px; }
        .impreso { margin-top: 10px; font-size: 6.5px; color: #6b7280; }
    </style>
</head>
<body>
    <table class="datos">
        <tr>
            <td class="et">RAZON SOCIAL</td><td class="v">{{ $empresa['razon_social'] }}</td>
            <td rowspan="4" class="titulo">
                @if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@endif
                INVENTARIO {{ $tipo === 'final' ? 'FINAL' : 'DE TRANSFERENCIA' }} N.º {{ $numero }}
                <div class="sub">{{ $almacen }}</div>
                <div class="sub">Estado: {{ $estado }}</div>
            </td>
        </tr>
        <tr><td class="et">RUC:</td><td class="v">{{ $empresa['ruc'] }}</td></tr>
        <tr><td class="et">DIRECCION</td><td class="v">{{ $empresa['direccion'] }}</td></tr>
        <tr><td class="et">CORREO:</td><td class="v">{{ $empresa['correo'] }}</td></tr>
        <tr><td class="et">PROYECTO</td><td class="v" colspan="2">{{ $proyecto }}</td></tr>
        <tr><td class="et">FECHA FINAL DE OBRA</td><td class="v" colspan="2">{{ $fecha_fin_obra }}</td></tr>
    </table>

    <table class="resp">
        <tr><td style="width: 110px;"></td><td></td><td class="gris" style="width: 80px;">FECHA INICIAL</td><td class="gris" style="width: 80px;">FECHA FINAL</td><td class="gris" style="width: 200px;">MOTIVO</td></tr>
        @foreach ($responsables as $n => $r)
            <tr>
                <td style="font-weight: bold;">RESPONSABLE {{ $n + 1 }}:</td>
                <td style="font-weight: bold;">{{ $r['nombre'] }}</td>
                <td style="font-weight: bold;">{{ $r['inicio'] }}</td>
                <td style="font-weight: bold;">{{ $r['fin'] }}</td>
                <td>{{ $r['motivo'] }}</td>
            </tr>
        @endforeach
    </table>

    <table class="tipo">
        <tr>
            <td style="width: 110px;">TIPO DE INVENTARIO</td>
            <td style="width: 90px;"><span class="{{ $tipo === 'final' ? 'marcado' : '' }}">1. FINAL</span></td>
            <td style="width: 130px;"><span class="{{ $tipo === 'transferencia' ? 'marcado' : '' }}">2. TRANSFERENCIA</span></td>
            <td>MOTIVO: {{ $motivo }}@if ($nuevo) &nbsp;·&nbsp; NUEVO ALMACENERO: {{ $nuevo }}@endif</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                @foreach ($columnas as $k => $c)
                    <th style="width: {{ [4, 18, 7, 9, 12, 9, 10, 10, 9, 12][$k] }}%;">{{ $c }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>
                    @foreach ($fila as $k => $v)
                        <td class="{{ $k === 1 ? 'izq' : '' }}">{{ $v }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="vacio" colspan="{{ count($columnas) }}">El almacén no tiene stock.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="firmas">
        <tr>
            @foreach ($firmas as $f)
                <td>
                    <div class="linea">{{ $f['titulo'] }}</div>
                    <div>{{ $f['nombre'] }}</div>
                    <div>{{ $f['cargo'] }}</div>
                    <div>{{ $f['fecha'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    <div class="impreso">Impreso el {{ $impreso }}</div>
</body>
</html>
