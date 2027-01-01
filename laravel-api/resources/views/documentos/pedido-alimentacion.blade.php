@php
    use Illuminate\Support\Carbon;
    $nombreDia = ['DOMINGO', 'LUNES', 'MARTES', 'MIÉRCOLES', 'JUEVES', 'VIERNES', 'SÁBADO'];
    $obs = ['desayuno' => $p->obs_desayuno, 'almuerzo' => $p->obs_almuerzo, 'cena' => $p->obs_cena];
    $hayConf = array_filter($conf) !== [];
    $pedidas = array_filter($comidas, fn ($c) => $totales[$c] > 0 || $obs[$c], ARRAY_FILTER_USE_KEY);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Pedido de alimentación {{ $p->numero }}</title>
<style>
    @page { margin: 22px 26px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #111; }
    table { width: 100%; border-collapse: collapse; }
    .cab td { vertical-align: middle; padding: 0 4px; }
    .datos td { border: 1px solid #94a3b8; padding: 3px 5px; }
    .datos .r { background: #e8edf5; font-weight: bold; width: 11%; }
    .t th { background: #002060; color: #fff; border: 1px solid #002060; padding: 4px; text-align: center; }
    .t td { border: 1px solid #94a3b8; padding: 4px; }
    .c { text-align: center; }
    .total td { background: #ffff00; font-weight: bold; }
    h2 { font-size: 9px; color: #002060; margin: 10px 0 3px; }
    tr { page-break-inside: avoid; }
</style>
</head>
<body>
@if ($p->anulado_en)
    <div style="border: 2px solid #b91c1c; color: #b91c1c; text-align: center; font-size: 12px; font-weight: bold; padding: 4px; margin-bottom: 6px;">ANULADO — {{ $p->anulado_motivo }}</div>
@endif
<table class="cab">
    <tr>
        <td style="width: 18%;">@if ($logo)<img src="{{ $logo }}" style="max-height: 50px; max-width: 130px;" alt="">@endif</td>
        <td class="c">
            <div style="font-size: 11px; font-weight: bold;">{{ $empresa->razon_social }}</div>
            <div>RUC: {{ $empresa->ruc }}</div>
            <div>{{ $empresa->direccion }}</div>
            <div>{{ collect([$empresa->correo, $empresa->telefono])->filter()->implode('  ·  ') }}</div>
        </td>
        <td style="width: 24%;">
            <div style="border: 1.5px solid #002060; text-align: center; padding: 6px;">
                <div style="font-weight: bold; color: #002060;">PEDIDO DE ALIMENTACIÓN</div>
                <div style="font-size: 13px; font-weight: bold;">N.º {{ $p->numero }}</div>
            </div>
        </td>
    </tr>
</table>
<table class="datos" style="margin-top: 8px;">
    <tr><td class="r">PROVEEDOR</td><td colspan="3">{{ $p->proveedor->razon_social }}</td><td class="r">FECHA</td><td>{{ $creado->format('d/m/Y') }}</td></tr>
    <tr><td class="r">RUC</td><td>{{ $p->proveedor->ruc }}</td><td class="r">CÓDIGO</td><td>{{ $p->proveedor->codigo ? 'PR'.$p->proveedor->codigo : '—' }}</td><td class="r">REF. DE REQUERIMIENTO</td><td>{{ $p->requerimiento?->numero ?? '—' }}</td></tr>
    <tr><td class="r">PROYECTO</td><td colspan="3">{{ $p->proyecto->codigo }} — {{ $p->proyecto->nombre }}</td><td class="r">FASE</td><td>{{ $p->fase->codigo }} — {{ $p->fase->nombre }}</td></tr>
    <tr><td class="r">PERIODO</td><td>SEMANA {{ $p->semana }}</td><td class="r">MES</td><td>{{ $p->mes }} {{ $p->desde->year }}</td><td class="r">DESDE — HASTA</td><td>{{ $p->desde->format('d/m/Y') }} — {{ $p->hasta->format('d/m/Y') }}</td></tr>
</table>
<table class="t" style="margin-top: 8px;">
    <thead><tr><th style="width: 4%;">ÍTEM</th><th style="width: 13%;">DESCRIPCIÓN</th><th style="width: 8%;">UNIDAD</th><th style="width: 8%;">CANTIDAD</th><th>OBSERVACIÓN</th><th style="width: 10%;">CONFORMIDAD</th><th style="width: 20%;">COMENTARIO</th><th style="width: 9%;">VALORIZAR</th><th style="width: 5%;">FASE</th></tr></thead>
    <tbody>
    @foreach ($pedidas as $c => $texto)
        <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $texto }}</td><td class="c">PLATOS</td><td class="c"><b>{{ $totales[$c] }}</b></td><td>{{ $obs[$c] }}</td><td class="c"><b>{{ $conf[$c]['conformes'] ?? '' }}</b></td><td>{{ $conf[$c]['comentario'] ?? '' }}</td><td class="c">{{ $conf[$c]['valorizar'] ?? '' }}</td><td class="c">{{ $p->fase->codigo }}</td></tr>
    @endforeach
        <tr class="total"><td colspan="3" class="c">TOTAL</td><td class="c">{{ array_sum($totales) }}</td><td></td>@if ($hayConf)<td class="c">{{ array_sum(array_column(array_filter($conf), 'conformes')) }}</td><td colspan="3">PLATOS POR VALORIZAR: {{ array_sum(array_column(array_filter($conf), 'por_valorizar')) }}</td>@else<td colspan="4"></td>@endif</tr>
    </tbody>
</table>
<h2>PLATOS POR DÍA</h2>
@if ($hayConf)
<table class="t">
    <thead>
        <tr><th rowspan="2">FECHA</th><th rowspan="2">DÍA</th>@foreach ($comidas as $texto)<th colspan="3">{{ $texto }}</th>@endforeach</tr>
        <tr>@foreach ($comidas as $texto)<th style="width: 8.5%;">PEDIDO</th><th style="width: 9%;">CONFORME</th><th style="width: 9%;">VALORIZAR</th>@endforeach</tr>
    </thead>
    <tbody>
    @foreach ($dias as $d)
        <tr><td class="c">{{ Carbon::parse($d['fecha'])->format('d/m/Y') }}</td><td>{{ $nombreDia[Carbon::parse($d['fecha'])->dayOfWeek] }}</td>
        @foreach ($comidas as $c => $texto)
            @php $x = $celdas["{$d['fecha']}|$c"] ?? null; @endphp
            <td class="c">{{ $x?->cantidad ?? '—' }}</td><td class="c">{{ $x ? $x->conforme ?? '' : '—' }}</td><td class="c">{{ $x ? ($x->conforme === null ? '' : ($x->valorizar ? 'SI' : 'NO')) : '—' }}</td>
        @endforeach
        </tr>
    @endforeach
        <tr class="total"><td colspan="2" class="c">TOTAL</td>@foreach ($comidas as $c => $texto)<td class="c">{{ $totales[$c] }}</td><td class="c">{{ $conf[$c]['conformes'] ?? '' }}</td><td class="c">{{ $conf[$c]['por_valorizar'] ?? '' }}</td>@endforeach</tr>
    </tbody>
</table>
@else
<table class="t" style="width: 60%;">
    <thead><tr><th>FECHA</th><th>DÍA</th>@foreach ($comidas as $texto)<th style="width: 18%;">{{ $texto }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($dias as $d)
        <tr><td class="c">{{ Carbon::parse($d['fecha'])->format('d/m/Y') }}</td><td>{{ $nombreDia[Carbon::parse($d['fecha'])->dayOfWeek] }}</td>@foreach ($comidas as $c => $texto)<td class="c">{{ $d[$c] ?: '—' }}</td>@endforeach</tr>
    @endforeach
        <tr class="total"><td colspan="2" class="c">TOTAL</td>@foreach ($comidas as $c => $texto)<td class="c">{{ $totales[$c] }}</td>@endforeach</tr>
    </tbody>
</table>
@endif
<table class="datos" style="margin-top: 12px; width: 60%; page-break-inside: avoid;">
    <tr><td class="r" style="width: 24%;">SOLICITADO POR</td><td>{{ $p->solicitante_nombre }}</td></tr>
    <tr><td class="r">ÁREA</td><td>{{ $p->area_nombre }}</td></tr>
    <tr><td class="r">FECHA Y HORA</td><td>{{ $creado->format('d/m/Y H:i') }}</td></tr>
    @if ($p->actualizado_nombre)<tr><td class="r">MODIFICADO POR</td><td>{{ $p->actualizado_nombre }} — {{ $p->updated_at->copy()->setTimezone(\App\Models\Requerimiento::ZONA)->format('d/m/Y H:i') }}</td></tr>@endif
</table>
</body>
</html>
