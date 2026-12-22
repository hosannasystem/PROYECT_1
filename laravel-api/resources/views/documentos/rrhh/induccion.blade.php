{{-- «Registro de inducción de ingreso del colaborador». Las fechas del recorrido las pone RRHH (una por área, fase 9); las firmas, a mano. --}}
@include('documentos.rrhh._cabecera', ['titulo' => 'REGISTRO DE INDUCCIÓN DE INGRESO DEL COLABORADOR'])
<table class="t" style="font-size: 8px;">
    <colgroup><col style="width: 20%"><col style="width: 30%"><col style="width: 20%"><col style="width: 30%"></colgroup>
    <tr><td class="sec" colspan="4">1. Datos del colaborador</td></tr>
    <tr><td class="et">Apellidos y Nombres</td><td class="val" colspan="3">{{ $d['nombre'] }}</td></tr>
    <tr><td class="et">Documento Identidad</td><td class="val">{{ $d['documento'] }} N.º {{ $f->numero_documento }}</td><td class="et">Cargo:</td><td class="val">{{ $v($d['cargo']) }}</td></tr>
    <tr><td class="et">Área / Proyecto</td><td class="val">{{ $v($d['proyecto']) }}</td><td class="et">Fecha de Ingreso:</td><td class="val">{{ $d['fecha_inicio'] }}</td></tr>
</table>
<table class="t" style="font-size: 8px;">
    <colgroup><col style="width: 20%"><col style="width: 14%"><col style="width: 38%"><col style="width: 28%"></colgroup>
    <tr><td class="sec" colspan="4">2. Recorrido de Áreas</td></tr>
    <tr><th>Área</th><th>Fecha</th><th>Tema de Inducción</th><th>Firma de Área</th></tr>
    @foreach ($induccion as $area => $temas)
        <tr>
            <td style="vertical-align: middle; text-align: center; height: {{ max(60, count($temas) * 17 + 14) }}px;">{{ $area }}</td>
            <td style="vertical-align: middle; text-align: center;">{{ $induccionFechas[$area] ?? '' }}</td>
            <td style="line-height: 2.1;">@foreach ($temas as $i => $tema){{ $i + 1 }}. {{ $tema }}<br>@endforeach</td>
            <td></td>
        </tr>
    @endforeach
    <tr><td colspan="4" style="padding: 8px 4px; line-height: 1.5;">El colaborador declara haber recibido y aceptado las pautas de inducción, según políticas y normas de la empresa, así como haber recibido los instrumentos de gestión (RIT, RISSO).</td></tr>
</table>
<div style="border: 0.6px solid #6b7280; border-top: none; padding: 46px 0 12px 0;">
    <table class="firmas" style="margin: 0;">
        <tr><td><div class="linea">Firma del Colaborador</div></td><td><div class="linea">VºBº Recursos Humanos</div></td></tr>
    </table>
</div>
