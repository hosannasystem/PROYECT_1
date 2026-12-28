<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Requerimiento {{ $req->numero }}</title>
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
        table.detalle th { background: #a6a6a6; color: #fff; font-weight: bold; padding: 3px; border: 0.5px solid #8c8c8c; text-align: left; font-size: 7.5px; }
        table.detalle td { padding: 3px; border: 0.5px solid #d1d5db; vertical-align: top; word-wrap: break-word; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .der { text-align: right; }
        .cen { text-align: center; }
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
                <h1>REQUERIMIENTO</h1>
                <div class="numero">{{ $partes[0] }}<span>{{ $partes[1] }}</span><span>{{ $partes[2] }}</span></div>
                <div class="fecha">FECHA &nbsp; {{ $req->fecha->format('d/m/Y') }}</div>
                @if ($proveedor)
                    <div class="estado">Proveedor: {{ $proveedor->razon_social }} · RUC {{ $proveedor->ruc }}</div>
                @else
                    <div class="estado">Estado: {{ $estado }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="bloque">
        <tr>
            <td style="padding-right: 14px;">
                <div class="gris">SOLICITANTE</div>
                <div class="valor">{{ $req->solicitante_nombre }}</div>
                @if ($req->digitado_por_nombre)
                    <div style="font-size: 8px; color: #555;">Digitado por: {{ $req->digitado_por_nombre }}</div>
                @endif
                <div class="gris">ÁREA</div>
                <div class="valor">{{ mb_strtoupper($req->area_nombre) }}</div>
                <div class="gris">CÓDIGO</div>
                <div class="valor normal">{{ str_pad((string) $req->codigo_area, 4, '0', STR_PAD_LEFT) }}</div>
            </td>
            <td>
                <div class="gris">REQUERIMIENTO</div>
                <div class="valor normal">{{ $req->proyecto_id ? 'PROYECTO' : 'CORPORATIVO' }}</div>
                @if ($req->proyecto)
                    <div class="gris">PROYECTO</div>
                    <div class="valor normal">{{ $req->proyecto->codigo }} — {{ $req->proyecto->nombre }}</div>
                @endif
                <div class="gris">TIPO</div>
                <div class="valor normal">{{ $req->tipoRequerimiento?->nombre }}</div>
            </td>
        </tr>
    </table>

    <table class="detalle">
        <thead>
            <tr>
                <th style="width: 6%;" class="cen">ÍTEM</th>
                <th style="width: {{ $atender === null ? 28 : 26 }}%;">DESCRIPCIÓN</th>
                <th style="width: 12%;">UNIDAD DE MEDIDA</th>
                <th style="width: 10%;" class="der">CANTIDAD</th>
                <th style="width: {{ $atender === null ? 21 : 11 }}%;">CENTRO DE COSTO</th>
                <th style="width: {{ $atender === null ? 16 : 21 }}%;">OBSERVACIONES</th>
                <th style="width: 7%;" class="cen">FASE</th>
                @if ($atender !== null)
                    <th style="width: 7%; background: #00b0f0; color: #000;" class="cen">ATENDER</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($req->items as $item)
                <tr>
                    <td class="cen">{{ $item->item }}</td>
                    <td>{{ $item->descripcion }}</td>
                    <td>{{ $item->unidadMedida?->nombre }}</td>
                    <td class="der">{{ rtrim(rtrim($item->cantidad, '0'), '.') }}</td>
                    <td>
                        @if ($item->centro_costo)<div>{{ $item->centro_costo }}</div>@endif
                        @if (! $proveedor && $item->partida)
                            <div>Partida {{ $item->partida->item }} {{ $item->partida->descripcion }}@if ($item->insumo && mb_strtoupper($item->insumo) !== $item->descripcion) · {{ $item->insumo }}@endif
@if (! $req->proyecto_id && $item->partida->presupuesto?->proyecto) · {{ $item->partida->presupuesto->proyecto->codigo }}@endif</div>
                        @endif
                        @if (! $proveedor && $item->gasto)
                            <div>Gasto general {{ $item->gasto->item }} {{ $item->gasto->descripcion }}@if ($item->gasto->presupuesto?->proyecto) · {{ $item->gasto->presupuesto->proyecto->codigo }}@endif</div>
                        @endif
                    </td>
                    <td>{{ $item->observaciones }}</td>
                    <td class="cen">{{ $item->fase?->codigo }}</td>
                    @if ($atender !== null)
                        <td class="cen" style="font-weight: bold;">{{ ($atender[$item->id] ?? null) === 'atendido' ? 'OK' : '' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="firmas">
        <tr>
            <td>
                <div class="firma-tit">SOLICITADO POR</div>
                <table class="firma">
                    <tr><td>{{ $req->solicitante_nombre }}</td><td class="hora">{{ $solicitado?->format('d/m/Y') }}</td></tr>
                    <tr><td>{{ mb_strtoupper($req->area_nombre) }}</td><td class="hora">{{ $solicitado?->format('h:i a') }}</td></tr>
                </table>
            </td>
            <td>
                @foreach ($firmas as $f)
                    @php($a = $f['a'])
                    <div class="firma-tit">
                        {{ $a->estado === 'rechazado' ? 'RECHAZADO POR' : 'APROBADO POR' }}
                        @if (count($firmas) > 1)<span style="font-weight: normal; color: #6b7280;">(nivel {{ $a->nivel }})</span>@endif
                    </div>
                    @if ($a->estado === 'pendiente')
                        <table class="firma"><tr><td>PENDIENTE: {{ mb_strtoupper($a->area?->nombre) }}</td></tr></table>
                    @else
                        <table class="firma">
                            <tr><td>{{ $a->nombre }}</td><td class="hora">{{ $f['cuando']?->format('d/m/Y') }}</td></tr>
                            <tr><td>{{ mb_strtoupper($a->cargo) }}@if ($a->en_reemplazo) (EN REEMPLAZO DE {{ mb_strtoupper($a->area?->nombre) }})@endif</td><td class="hora">{{ $f['cuando']?->format('h:i a') }}</td></tr>
                            @if ($a->motivo)<tr><td colspan="2" class="rojo">MOTIVO: {{ $a->motivo }}</td></tr>@endif
                        </table>
                    @endif
                @endforeach
            </td>
        </tr>
    </table>

    @if ($req->estado === 'anulado')
        <div class="pie rojo">ANULADO el {{ $req->anulado_en?->copy()->setTimezone('America/Lima')->format('d/m/Y h:i a') }}. Motivo: {{ $req->motivo_anulacion }}</div>
    @endif
    <div class="pie">Impreso el {{ $impreso }}</div>
</body>
</html>
