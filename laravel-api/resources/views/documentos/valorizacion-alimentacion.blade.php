@php
    use App\Models\Requerimiento;
    use App\Models\ValorizacionAlimentacion;
    use Illuminate\Support\Carbon;
    $n = fn ($x) => number_format((float) $x, 2);
    $hora = fn ($x) => $x?->copy()->setTimezone(Requerimiento::ZONA)->format('d/m/Y H:i');
    $vigente = $v->estado === 'aprobada';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Valorización de alimentación {{ $v->numero_texto }}</title>
<style>
    @page { margin: 22px 26px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #111; }
    table { width: 100%; border-collapse: collapse; }
    .cab td { vertical-align: middle; padding: 0 4px; }
    .datos td { border: 1px solid #94a3b8; padding: 3px 5px; }
    .datos .r { background: #e8edf5; font-weight: bold; width: 15%; }
    .t th { background: #002060; color: #fff; border: 1px solid #002060; padding: 4px; text-align: center; }
    .t td { border: 1px solid #94a3b8; padding: 3px 4px; }
    .c { text-align: center; } .d { text-align: right; }
    .total td { background: #ffff00; font-weight: bold; }
    h2 { font-size: 9px; color: #002060; margin: 10px 0 3px; }
    tr { page-break-inside: avoid; }
</style>
</head>
<body>
@unless ($vigente)
    <div style="border: 2px solid #b91c1c; color: #b91c1c; text-align: center; font-size: 11px; font-weight: bold; padding: 4px; margin-bottom: 6px;">{{ mb_strtoupper(ValorizacionAlimentacion::ESTADOS[$v->estado]) }}@if ($v->motivo) — {{ $v->motivo }}@endif</div>
@endunless
<table class="cab">
    <tr>
        <td style="width: 20%;">@if ($logo)<img src="{{ $logo }}" style="max-height: 50px; max-width: 120px;" alt="">@endif</td>
        <td class="c"><div style="font-size: 11px; font-weight: bold;">{{ $empresa->razon_social }}</div><div>RUC: {{ $empresa->ruc }}</div><div>{{ $empresa->direccion }}</div></td>
        <td style="width: 32%;"><div style="border: 1.5px solid #002060; text-align: center; padding: 6px;"><div style="font-weight: bold; color: #002060;">VALORIZACIÓN DE ALIMENTACIÓN</div><div style="font-size: 13px; font-weight: bold;">N.º {{ $v->numero_texto }}</div></div></td>
    </tr>
</table>
<table class="datos" style="margin-top: 8px;">
    <tr><td class="r">PROVEEDOR</td><td>{{ $h['proveedor'] }}</td><td class="r">RUC</td><td>{{ $h['ruc'] }}</td></tr>
    <tr><td class="r">PROYECTO</td><td colspan="3">{{ $v->proyecto->codigo }} — {{ $v->proyecto->nombre }}</td></tr>
    <tr><td class="r">MES</td><td>{{ $v->mes_texto }}</td><td class="r">PERIODO</td><td>{{ $v->desde->format('d/m/Y') }} — {{ $v->hasta->format('d/m/Y') }}</td></tr>
</table>
<h2>RESUMEN</h2>
<table class="t">
    <thead><tr><th style="width: 7%;">ÍTEM</th><th>DESCRIPCIÓN</th><th style="width: 12%;">UNIDAD</th><th style="width: 12%;">PLATOS</th><th style="width: 17%;">PRECIO S/ {{ $h['incluye_igv'] ? '(CON IGV)' : '(SIN IGV)' }}</th><th style="width: 16%;">IMPORTE S/</th></tr></thead>
    <tbody>
    @foreach ($h['resumen'] as $r)
        <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $r['texto'] }}</td><td class="c">PLATOS</td><td class="c">{{ $r['platos'] }}</td><td class="d">{{ $n($r['precio']) }}</td><td class="d">{{ $n($r['importe']) }}</td></tr>
    @endforeach
        <tr><td colspan="3" class="d"><b>SUBTOTAL{{ $h['incluye_igv'] ? ' (SIN IGV)' : '' }}</b></td><td class="c"><b>{{ $h['platos'] }}</b></td><td></td><td class="d">{{ $n($h['subtotal']) }}</td></tr>
        <tr><td colspan="5" class="d"><b>IGV ({{ rtrim(rtrim($h['igv_pct'], '0'), '.') }}%)</b></td><td class="d">{{ $n($h['igv']) }}</td></tr>
        <tr class="total"><td colspan="5" class="d">TOTAL A PAGAR</td><td class="d">{{ $n($h['total']) }}</td></tr>
    </tbody>
</table>
<h2>DETALLE POR DÍA</h2>
<table class="t">
    <thead><tr><th>FECHA</th><th>PEDIDO</th><th>COMIDA</th><th>PEDIDOS</th><th>CONFORMES</th><th>VALORIZAR</th><th style="width: 24%;">COMENTARIO</th><th>A PAGAR</th><th>PRECIO</th><th>IMPORTE</th></tr></thead>
    <tbody>
    @foreach ($h['filas'] as $f)
        <tr><td class="c">{{ Carbon::parse($f['fecha'])->format('d/m/Y') }}</td><td class="c">{{ $f['pedido'] }}</td><td>{{ $comidas[$f['comida']] }}</td><td class="c">{{ $f['pedidos'] }}</td><td class="c">{{ $f['conforme'] }}</td><td class="c">{{ $f['valorizar'] ? 'SI' : 'NO' }}</td><td>{{ $f['comentario'] }}</td><td class="c">{{ $f['platos'] }}</td><td class="d">{{ $f['precio'] === null ? '—' : $n($f['precio']) }}</td><td class="d">{{ $n($f['importe']) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="datos" style="margin-top: 12px; page-break-inside: avoid;">
    <tr><td class="r">ELABORADO POR</td><td>{{ $v->elaborado_nombre }}</td><td class="r">FECHA Y HORA</td><td>{{ $hora($v->enviada_en) }}</td></tr>
    @if ($v->aprobada_en && $vigente)<tr><td class="r">APROBADO POR</td><td>{{ $v->aprobada_nombre }}</td><td class="r">FECHA Y HORA</td><td>{{ $hora($v->aprobada_en) }}</td></tr>@endif
    @if ($v->proveedor_aprobo_en && $vigente)<tr><td class="r">PROVEEDOR</td><td>CONFORME</td><td class="r">FECHA Y HORA</td><td>{{ $hora($v->proveedor_aprobo_en) }}</td></tr>@endif
</table>
</body>
</html>
