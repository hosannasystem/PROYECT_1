{{-- Hoja de vida del trabajador (HistorialTrabajadorPdf). Se arma en memoria: no se guarda. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Hoja de vida — {{ $h['persona']['nombre_completo'] }}</title>
    <style>
        @page { margin: 28px 30px 38px 30px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5px; color: #111827; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        .cab td { border: 0.8px solid #6b7280; vertical-align: middle; text-align: center; }
        .cab .logo { width: 24%; padding: 4px; }
        .cab .logo img { max-width: 120px; max-height: 44px; }
        .cab .rs { font-size: 8px; font-weight: bold; }
        .cab .tit { font-size: 13px; font-weight: bold; background: #f3f4f6; }
        .cab .imp { width: 20%; font-size: 7px; line-height: 1.5; }
        .datos { margin-top: 8px; }
        .datos td { border: 0.6px solid #6b7280; padding: 4px; word-wrap: break-word; }
        .datos .et { background: #e5e7eb; font-weight: bold; font-size: 6.8px; }
        .datos .nombre { font-size: 10px; font-weight: bold; }
        .res { margin-top: 8px; }
        .res td { width: 25%; border: 0.8px solid #94a3b8; padding: 5px 6px; vertical-align: top; }
        .res .t { font-size: 6.5px; font-weight: bold; color: #475569; }
        .res .d { font-size: 11px; font-weight: bold; margin: 2px 0; }
        .res .n { font-size: 6.5px; color: #475569; }
        h2 { font-size: 9px; margin: 12px 0 4px 0; color: #002060; page-break-after: avoid; }
        .k { margin-bottom: 5px; }
        .k thead { display: table-header-group; }
        .k th { background: #002060; color: #fff; font-size: 6.5px; padding: 3px 2px; border: 0.6px solid #475569; }
        .k td { border: 0.6px solid #94a3b8; padding: 3px; text-align: center; vertical-align: top; word-wrap: break-word; }
        .k .iz { text-align: left; }
        .texto { white-space: pre-line; }
        .si { color: #15803d; font-weight: bold; }
        .no { color: #b91c1c; font-weight: bold; }
        .res .no { color: #b91c1c; }
        .gris { color: #6b7280; font-size: 6.5px; }
        .vacio { color: #6b7280; margin: 0; }
    </style>
</head>
<body>
@php $tono = fn ($t) => $t === 'positivo' ? 'si' : ($t === 'negativo' ? 'no' : ''); @endphp
<table class="cab">
    <tr>
        <td class="logo">@if ($logo)<img src="{{ $logo }}" alt="">@else<div class="rs">{{ $empresa->razon_social }}</div>@endif</td>
        <td class="tit">HOJA DE VIDA DEL TRABAJADOR</td>
        <td class="imp">Impreso el<br>{{ $impreso }}</td>
    </tr>
</table>

<table class="datos">
    <tr>
        <td class="et" style="width: 15%;">NOMBRES Y APELLIDOS</td><td class="nombre" style="width: 45%;">{{ $h['persona']['nombre_completo'] }}</td>
        <td class="et" style="width: 11%;">DNI</td><td>{{ $h['persona']['dni'] }}</td>
    </tr>
    <tr>
        <td class="et">CARGO</td><td>{{ $h['persona']['cargo'] ?: '—' }}{{ $h['persona']['tipo'] === 'staff' ? ' (Staff)' : '' }}</td>
        <td class="et">ESTADO</td><td>{{ $h['persona']['activo'] ? 'Activo' : 'Retirado' }}</td>
    </tr>
    <tr><td class="et">OBRA</td><td colspan="3">{{ $h['obra']['codigo'] }} — {{ $h['obra']['nombre'] }}</td></tr>
    <tr>
        <td class="et">RECOMENDACIÓN</td>
        <td colspan="3">@if ($marca)<span class="{{ $marca['valor'] === 'recomendado' ? 'si' : 'no' }}">{{ mb_strtoupper($marca['texto']) }}</span> — <span class="texto">{{ $marca['motivo'] }}</span> <span class="gris">({{ $marca['nombre'] }}, {{ $dia($marca['en']) }})</span>@else Sin marca @endif</td>
    </tr>
</table>

<table class="res">
    <tr>
        <td><div class="t">CONDUCTA</div>
            @if ($r['conducta']['acciones'])
                <div class="d {{ $tono($r['conducta']['tipo']) }}">{{ number_format($r['conducta']['promedio'], 1) }} {{ $r['conducta']['texto'] }}</div>
                <div class="n">{{ $plural($r['conducta']['acciones'], 'acción', 'acciones') }}: {{ $plural($r['conducta']['positivas'], 'positiva', 'positivas') }} y {{ $plural($r['conducta']['negativas'], 'negativa', 'negativas') }}@if ($r['conducta']['por_conciliar']) · {{ $r['conducta']['por_conciliar'] }} por conciliar @endif</div>
            @else <div class="n">Sin acciones registradas</div> @endif
        </td>
        <td><div class="t">ASISTENCIA</div>
            @if ($r['asistencia']['porcentaje'] !== null)
                <div class="d">{{ $num($r['asistencia']['porcentaje']) }} %</div>
                <div class="n">{{ $plural($r['asistencia']['asistio'], 'día', 'días') }} · {{ $plural($r['asistencia']['faltas'], 'falta', 'faltas') }}@if ($r['asistencia']['justificadas']) · {{ $plural($r['asistencia']['justificadas'], 'justificada', 'justificadas') }} @endif</div>
            @else <div class="n">Sin tareo</div> @endif
        </td>
        <td><div class="t">EPP</div>
            @if ($r['epp']['entregas'])
                <div class="d">{{ $plural($r['epp']['entregas'], 'entrega', 'entregas') }}</div><div class="n">Última: {{ $fecha($r['epp']['ultima']) }}</div>
            @else <div class="n">Sin entregas</div> @endif
        </td>
        <td><div class="t">HERRAMIENTAS</div>
            @if ($r['herramientas']['pendientes'])
                <div class="d">{{ $num($r['herramientas']['por_devolver']) }} por devolver</div>
                <div class="n {{ $r['herramientas']['vencidas'] ? 'no' : '' }}">{{ $r['herramientas']['vencidas'] ? $plural($r['herramientas']['vencidas'], 'vencida', 'vencidas') : 'Dentro del plazo' }}</div>
            @else <div class="n">No debe nada</div> @endif
        </td>
    </tr>
</table>

<h2>1. OBRAS</h2>
@if ($h['obras'])
<table class="k">
    <thead><tr><th style="width: 40%;">OBRA</th><th style="width: 24%;">CARGO</th><th>DESDE</th><th>ÚLTIMO DÍA</th><th>DÍAS QUE ASISTIÓ</th></tr></thead>
    <tbody>
    @foreach ($h['obras'] as $o)
        <tr><td class="iz">{{ $o['codigo'] ? $o['codigo'].' — '.$o['nombre'] : $o['nombre'] }}@if ($o['activo']) <span class="si">(activo)</span>@endif</td><td class="iz">{{ implode(', ', $o['cargos']) ?: '—' }}</td><td>{{ $fecha($o['desde']) }}</td><td>{{ $fecha($o['hasta']) }}</td><td>{{ $o['dias'] }}</td></tr>
    @endforeach
    </tbody>
</table>
@else <p class="vacio">No sale en ninguna obra.</p> @endif

<h2>2. CONDUCTA</h2>
@if ($h['conducta']['acciones'])
<table class="k" style="width: 60%;">
    <thead><tr><th style="width: 55%;">INDICADOR</th><th>ACCIONES</th><th>PROMEDIO</th></tr></thead>
    <tbody>
    @foreach ($h['conducta']['por_indicador'] as $i)
        <tr><td class="iz">{{ $i['indicador'] }}</td><td>{{ $i['acciones'] }}</td><td class="{{ $tono($i['tipo']) }}">{{ number_format($i['promedio'], 1) }} {{ $i['texto'] }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="k">
    <thead><tr><th style="width: 10%;">FECHA</th><th style="width: 9%;">OBRA</th><th style="width: 14%;">INDICADOR</th><th style="width: 11%;">PUNTAJE</th><th style="width: 28%;">OBSERVACIÓN</th><th>CONCILIACIÓN</th></tr></thead>
    <tbody>
    @foreach ($h['conducta']['acciones'] as $a)
        <tr>
            <td>{{ $fecha($a['fecha']) }}</td><td>{{ $a['obra'] }}</td><td>{{ $a['indicador'] }}</td><td class="{{ $tono($a['tipo']) }}">{{ $a['puntaje'] }} {{ $a['puntaje_texto'] }}</td>
            <td class="iz"><div class="texto">{{ $a['observacion'] }}</div><div class="gris">{{ $a['registrado_nombre'] }} ({{ $a['registrado_area'] }}){{ $a['documento'] ? ' · '.$a['documento'] : '' }}</div></td>
            <td class="iz">@if ($a['conciliada'])<div class="texto"><b>Acción:</b> {{ $a['accion_tomada'] }}</div><div class="texto"><b>Respuesta:</b> {{ $a['respuesta'] }}</div>@if ($a['comentario'])<div class="texto"><b>Comentario:</b> {{ $a['comentario'] }}</div>@endif @else Por conciliar @endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
@else <p class="vacio">No tiene acciones registradas.</p> @endif

<h2>3. ASISTENCIA</h2>
@if ($h['asistencia']['meses'])
<table class="k">
    <thead><tr><th style="width: 22%;">MES</th><th>ASISTIÓ</th><th>FALTAS</th><th>JUSTIFICADAS</th><th>ASISTENCIA</th><th>HORAS</th><th style="width: 28%;">DÍAS POR LETRA</th></tr></thead>
    <tbody>
    @foreach ($h['asistencia']['meses'] as $m)
        <tr><td class="iz">{{ $mes($m['mes']) }}@if ($m['abierto']) <span class="gris">(tareo abierto)</span>@endif</td><td>{{ $m['asistio'] }}</td><td class="{{ $m['faltas'] ? 'no' : '' }}">{{ $m['faltas'] }}</td><td>{{ $m['justificadas'] }}</td><td>{{ $m['porcentaje'] === null ? '—' : $num($m['porcentaje']).' %' }}</td><td>{{ $num($m['horas']) }}</td><td class="iz">{{ collect($m['letras'])->map(fn ($l) => $l['abreviatura'].': '.$l['dias'])->implode('  ·  ') }}</td></tr>
    @endforeach
    </tbody>
</table>
@if ($h['asistencia']['faltas'])
<table class="k">
    <thead><tr><th style="width: 12%;">FECHA</th><th style="width: 15%;">OBRA</th><th style="width: 20%;">EN EL TAREO</th><th>MOTIVO DE LA FALTA</th><th style="width: 16%;">JUSTIFICACIÓN</th></tr></thead>
    <tbody>
    @foreach ($h['asistencia']['faltas'] as $x)
        <tr><td>{{ $fecha($x['fecha']) }}</td><td>{{ $x['obra'] }}</td><td>{{ $x['letra'] }}</td><td class="iz">{{ $x['motivo'] ?: '—' }}</td><td>{{ $x['justificacion'] ?? 'No justificó' }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
<p class="gris">Asistencia: días que asistió entre esos días más las faltas sin justificar. Los días libres, permisos y descansos médicos no cuentan.</p>
@else <p class="vacio">No sale en ningún tareo.</p> @endif

<h2>4. EPP</h2>
@if ($h['epp'])
<table class="k">
    <thead><tr><th style="width: 12%;">FECHA</th><th style="width: 36%;">EPP</th><th>OBRA</th><th>FOLIO</th><th>ENTREGA</th><th>CONDICIÓN</th><th>N.º VALE</th></tr></thead>
    <tbody>
    @foreach ($h['epp'] as $e)
        <tr><td>{{ $fecha($e['fecha']) }}</td><td class="iz">{{ $e['descripcion'] }}</td><td>{{ $e['obra'] }}</td><td>{{ $e['folio'] }}</td><td>{{ $e['entrega'] }}</td><td>{{ $e['condicion'] }}</td><td>{{ $e['vale'] ?: '—' }}</td></tr>
    @endforeach
    </tbody>
</table>
@else <p class="vacio">No tiene entregas de EPP.</p> @endif

<h2>5. HERRAMIENTAS</h2>
@if ($h['herramientas'])
<table class="k">
    <thead><tr><th style="width: 28%;">HERRAMIENTA</th><th>VALE</th><th>OBRA</th><th>RECIBIÓ</th><th>FECHA</th><th>DEVOLVIÓ</th><th>TODAVÍA TIENE</th><th style="width: 14%;">PLAZO</th></tr></thead>
    <tbody>
    @foreach ($h['herramientas'] as $x)
        <tr>
            <td class="iz">{{ $x['descripcion'] }}@if ($x['codigo_inventario'])<div class="gris">{{ $x['codigo_inventario'] }}</div>@endif</td><td>{{ $x['vale_numero'] }}</td><td>{{ $x['proyecto'] }}</td><td>{{ $num($x['entregado']) }} {{ $x['unidad'] }}</td><td>{{ $fecha($x['fecha_entrega']) }}</td><td>{{ $num($x['devuelto']) }}</td>
            <td>{{ $num($x['tiene']) }}@if ($x['en_tramite'])<div class="gris">{{ $num($x['en_tramite']) }} en trámite</div>@endif</td>
            <td>@if (! $x['tiene'])<span class="si">Devuelto</span>@else{{ $fecha($x['fecha_devolucion']) }}@if ($x['dias_atraso'])<div class="no">{{ $plural((int) $x['dias_atraso'], 'día', 'días') }} de atraso</div>@endif @endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
@else <p class="vacio">{{ $h['persona']['tipo'] === 'staff' ? 'Los vales solo ponen a trabajadores como responsables.' : 'No recibió herramientas con vales retornables.' }}</p> @endif

<h2>6. FICHA</h2>
@if ($h['ficha']['tiene'])
<p>{{ $h['ficha']['conforme'] ? 'Ficha conforme' : 'Sin conformidad' }} · Requisitos: {{ $h['ficha']['requisitos']['entregados'] }} de {{ $h['ficha']['requisitos']['total'] }} · Inducción: {{ $h['ficha']['induccion']['hechas'] }} de {{ $h['ficha']['induccion']['total'] }}</p>
@if (! empty($h['ficha']['lista_requisitos']))
<table class="k">
    <thead><tr><th style="width: 75%;">REQUISITO</th><th>ENTREGADO</th></tr></thead>
    <tbody>
    @foreach ($h['ficha']['lista_requisitos'] as $x)<tr><td class="iz">{{ $x['nombre'] }}</td><td>{{ $x['recibido'] ? $dia($x['en']) : 'Falta' }}</td></tr>@endforeach
    </tbody>
</table>
@endif
@if (! empty($h['ficha']['lista_induccion']))
<table class="k">
    <thead><tr><th style="width: 75%;">INDUCCIÓN DE</th><th>FECHA</th></tr></thead>
    <tbody>
    @foreach ($h['ficha']['lista_induccion'] as $x)<tr><td class="iz">{{ $x['area'] }}</td><td>{{ $x['fecha'] ? $fecha($x['fecha']) : 'Falta' }}</td></tr>@endforeach
    </tbody>
</table>
@endif
@else <p class="vacio">Esta persona todavía no tiene ficha.</p> @endif
</body>
</html>
