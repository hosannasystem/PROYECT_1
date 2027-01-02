@php
    $hora = fn ($h) => $h ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], \Illuminate\Support\Carbon::parse($h)->format('h:i a')) : '—';
    $total = array_sum(array_column($habitaciones, 'cantidad'));
    $personas = $p->personas->count();
    $hayConf = array_filter($conf) !== [];
    $nombreDia = ['DOMINGO', 'LUNES', 'MARTES', 'MIÉRCOLES', 'JUEVES', 'VIERNES', 'SÁBADO'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Pedido de hospedaje {{ $p->numero }}</title>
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
                <div style="font-weight: bold; color: #002060;">PEDIDO DE HOSPEDAJE</div>
                <div style="font-size: 13px; font-weight: bold;">N.º {{ $p->numero }}</div>
            </div>
        </td>
    </tr>
</table>
<table class="datos" style="margin-top: 8px;">
    <tr><td class="r">PROVEEDOR</td><td colspan="3">{{ $p->proveedor->razon_social }}</td><td class="r">FECHA</td><td>{{ $creado->format('d/m/Y') }}</td></tr>
    <tr><td class="r">RUC</td><td>{{ $p->proveedor->ruc }}</td><td class="r">CÓDIGO</td><td>{{ $p->proveedor->codigo ? 'PR'.$p->proveedor->codigo : '—' }}</td><td class="r">REF. DE REQUERIMIENTO</td><td>{{ $p->requerimiento?->numero ?? '—' }}</td></tr>
    <tr><td class="r">PROYECTO</td><td colspan="3">{{ $p->proyecto->codigo }} — {{ $p->proyecto->nombre }}</td><td class="r">FASE</td><td>{{ $p->fase->codigo }} — {{ $p->fase->nombre }}</td></tr>
    <tr><td class="r">PERIODO</td><td>SEMANA {{ $p->semana }}</td><td class="r">MES</td><td>{{ $p->mes }} {{ $p->desde->year }}</td><td class="r">DESDE — HASTA</td><td>{{ $p->desde->format('d/m/Y') }} — {{ $p->hasta->format('d/m/Y') }} ({{ $p->noches }} {{ $p->noches === 1 ? 'NOCHE' : 'NOCHES' }})</td></tr>
</table>
<table class="t" style="margin-top: 8px;">
    <thead>
        <tr><th rowspan="2" style="width: 4%;">ÍTEM</th><th rowspan="2">DESCRIPCIÓN</th><th rowspan="2" style="width: 8%;">UNIDAD</th><th rowspan="2" style="width: 8%;">CANTIDAD</th><th rowspan="2" style="width: 15%;">TIPO DE HABITACIÓN</th><th rowspan="2" style="width: 7%;">NOCHES</th><th rowspan="2" style="width: 11%;">CONFORMIDAD</th><th colspan="2">HORARIO</th><th rowspan="2" style="width: 9%;">VALORIZAR</th><th rowspan="2" style="width: 5%;">FASE</th></tr>
        <tr><th style="width: 9%;">SALIDA</th><th style="width: 9%;">ENTRADA</th></tr>
    </thead>
    <tbody>
    @foreach ($habitaciones as $h)
        <tr><td class="c">{{ $loop->iteration }}</td><td>HABITACIONES</td><td class="c">UNIDAD</td><td class="c"><b>{{ $h['cantidad'] }}</b></td><td class="c">{{ $h['nombre'] }}</td><td class="c">{{ $p->noches }}</td><td class="c">@if ($conf[$h['tipo']])<b>{{ $conf[$h['tipo']]['conformes'] }}</b> DE {{ $h['cantidad'] * $p->noches }} NOCHES @endif</td><td class="c">{{ $hora($p->hora_salida) }}</td><td class="c">{{ $hora($p->hora_entrada) }}</td><td class="c">{{ $conf[$h['tipo']]['valorizar'] ?? '' }}</td><td class="c">{{ $p->fase->codigo }}</td></tr>
    @endforeach
        <tr class="total"><td colspan="3" class="c">TOTAL</td><td class="c">{{ $total }}</td><td colspan="7">{{ $total * $p->noches }} NOCHES DE HABITACIÓN ({{ $total }} × {{ $p->noches }})@if ($hayConf) — CONFORMES: {{ array_sum(array_column(array_filter($conf), 'conformes')) }} — POR VALORIZAR: {{ array_sum(array_column(array_filter($conf), 'por_valorizar')) }}@endif</td></tr>
    </tbody>
</table>
@if ($p->condiciones)
<h2>CONDICIONES</h2>
<div>{!! nl2br(e($p->condiciones)) !!}</div>
@endif
@if ($personas)
<h2>PERSONAL QUE SE HOSPEDA ({{ $personas }})</h2>
<table class="t" style="width: 70%;">
    <thead><tr><th style="width: 6%;">N.º</th><th>NOMBRE</th><th style="width: 18%;">DNI</th><th style="width: 24%;">TIPO DE HABITACIÓN</th>@if ($cuartos->isNotEmpty())<th style="width: 16%;">N.º DE HABITACIÓN</th>@endif</tr></thead>
    <tbody>
    @php $n = 0; @endphp
    @foreach ($habitaciones as $h)
        @foreach ($h['personas'] as $x)
            <tr><td class="c">{{ ++$n }}</td><td>{{ $x['nombre'] }}</td><td class="c">{{ $x['dni'] ?? '—' }}</td><td class="c">{{ $h['nombre'] }}</td>@if ($cuartos->isNotEmpty())<td class="c"><b>{{ $cuartos[$x['cuarto_id']] ?? '—' }}</b></td>@endif</tr>
        @endforeach
    @endforeach
    </tbody>
</table>
@endif
@if ($hayConf)
<h2>CONFORMIDAD POR NOCHE</h2>
<table class="t">
    <thead><tr><th style="width: 11%;">NOCHE DEL</th><th style="width: 11%;">DÍA</th><th style="width: 15%;">TIPO DE HABITACIÓN</th><th style="width: 9%;">PEDIDAS</th><th style="width: 10%;">CONFORMES</th><th style="width: 10%;">VALORIZAR</th><th>COMENTARIO</th></tr></thead>
    <tbody>
    @foreach ($filas as $f)
        <tr><td class="c">{{ \Illuminate\Support\Carbon::parse($f['fecha'])->format('d/m/Y') }}</td><td>{{ $nombreDia[\Illuminate\Support\Carbon::parse($f['fecha'])->dayOfWeek] }}</td><td class="c">{{ $f['tipo_nombre'] }}</td><td class="c">{{ $f['cantidad'] }}</td><td class="c"><b>{{ $f['conforme'] }}</b></td><td class="c">{{ $f['conforme'] === null ? '' : ($f['valorizar'] ? 'SI' : 'NO') }}</td><td>{{ $f['comentario'] }}</td></tr>
    @endforeach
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
