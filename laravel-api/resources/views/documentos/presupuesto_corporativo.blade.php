<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Presupuesto {{ $p->codigo }}</title>
    <style>
        @page { margin: 26px 28px 40px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #111827; }
        table { border-collapse: collapse; }
        .cab { width: 100%; }
        .cab td { vertical-align: top; }
        .logo img { max-width: 90px; max-height: 60px; }
        .iniciales { width: 80px; height: 40px; padding-top: 18px; text-align: center; background: #002060; color: #fff; font-size: 18px; font-weight: bold; }
        .titulo { text-align: right; color: #002060; }
        .titulo h1 { font-size: 20px; margin: 4px 0 10px 0; }
        .numero { font-size: 13px; font-weight: bold; color: #002060; }
        .numero span { margin-left: 18px; }
        .empresa td { padding: 1px 0; font-size: 8.5px; }
        .empresa td.et { font-weight: bold; width: 80px; }
        .fecha { text-align: right; font-weight: bold; color: #002060; margin-top: 4px; }
        .bloque { width: 100%; margin-top: 10px; }
        .bloque td { vertical-align: top; width: 50%; }
        .gris { background: #a6a6a6; color: #fff; font-weight: bold; padding: 1px 4px; font-size: 8px; }
        .valor { padding: 2px 4px 4px 4px; font-weight: bold; }
        .valor.normal { font-weight: normal; }
        table.detalle { width: 100%; margin-top: 12px; table-layout: fixed; }
        table.detalle th { background: #002060; color: #fff; font-weight: bold; padding: 3px; border: 0.5px solid #8c8c8c; text-align: left; font-size: 7.5px; }
        table.detalle td { padding: 3px; border: 0.5px solid #d1d5db; vertical-align: top; word-wrap: break-word; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        tr.grupo td { font-weight: bold; color: #c00000; background: #f9fafb; }
        tr.total td { font-weight: bold; background: #002060; color: #fff; font-size: 9px; }
        .der, table.detalle th.der { text-align: right; }
        .cen, table.detalle th.cen { text-align: center; }
        .firmas { width: 100%; margin-top: 18px; page-break-inside: avoid; }
        .firmas td { vertical-align: top; width: 50%; padding-right: 10px; }
        .firma-tit { font-weight: bold; margin-bottom: 2px; }
        .firma { width: 100%; color: #6b7280; margin-bottom: 6px; }
        .firma td { padding: 0; }
        .hora { text-align: right; background: #f3f4f6; padding: 1px 4px; width: 70px; }
        .rojo { color: #b91c1c; }
        .estado { font-size: 8px; color: #374151; text-align: right; margin-top: 2px; }
        .pie { margin-top: 10px; font-size: 7px; color: #6b7280; }
    </style>
</head>
<body>
    <table class="cab">
        <tr>
            <td style="width: 55%;">
                @if ($logo)
                    <div class="logo"><img src="{{ $logo }}" alt=""></div>
                @else
                    <div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>
                @endif
                <table class="empresa" style="margin-top: 6px;">
                    <tr><td class="et">RAZÓN SOCIAL</td><td>{{ $empresa->razon_social }}</td></tr>
                    <tr><td class="et">RUC</td><td>{{ $empresa->ruc }}</td></tr>
                    <tr><td class="et">DIRECCIÓN</td><td>{{ $empresa->direccion }}</td></tr>
                    <tr><td class="et">CORREO</td><td>{{ mb_strtoupper($empresa->correo) }}</td></tr>
                    <tr><td class="et">TELÉFONO:</td><td>{{ $empresa->telefono }}</td></tr>
                </table>
            </td>
            <td class="titulo">
                <h1>PRESUPUESTO</h1>
                <div class="numero">{{ $p->codigo }}</div>
                <div class="fecha">FECHA &nbsp; {{ $creado->format('d/m/Y') }}</div>
                <div class="estado">Estado: {{ $p->estado_texto }}</div>
            </td>
        </tr>
    </table>
    <table class="bloque">
        <tr>
            <td style="padding-right: 14px;"><div class="gris">NOMBRE DE GASTOS</div><div class="valor">{{ $p->nombre }}</div></td>
            <td><div class="gris">TOTAL DE PRESUPUESTO (CON IGV)</div><div class="valor">S/ {{ number_format($p->total, 2) }}</div></td>
        </tr>
    </table>
    <table class="detalle">
        <thead>
            <tr>
                <th style="width: 8%;">ÍTEM</th>
                <th style="width: 44%;">NOMBRE DE PARTIDAS</th>
                <th style="width: 9%;" class="cen">UNIDAD</th>
                <th style="width: 11%;" class="der">CANTIDAD</th>
                <th style="width: 13%;" class="der">PRECIO</th>
                <th style="width: 15%;" class="der">PRECIO TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($p->grupos as $g)
                @php $n = $loop->iteration; @endphp
                <tr class="grupo"><td>{{ $n }}</td><td colspan="4">{{ $g->nombre }}</td><td class="der">S/ {{ number_format($g->total, 2) }}</td></tr>
                @foreach ($g->partidas as $x)
                    <tr>
                        <td>{{ $n }}.{{ $loop->iteration }}</td>
                        <td>{{ $x->descripcion }}</td>
                        <td class="cen">{{ $x->unidad?->abreviatura }}</td>
                        <td class="der">{{ $x->cantidad === null ? '' : rtrim(rtrim(number_format($x->cantidad, 3), '0'), '.') }}</td>
                        <td class="der">{{ $x->precio === null ? '' : 'S/ '.number_format($x->precio, 2) }}</td>
                        <td class="der">S/ {{ number_format($x->total, 2) }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total"><td colspan="5">TOTAL DE PRESUPUESTO</td><td class="der">S/ {{ number_format($p->total, 2) }}</td></tr>
        </tbody>
    </table>
    <table class="firmas">
        <tr>
            <td>
                <div class="firma-tit">ELABORADO POR</div>
                <table class="firma"><tr><td>{{ $p->creado_nombre }}</td><td class="hora">{{ $creado->format('d/m/Y') }}</td></tr><tr><td>{{ mb_strtoupper($p->creado_cargo) }}</td><td class="hora">{{ $creado->format('h:i a') }}</td></tr></table>
            </td>
            <td>
                <div class="firma-tit">APROBADO POR</div>
                @if ($aprobado)
                    <table class="firma"><tr><td>{{ $p->aprobado_nombre }}</td><td class="hora">{{ $aprobado->format('d/m/Y') }}</td></tr><tr><td>{{ mb_strtoupper($p->aprobado_cargo) }}</td><td class="hora">{{ $aprobado->format('h:i a') }}</td></tr></table>
                @else
                    <table class="firma"><tr><td>PENDIENTE: GERENTE GENERAL</td></tr></table>
                @endif
            </td>
        </tr>
    </table>
    <div class="pie">Precios con IGV incluido. Impreso el {{ $impreso }}</div>
</body>
</html>
