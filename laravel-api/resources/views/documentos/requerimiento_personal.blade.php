<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Requerimiento de personal {{ $r->numero }}</title>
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
                <h1>REQUERIMIENTO DE PERSONAL</h1>
                <div class="numero">{{ $r->numero }}</div>
                <div class="fecha">FECHA &nbsp; {{ $r->fecha->format('d/m/Y') }}</div>
                <div class="estado">Estado: {{ $r->estado_texto }}</div>
            </td>
        </tr>
    </table>

    <table class="bloque">
        <tr>
            <td style="padding-right: 14px;">
                <div class="gris">SOLICITANTE</div>
                <div class="valor">{{ $r->solicitante_nombre }}</div>
                <div class="gris">ÁREA</div>
                <div class="valor">{{ mb_strtoupper($r->area_nombre) }}</div>
            </td>
            <td>
                <div class="gris">PROYECTO</div>
                <div class="valor">{{ $r->proyecto ? $r->proyecto->codigo.' — '.$r->proyecto->nombre : 'CORPORATIVO (OFICINA CENTRAL)' }}</div>
                <div class="gris">TOTAL DE PERSONAS</div>
                <div class="valor">{{ $r->items->sum('cantidad') }}</div>
            </td>
        </tr>
    </table>

    <table class="detalle">
        <thead>
            <tr>
                <th style="width: 5%;" class="cen">ÍTEM</th>
                <th style="width: 18%;">DESCRIPCIÓN</th>
                <th style="width: 8%;" class="der">CANTIDAD</th>
                <th style="width: 10%;">TIEMPO PROYECTADO</th>
                <th style="width: 11%;">EXPERIENCIA</th>
                <th style="width: 11%;">RÉGIMEN</th>
                <th style="width: 18%;">OBSERVACIÓN</th>
                <th style="width: 9%;">FASE</th>
                <th style="width: 10%;" class="cen">INICIO DE ACTIVIDADES</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($r->items as $i)
                <tr>
                    <td class="cen">{{ $i->item }}</td>
                    <td>{{ $i->cargo }}</td>
                    <td class="der">{{ $i->cantidad }}</td>
                    <td>{{ $i->tiempo_texto }}</td>
                    <td>{{ $i->experiencia_texto }}</td>
                    <td>{{ $i->regimen_texto }}</td>
                    <td>{{ $i->observacion }}</td>
                    <td>{{ $i->fase ? $i->fase->codigo.' '.$i->fase->nombre : '' }}</td>
                    <td class="cen">{{ $i->fecha_inicio->format('d/m/Y') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="firmas">
        <tr>
            <td>
                <div class="firma-tit">SOLICITADO POR</div>
                <table class="firma">
                    <tr><td>{{ $r->solicitante_nombre }}</td><td class="hora">{{ $solicitado?->format('d/m/Y') }}</td></tr>
                    <tr><td>{{ mb_strtoupper($r->area_nombre) }}</td><td class="hora">{{ $solicitado?->format('h:i a') }}</td></tr>
                </table>
            </td>
            <td>
                <div class="firma-tit">{{ $r->estado === 'rechazado' ? 'RECHAZADO POR' : 'APROBADO POR' }}</div>
                @if ($decidido)
                    <table class="firma">
                        <tr><td>{{ $r->decidido_nombre }}</td><td class="hora">{{ $decidido->format('d/m/Y') }}</td></tr>
                        <tr><td>{{ mb_strtoupper($r->decidido_cargo) }}@if ($r->en_reemplazo) (EN REEMPLAZO DEL GERENTE GENERAL)@endif</td><td class="hora">{{ $decidido->format('h:i a') }}</td></tr>
                        @if ($r->estado === 'rechazado')<tr><td colspan="2" class="rojo">MOTIVO: {{ $r->motivo }}</td></tr>@endif
                    </table>
                @else
                    <table class="firma"><tr><td>{{ $r->estado === 'anulado' ? '—' : 'PENDIENTE: GERENTE GENERAL' }}</td></tr></table>
                @endif
            </td>
        </tr>
    </table>

    @if ($r->estado === 'anulado')
        <div class="pie rojo">ANULADO el {{ $anulado?->format('d/m/Y h:i a') }}. Motivo: {{ $r->motivo }}</div>
    @endif
    <div class="pie">Impreso el {{ $impreso }}</div>
</body>
</html>
