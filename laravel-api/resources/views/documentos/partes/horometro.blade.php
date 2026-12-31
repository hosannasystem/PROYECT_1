@php $n = fn ($v) => $v === null ? '' : number_format($v, 2); @endphp
<table class="ficha">
    <tr><td class="t">PROYECTO</td><td>{{ $proyecto->codigo }} — {{ $proyecto->nombre }}</td><td class="t">PROVEEDOR</td><td>{{ $r['proveedor'] ?: '—' }}@if ($r['proveedor_ruc']) · RUC {{ $r['proveedor_ruc'] }}@endif</td><td class="t">DESDE</td><td>{{ $f($r['desde']) }}</td></tr>
    <tr><td class="t">EQUIPO</td><td>{{ $r['equipo'] }} ({{ $r['tipo'] }})</td><td class="t">CÓDIGO</td><td>{{ $r['codigo'] }}</td><td class="t">HASTA</td><td>{{ $f($r['hasta']) }}</td></tr>
</table>
@if ($r['aviso'])<div class="aviso">{{ $r['aviso'] }}</div>@endif

<table class="hoja">
    <thead>
        <tr>@foreach (['DÍA', 'NOCHE'] as $t)<th colspan="11">TURNO {{ $t }}</th>@endforeach</tr>
        <tr>@foreach ([1, 2] as $t)<th rowspan="2" style="width: 2.4%">DÍA</th><th colspan="3">HORÓMETRO</th><th colspan="3">HORAS PRODUCTIVAS</th><th colspan="3">TIEMPO NO PRODUCTIVO</th><th rowspan="2" style="width: 10.4%">OBSERVACIONES</th>@endforeach</tr>
        <tr>@foreach ([1, 2] as $t)@foreach ([1, 2, 3] as $g)<th style="width: 4.3%">INICIAL</th><th style="width: 4.3%">FINAL</th><th style="width: 3.8%">TOTAL</th>@endforeach @endforeach</tr>
    </thead>
    <tbody>
        @foreach ($r['dias'] as $d)
            @foreach ($d['filas'] as $i => $fila)
                <tr>
                    @foreach (['dia', 'noche'] as $t)
                        <td class="c {{ $t === 'noche' ? 'corte' : '' }}">{{ $i === 0 ? $d['dia'] : '' }}</td>
                        @for ($k = 0; $k < 9; $k++)<td class="k{{ $k }}">{{ $n($fila[$t][$k] ?? null) }}</td>@endfor
                        <td class="o">{{ $fila[$t][9] ?? '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        @endforeach
        <tr class="total">
            @foreach (['dia', 'noche'] as $t)
                <td class="c {{ $t === 'noche' ? 'corte' : '' }}" colspan="3">TOTAL</td><td class="k2">{{ $n($r['totales'][$t]['horometro']) }}</td>
                <td colspan="2"></td><td class="k5">{{ $n($r['totales'][$t]['productivas']) }}</td>
                <td colspan="2"></td><td class="k8">{{ $n($r['totales'][$t]['no_productivas']) }}</td><td></td>
            @endforeach
        </tr>
    </tbody>
</table>
<table class="ambos">
    <tr><th>TOTAL DE LOS DOS TURNOS</th><th>HORÓMETRO</th><th>HORAS PRODUCTIVAS</th><th>TIEMPO NO PRODUCTIVO</th></tr>
    <tr><td style="text-align: left;">HORAS</td><td class="k2">{{ $n($r['totales']['ambos']['horometro']) }}</td><td class="k5">{{ $n($r['totales']['ambos']['productivas']) }}</td><td class="k8">{{ $n($r['totales']['ambos']['no_productivas']) }}</td></tr>
</table>
<div class="nota">Solo cuentan los partes diarios aprobados. El tiempo con el motor apagado no se resta, porque el horómetro no avanza.</div>
