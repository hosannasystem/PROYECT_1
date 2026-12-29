<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Vale de salida {{ $vale->numero }}{{ $despacho ? ' · Salida '.$despacho->numero : '' }}</title>
    <style>
        @page { margin: 18px 20px 28px 20px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; }
        .cab { width: 100%; }
        .cab td { vertical-align: top; }
        .logo img { max-width: 70px; max-height: 40px; }
        .iniciales { width: 56px; height: 26px; padding-top: 10px; text-align: center; background: #002060; color: #fff; font-size: 14px; font-weight: bold; }
        .empresa { font-size: 7px; margin-top: 3px; }
        .titulo { text-align: center; color: #002060; }
        .titulo h1 { font-size: 14px; margin: 2px 0 1px 0; }
        .titulo .tipo { font-size: 8px; font-weight: bold; }
        .control { border: 0.6px solid #8c8c8c; font-size: 7px; float: right; }
        .control td { padding: 1px 5px; border: 0.6px solid #8c8c8c; }
        .control .et { background: #e5e7eb; font-weight: bold; }
        .numero { font-size: 11px; font-weight: bold; color: #b91c1c; text-align: right; margin-top: 3px; }
        .datos { width: 100%; margin-top: 6px; }
        .datos td { padding: 1.5px 3px; border: 0.5px solid #d1d5db; }
        .datos .et { background: #a6a6a6; color: #fff; font-weight: bold; width: 11%; font-size: 6.5px; }
        table.detalle { width: 100%; margin-top: 6px; table-layout: fixed; }
        table.detalle th { background: #a6a6a6; color: #fff; font-weight: bold; padding: 2px; border: 0.5px solid #8c8c8c; font-size: 6.5px; text-align: center; }
        table.detalle td { padding: 2px; border: 0.5px solid #d1d5db; vertical-align: top; word-wrap: break-word; }
        table.detalle td.sale { font-weight: bold; background: #fef9c3; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .der { text-align: right; }
        .cen { text-align: center; }
        .gris { color: #6b7280; font-size: 6.5px; }
        .obs { margin-top: 4px; font-size: 7px; }
        .firmas { width: 100%; margin-top: 26px; page-break-inside: avoid; table-layout: fixed; }
        .firmas td { vertical-align: top; text-align: center; padding: 0 8px; }
        .linea { border-top: 0.6px solid #111827; padding-top: 2px; font-weight: bold; font-size: 7px; }
        .nombre { font-size: 7px; min-height: 9px; }
        .pie { margin-top: 6px; font-size: 6px; color: #6b7280; }
    </style>
</head>
<body>
    <table class="cab">
        <tr>
            <td style="width: 30%;">
                @if ($logo)
                    <div class="logo"><img src="{{ $logo }}" alt=""></div>
                @else
                    <div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>
                @endif
                <div class="empresa"><strong>{{ $empresa->razon_social }}</strong><br>RUC {{ $empresa->ruc }}</div>
            </td>
            <td class="titulo" style="width: 40%;">
                <h1>VALE DE SALIDA</h1>
                <div class="tipo">{{ $vale->tipo === 'retornable' ? 'RETORNABLE' : 'NO RETORNABLE' }}</div>
                @if ($despacho)<div style="margin-top: 2px;">SALIDA N.° {{ $despacho->numero }}</div>@endif
            </td>
            <td style="width: 30%;">
                <table class="control">
                    <tr><td class="et">VERSIÓN</td><td>{{ $vale->formato_version ?? '—' }}</td></tr>
                    <tr><td class="et">FECHA DE APROBACIÓN</td><td>{{ $vale->formato_fecha?->format('d/m/Y') ?? '—' }}</td></tr>
                </table>
                <div style="clear: both;"></div>
                <div class="numero">N.° {{ $vale->numero }}</div>
            </td>
        </tr>
    </table>

    <table class="datos">
        <tr>
            <td class="et">OBRA</td><td style="width: 39%;">{{ $vale->proyecto->codigo }} — {{ $vale->proyecto->nombre }}</td>
            <td class="et">ALMACÉN</td><td>{{ $vale->almacen->codigo }} — {{ $vale->almacen->nombre }}</td>
        </tr>
        <tr>
            <td class="et">ÁREA</td><td>{{ mb_strtoupper($vale->area->nombre) }}</td>
            <td class="et">SOLICITADO</td><td>{{ $solicitado?->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td class="et">FECHA DE SALIDA</td><td>{{ $despacho?->fecha->format('d/m/Y') ?? '—' }}</td>
            <td class="et">ESTADO</td><td>{{ \App\Models\ValeSalida::ESTADOS[$vale->estado] ?? $vale->estado }}</td>
        </tr>
        @if ($vale->tipo === 'retornable')
            <tr>
                <td class="et">DEVOLVER EL</td><td colspan="3"><strong>{{ $vale->fecha_devolucion?->format('d/m/Y') }}</strong> &nbsp; (herramientas que vuelven al almacén con un vale de entrada)</td>
            </tr>
        @endif
    </table>

    <table class="detalle">
        <thead>
            <tr>
                <th style="width: 4%;">ÍTEM</th>
                <th style="width: 9%;">CÓDIGO</th>
                <th style="width: 30%;">DESCRIPCIÓN</th>
                <th style="width: 6%;">U.M.</th>
                <th style="width: 21%;">PARTIDA / CENTRO DE COSTO</th>
                <th style="width: 10%;">PEDIDO</th>
                <th style="width: 10%;">{{ $despacho ? 'ENTREGA' : 'ENTREGADO' }}</th>
                <th style="width: 10%;">FALTA</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $f)
                @php($i = $f['i'])
                <tr>
                    <td class="cen">{{ $i->item }}</td>
                    <td>{{ $i->material?->codigo }}</td>
                    <td>
                        {{ $i->descripcion }}
                        @if ($f['reciben'] ?? '')
                            <div><strong>Recibe:</strong> {{ $f['reciben'] }}</div>
                        @elseif ($vale->tipo === 'retornable' && $i->responsables->isNotEmpty())
                            <div class="gris">Responsables: {{ $i->responsables->map(fn ($r) => $r->trabajador_codigo.' '.$r->trabajador_nombre.' ('.$n($r->cantidad).')')->implode(', ') }}</div>
                        @endif
                        @if ($f['estado'] ?? '')
                            <div class="gris">Estado: {{ $f['estado'] }}</div>
                        @endif
                        @if ($i->codigo_inventario || $i->ubicacion)
                            <div class="gris">{{ collect([$i->codigo_inventario ? 'Cód. inv. '.$i->codigo_inventario : null, $i->ubicacion ? 'Ubic. '.$i->ubicacion : null])->filter()->implode(' · ') }}</div>
                        @endif
                    </td>
                    <td class="cen">{{ $i->unidadMedida?->abreviatura ?? $i->unidadMedida?->nombre }}</td>
                    <td>
                        @if ($i->partida_item)
                            {{ $i->partida_item }} {{ $i->partida_descripcion }}
                            @if ($i->centro_costo)<div class="gris">C.C. {{ $i->centro_costo }}</div>@endif
                        @else
                            {{ $i->partida_pedida ? 'Otro fin' : 'Sin partida' }}
                        @endif
                        @if ($i->partida_pedida)<div class="gris">Se pidió para {{ $i->partida_pedida }}. Motivo: {{ $i->motivo_partida }}</div>@endif
                    </td>
                    <td class="der">{{ $n($i->cantidad) }}</td>
                    <td class="der sale">{{ $f['sale'] > 0 ? $n($f['sale']) : '—' }}</td>
                    <td class="der">{{ $f['falta'] > 0 ? $n($f['falta']) : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($vale->observaciones)
        <div class="obs"><strong>Observaciones del vale:</strong> {{ $vale->observaciones }}</div>
    @endif
    @if ($m = $despacho ? null : ($vale->motivo_rechazo ?? $vale->motivo_anulacion ?? $vale->motivo_cierre))
        <div class="obs"><strong>{{ \App\Models\ValeSalida::ESTADOS[$vale->estado] ?? $vale->estado }}:</strong> {{ $m }}</div>
    @endif
    @if ($despacho?->observaciones)
        <div class="obs"><strong>Observaciones del almacén:</strong> {{ $despacho->observaciones }}</div>
    @endif

    <table class="firmas">
        <tr>
            <td>
                <div class="nombre">{{ $vale->solicitante_nombre }}</div>
                <div class="linea">SOLICITADO POR</div>
                @if ($vale->digitado_por_nombre)<div class="gris">Digitado por: {{ $vale->digitado_por_nombre }}</div>@endif
            </td>
            <td>
                <div class="nombre">{{ $vale->autorizado_nombre }}</div>
                <div class="linea">AUTORIZADO POR</div>
                @if ($autorizado)<div class="gris">{{ $autorizado->format('d/m/Y H:i') }}</div>@endif
            </td>
            <td>
                <div class="nombre">{{ $despacho?->empleado_nombre }}</div>
                <div class="linea">ENTREGADO POR (ALMACÉN)</div>
                <div class="gris">{{ $entregado?->format('d/m/Y H:i') }}</div>
            </td>
            <td>
                <div class="nombre">{{ $despacho?->recibe_nombre }}</div>
                <div class="linea">RECIBIDO POR</div>
            </td>
        </tr>
    </table>

    <div class="pie">Impreso el {{ $impreso }}</div>
</body>
</html>
