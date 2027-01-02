<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $o['titulo'] }} {{ $o['numero'] }}</title>
    <style>
        @page { margin: 26px 28px 40px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #111827; }
        table { border-collapse: collapse; }
        .azul { color: #002060; }
        .cab { width: 100%; }
        .cab td { vertical-align: top; }
        .logo img { max-width: 110px; max-height: 70px; }
        .iniciales { width: 80px; height: 40px; padding-top: 18px; text-align: center; background: #002060; color: #fff; font-size: 18px; font-weight: bold; }
        .empresa td { padding: 1px 0; }
        .empresa td.et { font-weight: bold; width: 82px; }
        .titulo { text-align: center; color: #002060; padding-top: 14px; }
        .titulo .t1 { font-size: 18px; font-weight: bold; letter-spacing: 0.5px; }
        .titulo .t2 { font-size: 15px; font-weight: bold; margin-top: 4px; }
        .titulo .t3 { font-size: 11px; font-weight: bold; margin-top: 4px; }
        .anulada { margin-top: 6px; color: #b91c1c; font-weight: bold; font-size: 11px; }
        .linea { border-top: 0.6px solid #d1d5db; margin-top: 8px; }
        .bloque { width: 100%; margin-top: 6px; }
        .bloque td { vertical-align: top; width: 50%; }
        .sub { font-weight: bold; margin-top: 5px; }
        .barra { background: #808080; color: #fff; font-weight: bold; padding: 2px 5px; }
        .centro { text-align: center; }
        table.detalle { width: 100%; margin-top: 12px; table-layout: fixed; border-top: 1.6px solid #002060; }
        table.detalle th { padding: 4px 3px; text-align: left; font-weight: bold; border-bottom: 0.6px solid #9ca3af; }
        table.detalle td { padding: 3px; border-bottom: 0.4px solid #e5e7eb; vertical-align: top; word-wrap: break-word; }
        table.detalle th.der, table.detalle td.der { text-align: right; }
        table.detalle th.cen, table.detalle td.cen { text-align: center; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .der { text-align: right; }
        .cen { text-align: center; }
        .totales { width: 100%; margin-top: 6px; page-break-inside: avoid; }
        .totales td { vertical-align: bottom; }
        .tot td { padding: 1px 0 1px 14px; }
        .tot .final td { border-top: 0.6px solid #9ca3af; font-weight: bold; }
        .letras { font-weight: bold; color: #002060; }
        .nota { color: #6b7280; margin-top: 2px; }
        .firmas { width: 100%; margin-top: 18px; border-top: 1.6px solid #002060; page-break-inside: avoid; }
        .firmas td { vertical-align: top; text-align: center; padding-top: 6px; width: 33%; }
        .firma-nombre { color: #002060; font-weight: bold; margin-top: 2px; }
        .pendiente { color: #b45309; margin-top: 2px; }
        .terminos { margin-top: 14px; border-top: 0.6px solid #9ca3af; padding-top: 4px; page-break-inside: avoid; }
        .terminos div { margin-top: 2px; }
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
                    <div class="iniciales">{{ mb_strtoupper(mb_substr($o['empresa']['razon_social'] ?? '', 0, 2)) }}</div>
                @endif
                <table class="empresa" style="margin-top: 6px;">
                    <tr><td class="et">RAZÓN SOCIAL:</td><td><b>{{ $o['empresa']['razon_social'] ?? '' }}</b></td></tr>
                    <tr><td class="et">RUC:</td><td>{{ $o['empresa']['ruc'] ?? '' }}</td></tr>
                    <tr><td class="et">DIRECCIÓN:</td><td>{{ $o['empresa']['direccion'] ?? '' }}</td></tr>
                    <tr><td class="et">CORREO:</td><td>{{ $o['empresa']['correo'] ?? '' }}</td></tr>
                    <tr><td class="et">TELÉFONO:</td><td>{{ $o['empresa']['telefono'] ?? '' }}</td></tr>
                </table>
            </td>
            <td class="titulo">
                <div class="t1">{{ $o['titulo'] }}</div>
                <div class="t2">{{ $o['numero'] }}</div>
                <div class="t3">FECHA {{ $fecha }}</div>
                @if ($o['estado'] === 'anulada')
                    <div class="anulada">ANULADA</div>
                @elseif (! in_array($o['estado'], ['aprobada', 'enviada'], true))
                    <div class="anulada" style="color: #b45309;">{{ mb_strtoupper($o['estado_texto']) }} (SIN VALIDEZ)</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="linea"></div>
    <table class="bloque">
        <tr>
            <td style="padding-right: 16px;">
                <div class="sub">RAZÓN SOCIAL DE PROVEEDOR</div>
                <div>{{ $o['proveedor']['razon_social'] ?? '' }}</div>
                <div class="sub">RUC</div>
                <div>{{ $o['proveedor']['ruc'] ?? '' }}</div>
                <div class="sub">DIRECCIÓN</div>
                <div>{{ $o['proveedor']['direccion'] ?? '' }}</div>
                <div class="sub">CELULAR</div>
                <div>{{ $o['proveedor']['celular'] ?? '' }}</div>
                <div class="sub">CORREO</div>
                <div>{{ $o['proveedor']['correo'] ?? '' }}</div>
                <div class="sub">CÓDIGO DE PROVEEDOR</div>
                <div>{{ $o['proveedor']['codigo'] ?? '' }}</div>
                <div class="sub">MONEDA</div>
                <div>{{ $o['moneda']['codigo'] ?? '' }}</div>
            </td>
            <td>
                <div class="barra">{{ $o['proyecto'] ? 'NOMBRE DEL PROYECTO' : 'REQUERIMIENTO CORPORATIVO' }}</div>
                <div class="centro" style="font-weight: bold; margin-top: 2px;">{{ $o['proyecto']['nombre'] ?? ($o['requerimiento']['area'] ?? '') }}</div>
                @if ($o['valorizacion'])
                    <div class="sub">VALORIZACIÓN DE {{ ['alimentacion' => 'ALIMENTACIÓN', 'hospedaje' => 'HOSPEDAJE'][$o['valorizacion']['de']] ?? 'EQUIPOS' }}</div>
                    <div>N° {{ str_pad($o['valorizacion']['numero'], 2, '0', STR_PAD_LEFT) }} · del {{ date('d/m/Y', strtotime($o['valorizacion']['desde'])) }} al {{ date('d/m/Y', strtotime($o['valorizacion']['hasta'])) }}</div>
                    @if ($o['valorizacion']['de'] !== 'hospedaje')
                        <div class="sub">{{ $o['valorizacion']['de'] === 'alimentacion' ? 'MES' : 'CONTRATO DE ALQUILER' }}</div>
                        <div>{{ $o['valorizacion']['mes'] ?? $o['valorizacion']['contrato'] }}</div>
                    @endif
                @else
                    <div class="sub">NÚMERO DE REQUERIMIENTO</div>
                    <div>{{ $o['requerimiento']['numero'] ?? '' }}</div>
                @endif
                @if ($o['recepcion'])
                    <div class="sub">GUÍA DE REMISIÓN RECIBIDA</div>
                    <div>{{ $o['recepcion']['guia'] }}</div>
                @endif
                <div class="sub">CONDICIÓN DE PAGO</div>
                <div>{{ $o['condicion_pago'] }}</div>
                @if ($o['proyecto'])
                    <div class="sub">NÚMERO DE CONTRATO</div>
                    <div>{{ $o['proyecto']['numero_contrato'] ?: '—' }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="detalle">
        <thead>
            <tr>
                <th style="width: 7%;" class="cen">ÍTEM</th>
                <th style="width: 41%;">DESCRIPCIÓN</th>
                <th style="width: 13%;" class="cen">U.M</th>
                <th style="width: 12%;" class="der">CANTIDAD</th>
                <th style="width: 13%;" class="der">PRECIO</th>
                <th style="width: 14%;" class="der">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($o['items'] as $i)
                <tr>
                    <td class="cen">{{ $i['item'] }}</td>
                    <td>{{ $i['descripcion'] }}</td>
                    <td class="cen">{{ $i['unidad'] }}</td>
                    <td class="der">{{ $cantidad($i['cantidad']) }}</td>
                    <td class="der">{{ $precio($i['precio']) }}</td>
                    <td class="der">{{ $dinero($i['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totales">
        <tr>
            <td style="width: 58%;">
                <div class="letras">{{ $o['total_letras'] }}</div>
                <div class="nota">Los precios {{ $o['incluye_igv'] ? 'incluyen' : 'no incluyen' }} IGV.</div>
            </td>
            <td>
                <table class="tot" style="margin-left: auto;">
                    @foreach ($o['ajustes'] as $a)
                        <tr><td>{{ $a['concepto'] }}</td><td class="der">{{ $a['monto'] < 0 ? '-' : '' }}{{ $simbolo }} {{ $dinero(abs($a['monto'])) }}</td></tr>
                    @endforeach
                    <tr><td><b>SUBTOTAL</b></td><td class="der">{{ $simbolo }} {{ $dinero($o['subtotal']) }}</td></tr>
                    <tr><td><b>IGV ({{ $o['igv_pct'] + 0 }}%)</b></td><td class="der">{{ $simbolo }} {{ $dinero($o['igv']) }}</td></tr>
                    <tr class="final"><td>TOTAL A FACTURAR</td><td class="der">{{ $simbolo }} {{ $dinero($o['total']) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="firmas">
        <tr>
            <td>
                <b>ELABORADO POR:</b>
                <div class="firma-nombre">{{ $o['elaborado']['nombre'] }}</div>
                <div class="azul">{{ $o['elaborado']['cargo'] }}</div>
                <div>{{ $o['elaborado']['fecha'] }} {{ $o['elaborado']['hora'] }}</div>
            </td>
            @foreach ($firmas as $f)
                <td>
                    <b>APROBADO POR</b>
                    @if ($f['firma'])
                        <div class="firma-nombre">{{ $f['firma']['nombre'] }}</div>
                        <div class="azul">{{ $f['firma']['cargo'] }}</div>
                        <div>{{ $f['firma']['fecha'] }} {{ $f['firma']['hora'] }}</div>
                    @else
                        <div class="pendiente">{{ $f['pendiente'] }}: pendiente</div>
                    @endif
                </td>
            @endforeach
            @for ($k = count($firmas); $k < 2; $k++)
                <td></td>
            @endfor
        </tr>
    </table>

    <div class="terminos">
        <b>TÉRMINOS Y CONDICIONES</b>
        @forelse ($o['terminos'] as $k => $t)
            <div>{{ $k + 1 }}. {{ $t }}</div>
        @empty
            <div style="color: #9ca3af;">Sin términos para este tipo de orden.</div>
        @endforelse
    </div>

    @if ($o['estado'] === 'anulada')
        <div class="pie" style="color: #b91c1c;">Orden anulada. Motivo: {{ $o['motivo_anulacion'] }}</div>
    @endif
    <div class="pie">Impreso el {{ $impreso }}</div>
</body>
</html>
