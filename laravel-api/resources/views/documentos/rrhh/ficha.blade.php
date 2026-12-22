{{-- «Registro de datos del colaborador» (como el formato modelo). Grilla de 12 columnas. --}}
@php
    $filas = fn ($lista, $min) => array_pad(array_values($lista ?? []), max($min, count($lista ?? [])), []);
    $g = fn ($fila, $k) => $v($fila[$k] ?? null);
    $idiomas = collect($f->idiomas ?? [])->keyBy('idioma');
    $idiomasFilas = collect(\App\Models\FichaTrabajador::IDIOMAS_FORMATO)->map(fn ($i) => $idiomas->get($i, ['idioma' => $i]))
        ->merge($idiomas->except(\App\Models\FichaTrabajador::IDIOMAS_FORMATO)->values())->values();
    $soft = collect($f->software ?? [])->keyBy('nombre');
    $softFilas = collect(\App\Models\FichaTrabajador::SOFTWARE_FORMATO)->map(fn ($s) => $soft->get($s, ['nombre' => $s]))
        ->merge($soft->except(\App\Models\FichaTrabajador::SOFTWARE_FORMATO)->values())->values();
    if ($softFilas->count() === count(\App\Models\FichaTrabajador::SOFTWARE_FORMATO)) $softFilas->push(['nombre' => 'OTROS']);
    $col = '<colgroup>'.str_repeat('<col style="width: 8.333%">', 12).'</colgroup>';
@endphp
@include('documentos.rrhh._cabecera', ['titulo' => 'REGISTRO DE DATOS DEL COLABORADOR'])

{{-- I DATOS GENERALES --}}
<table class="t">
    {!! $col !!}
    <tr><td class="sec" colspan="12">I DATOS GENERALES</td></tr>
    <tr><td class="et" colspan="3">Apellido Paterno</td><td class="et" colspan="3">Apellido Materno</td><td class="et" colspan="4">Nombres</td><td class="et" colspan="2">Código del Trabajador</td></tr>
    <tr><td class="val" colspan="3">{{ $v($f->apellido_paterno) }}</td><td class="val" colspan="3">{{ $v($f->apellido_materno) }}</td><td class="val" colspan="4">{{ $v($f->nombres) }}</td><td class="val" colspan="2">{{ $v($f->codigo_trabajador) }}</td></tr>
    <tr><td class="sec" colspan="12">LUGAR DE NACIMIENTO Y DATOS PERSONALES</td></tr>
    <tr><td class="et" colspan="3">Fecha de Nacimiento</td><td class="et" colspan="3">Departamento</td><td class="et" colspan="3">Provincia</td><td class="et" colspan="3">Distrito</td></tr>
    <tr><td class="val" colspan="3">{{ $d['fecha_nacimiento'] }}</td><td class="val" colspan="3">{{ $v($d['nacimiento']['departamento']) }}</td><td class="val" colspan="3">{{ $v($d['nacimiento']['provincia']) }}</td><td class="val" colspan="3">{{ $v($d['nacimiento']['distrito']) }}</td></tr>
    <tr><td class="et" colspan="3">Nacionalidad</td><td class="et" colspan="7">Documento de Identidad (DNI / C.EXTRANJERÍA)</td><td class="et" colspan="2">Ubigeo (DNI)</td></tr>
    <tr><td class="val" colspan="3">{{ $v($f->nacionalidad) }}</td><td class="val" colspan="3">{{ $d['documento'] }}</td><td class="val" colspan="4">{{ $f->numero_documento }}</td><td class="val" colspan="2">{{ $v($f->ubigeo_dni) }}</td></tr>
    <tr><td class="et" colspan="6">Correo Electrónico</td><td class="et" colspan="3">Categoría de Licencia de Conducir</td><td class="et" colspan="3">N.º de Licencia para conducir</td></tr>
    <tr><td class="val" colspan="6">{{ $v($f->correo) }}</td><td class="val" colspan="3">{{ $v($f->licencia_categoria) }}</td><td class="val" colspan="3">{{ $v($f->licencia_numero) }}</td></tr>
    <tr><td class="sec" colspan="12">DOMICILIO ACTUAL</td></tr>
    <tr><td class="et" colspan="5">Dirección Av., Jr., Psje., Calle</td><td class="et" colspan="2">Teléfono Domicilio</td><td class="et" colspan="3">Teléfono Celular</td><td class="et" colspan="2">Teléfono Emergencia</td></tr>
    <tr><td class="val" colspan="5">{{ $v($f->domicilio_direccion) }}</td><td class="val" colspan="2">{{ $v($f->telefono_domicilio) }}</td><td class="val" colspan="3">{{ $v($f->telefono_celular) }}</td><td class="val" colspan="2">{{ $v($f->telefono_emergencia) }}</td></tr>
    <tr><td class="et" colspan="3">Departamento</td><td class="et" colspan="4">Provincia</td><td class="et" colspan="5">Distrito</td></tr>
    <tr><td class="val" colspan="3">{{ $v($d['domicilio']['departamento']) }}</td><td class="val" colspan="4">{{ $v($d['domicilio']['provincia']) }}</td><td class="val" colspan="5">{{ $v($d['domicilio']['distrito']) }}</td></tr>
    <tr><td class="et" colspan="12">Estado Civil (Marque Opción)</td></tr>
    <tr>
        <td class="val" colspan="4">1. Soltero/a ( {{ $x($f->estado_civil === 'soltero') }} )</td>
        <td class="val" colspan="4">2. Casado/a ( {{ $x($f->estado_civil === 'casado') }} )</td>
        <td class="val" colspan="4">3. Conviviente ( {{ $x($f->estado_civil === 'conviviente') }} )</td>
    </tr>
    <tr><td class="et" colspan="3">Sistema de Pensiones</td><td class="et" colspan="3">Nombre de la AFP afiliada</td><td class="et" colspan="3">CUSPP</td><td class="et" colspan="3">Fecha de Afiliación SPP o al SNP</td></tr>
    <tr>
        <td class="val" colspan="3">AFP ( {{ $x($f->sistema_pension === 'afp') }} ) &nbsp; SNP ( {{ $x($f->sistema_pension === 'snp') }} )</td>
        <td class="val" colspan="3">{{ $f->sistema_pension === 'afp' ? mb_strtoupper($afps[$f->afp_nombre] ?? '') : '' }}</td>
        <td class="val" colspan="3">{{ $v($f->cuspp) }}</td>
        <td class="val" colspan="3">{{ $d['fecha_afiliacion'] }}</td>
    </tr>
    <tr><td class="sec" colspan="12">CUENTAS BANCARIAS</td></tr>
    <tr><td class="et" colspan="3">1. Número Cuenta Sueldo</td><td class="et" colspan="3">Banco</td><td class="et" colspan="3">2. Número Cuenta CTS</td><td class="et" colspan="3">Banco</td></tr>
    <tr><td class="val" colspan="3">{{ $v($f->cuenta_sueldo_numero) }}</td><td class="val" colspan="3">{{ $v($f->cuenta_sueldo_banco) }}</td><td class="val" colspan="3">{{ $v($f->cuenta_cts_numero) }}</td><td class="val" colspan="3">{{ $v($f->cuenta_cts_banco) }}</td></tr>
</table>

{{-- II GRADO DE INSTRUCCIÓN --}}
<table class="t">
    {!! $col !!}
    <tr><td class="sec" colspan="12">II GRADO DE INSTRUCCIÓN (Marcar y llenar según último grado de instrucción)</td></tr>
    <tr><th colspan="3">Nivel Educativo</th><th>√</th><th colspan="4">Nombre de Centro de Estudios</th><th>Desde</th><th>Hasta</th><th colspan="2">Certificado</th></tr>
    @foreach ($niveles as $clave => $texto)
        @php $es = $f->nivel_educativo === $clave; @endphp
        <tr>
            <td colspan="3">{{ $texto }}</td><td class="mk">{{ $x($es) }}</td>
            <td colspan="4">{{ $es ? $v($f->educacion_centro) : '' }}</td>
            <td class="c">{{ $es ? $v($f->educacion_desde) : '' }}</td><td class="c">{{ $es ? $v($f->educacion_hasta) : '' }}</td>
            <td colspan="2">{{ $es ? $v($f->educacion_certificado) : '' }}</td>
        </tr>
    @endforeach
</table>

<table class="t">
    {!! $col !!}
    <tr><td class="sec" colspan="12">PROFESIONES - TÍTULO UNIVERSITARIO / TÉCNICO / ARTES / OFICIO</td></tr>
    <tr><th colspan="3">Profesión</th><th colspan="3">Centro de Estudios</th><th colspan="2">Ciudad</th><th>Año Término</th><th colspan="3">Título</th></tr>
    @foreach ($filas($f->profesiones, 3) as $r)
        <tr><td class="val" colspan="3">{{ $g($r, 'profesion') }}</td><td colspan="3">{{ $g($r, 'centro') }}</td><td colspan="2">{{ $g($r, 'ciudad') }}</td><td class="c">{{ $g($r, 'anio') }}</td><td colspan="3">{{ $g($r, 'titulo') }}</td></tr>
    @endforeach
</table>

<table class="t">
    {!! $col !!}
    <tr><td class="sec" colspan="12">MAESTRÍAS / ESPECIALIZACIONES / DIPLOMADOS / CURSOS / SEMINARIOS</td></tr>
    <tr><th colspan="3">Programa</th><th colspan="3">Centro de Estudios</th><th colspan="2">Ciudad</th><th>Año</th><th colspan="3">Certificado</th></tr>
    @foreach ($filas($f->cursos, 3) as $r)
        <tr><td class="val" colspan="3">{{ $g($r, 'programa') }}</td><td colspan="3">{{ $g($r, 'centro') }}</td><td colspan="2">{{ $g($r, 'ciudad') }}</td><td class="c">{{ $g($r, 'anio') }}</td><td colspan="3">{{ $g($r, 'certificado') }}</td></tr>
    @endforeach
</table>

<table class="t">
    {!! $col !!}
    <tr><th colspan="3" rowspan="2">Idioma que domina<br>(Marcar con una X)</th><th colspan="3">Lee</th><th colspan="3">Escribe</th><th colspan="3">Comprende</th></tr>
    <tr><th>Bien</th><th colspan="2">Regular</th><th>Bien</th><th colspan="2">Regular</th><th>Bien</th><th colspan="2">Regular</th></tr>
    @foreach ($idiomasFilas as $i => $r)
        <tr>
            <td class="val" colspan="3">{{ $i + 1 }}. {{ mb_convert_case(mb_strtolower($r['idioma']), MB_CASE_TITLE) }}</td>
            @foreach (['lee', 'escribe', 'comprende'] as $h)
                <td class="mk">{{ $x(($r[$h] ?? null) === 'bien') }}</td><td class="mk" colspan="2">{{ $x(($r[$h] ?? null) === 'regular') }}</td>
            @endforeach
        </tr>
    @endforeach
</table>

<table class="t">
    {!! $col !!}
    <tr><th colspan="3">Software que utiliza</th><th>Básico</th><th colspan="2">Intermedio</th><th>Avanzado</th><th colspan="3">Centro de estudios</th><th colspan="2">Año de estudios</th></tr>
    @foreach ($softFilas as $r)
        <tr>
            <td class="val" colspan="3">{{ mb_convert_case(mb_strtolower($r['nombre']), MB_CASE_TITLE) }}</td>
            <td class="mk">{{ $x(($r['nivel'] ?? null) === 'basico') }}</td><td class="mk" colspan="2">{{ $x(($r['nivel'] ?? null) === 'intermedio') }}</td><td class="mk">{{ $x(($r['nivel'] ?? null) === 'avanzado') }}</td>
            <td colspan="3">{{ $g($r, 'centro') }}</td><td class="c" colspan="2">{{ $g($r, 'anio') }}</td>
        </tr>
    @endforeach
</table>

{{-- III EXPERIENCIA LABORAL --}}
<table class="t" style="page-break-inside: avoid;">
    {!! $col !!}
    <tr><td class="sec" colspan="12">III EXPERIENCIA LABORAL</td></tr>
    <tr><td colspan="12" class="nota">Referencias de empleos anteriores (empezar por el último empleo)</td></tr>
    <tr><th colspan="4" rowspan="2">RAZÓN SOCIAL DE LA EMPRESA EN DONDE LABORÓ</th><th colspan="4">FECHA</th><th colspan="2" rowspan="2">Cargo</th><th colspan="2" rowspan="2">Motivo de Cese</th></tr>
    <tr><th colspan="2">Desde (DD/MM/AA)</th><th colspan="2">Hasta (DD/MM/AA)</th></tr>
    @foreach ($filas($f->experiencias, 3) as $r)
        <tr><td class="val" colspan="4">{{ $g($r, 'empresa') }}</td><td class="c" colspan="2">{{ $d['fechaLista']($r['desde'] ?? null) }}</td><td class="c" colspan="2">{{ $d['fechaLista']($r['hasta'] ?? null) }}</td><td colspan="2">{{ $g($r, 'cargo') }}</td><td colspan="2">{{ $g($r, 'motivo_cese') }}</td></tr>
    @endforeach
</table>

<table class="t" style="page-break-inside: avoid;">
    {!! $col !!}
    <tr><td class="sec" colspan="12">REFERENCIAS LABORALES: MENCIONE A SU JEFE INMEDIATO (PARA SOLICITAR INFORMACIÓN)</td></tr>
    <tr><th colspan="4">Nombre Completo</th><th colspan="2">Cargo</th><th colspan="4">Empresa</th><th colspan="2">Teléfono</th></tr>
    @foreach ($filas($f->referencias_laborales, 2) as $r)
        <tr><td class="val" colspan="4">{{ $g($r, 'nombre') }}</td><td colspan="2">{{ $g($r, 'cargo') }}</td><td colspan="4">{{ $g($r, 'empresa') }}</td><td colspan="2">{{ $g($r, 'telefono') }}</td></tr>
    @endforeach
</table>

<table class="t" style="page-break-inside: avoid;">
    {!! $col !!}
    <tr><td class="sec" colspan="12">REFERENCIAS PERSONALES: MENCIONE A FAMILIARES CERCANOS (HERMANOS, PADRES) PARA RECURRIR EN CASO DE EMERGENCIAS</td></tr>
    <tr><th colspan="4">Nombre Completo</th><th colspan="2">Parentesco</th><th colspan="4">Dirección</th><th colspan="2">Teléfono</th></tr>
    @foreach ($filas($f->referencias_personales, 2) as $r)
        <tr><td class="val" colspan="4">{{ $g($r, 'nombre') }}</td><td colspan="2">{{ $g($r, 'parentesco') }}</td><td colspan="4">{{ $g($r, 'direccion') }}</td><td colspan="2">{{ $g($r, 'telefono') }}</td></tr>
    @endforeach
</table>

<table class="t" style="page-break-inside: avoid;">
    {!! $col !!}
    <tr><td class="sec" colspan="12">MÁQUINAS QUE OPERAN (llenado solo en caso de corresponder)</td></tr>
    <tr><th colspan="2" rowspan="2">Tipo</th><th colspan="4" rowspan="2">Unidad</th><th colspan="2">Tipo de Perforación</th><th>Taladro</th><th colspan="3" rowspan="2">Tiempo de Experiencia</th></tr>
    <tr><th>Superficie</th><th>Mina</th><th>pos+ / neg-</th></tr>
    @foreach ($filas($f->maquinas, 4) as $r)
        <tr>
            <td class="val" colspan="2">{{ $g($r, 'tipo') }}</td><td colspan="4">{{ $g($r, 'unidad') }}</td>
            <td class="mk">{{ $x(($r['perforacion'] ?? null) === 'superficie') }}</td><td class="mk">{{ $x(($r['perforacion'] ?? null) === 'mina') }}</td>
            <td class="mk">{{ ($r['taladro'] ?? null) === 'positivo' ? '+' : (($r['taladro'] ?? null) === 'negativo' ? '−' : '') }}</td>
            <td colspan="3">{{ $g($r, 'experiencia') }}</td>
        </tr>
    @endforeach
</table>

{{-- IV DATOS DE LOS FAMILIARES --}}
@php
    $doc = fn ($r) => $r ? (\App\Models\FichaTrabajador::TIPOS_DOCUMENTO[$r['tipo_documento'] ?? ''] ?? '') : '';
    $parientes = [['Esposo(a)', $d['esposo']], ['Conviviente', $d['conviviente']]];
    foreach (array_pad($d['hijos'], max(3, count($d['hijos'])), null) as $h) $parientes[] = ['Hijo(a)', $h];
@endphp
<table class="t" style="page-break-inside: avoid;">
    {!! $col !!}
    <tr><td class="sec" colspan="12">IV DATOS DE LOS FAMILIARES. Acompañar partida de matrimonio o certificado de convivencia y copia de DNI para registrar a la cónyuge. Asimismo, remitir copia DNI hijos menores de 18 años</td></tr>
    <tr><th colspan="2">Parentesco</th><th colspan="3">Apellidos y Nombres completos</th><th colspan="2">Fecha de Nacimiento</th><th>Sexo</th><th>Tipo Doc.</th><th colspan="2">N.º Documento</th><th>Ocupación</th></tr>
    @foreach ($parientes as [$par, $r])
        <tr>
            <td class="val c" colspan="2">{{ $par }}</td><td colspan="3">{{ $r ? $g($r, 'nombres') : '' }}</td>
            <td class="c" colspan="2">{{ $r ? $d['fechaLista']($r['fecha_nacimiento'] ?? null) : '' }}</td>
            <td class="c">{{ $r ? $g($r, 'sexo') : '' }}</td><td class="c">{{ $doc($r) }}</td>
            <td class="c" colspan="2">{{ $r ? $g($r, 'numero_documento') : '' }}</td><td>{{ $r ? $g($r, 'ocupacion') : '' }}</td>
        </tr>
    @endforeach
</table>

{{-- V PERSONAL DE COMUNIDAD y DECLARACIÓN JURADA --}}
<div style="page-break-inside: avoid;">
    <table class="t">
        {!! $col !!}
        <tr><td class="sec" colspan="12">V PERSONAL DE COMUNIDAD</td></tr>
        <tr><td colspan="12" style="border: none; padding-top: 3px;">¿Pertenece usted a alguna comunidad de la zona de influencia del proyecto? Marque según corresponda:</td></tr>
        <tr>
            <td colspan="3" style="border: none;">SÍ {{ $caja($f->comunidad_pertenece === true) }} &nbsp; NO {{ $caja($f->comunidad_pertenece === false) }}</td>
            <td colspan="3" class="et">Nombre de la comunidad</td>
            <td colspan="6" class="val">{{ $f->comunidad_pertenece ? $v($f->comunidad_nombre) : '' }}</td>
        </tr>
        <tr><td colspan="12" style="border: none; height: 4px;"></td></tr>
        <tr>
            <td colspan="4" class="et">Disponibilidad para viajar</td>
            <td colspan="8" style="border: none;">&nbsp; SÍ {{ $caja($f->disponible_viajar === true) }} &nbsp; NO {{ $caja($f->disponible_viajar === false) }}</td>
        </tr>
    </table>
    <table class="t">
        <tr><td class="sec">DECLARACIÓN JURADA</td></tr>
        <tr><td style="border: none; padding-top: 6px; line-height: 1.6;">
            Yo (Nombres y Apellidos) <span class="lleno">{{ trim($f->nombres.' '.$f->apellido_paterno.' '.$f->apellido_materno) }}</span><br>
            Manifiesto que lo expuesto en la presente es verídico y supedito a la comprobación con los documentos que sean solicitados y a la verificación de los
            datos que juzguen necesarios. De comprobarse falsedad en la información será causal del retiro inmediato de la empresa.
        </td></tr>
    </table>
    <table class="firmas">
        <tr>
            <td style="width: 38%;"><div class="linea">FIRMA TRABAJADOR</div></td>
            <td style="width: 24%;"><div class="huella"></div><div style="font-size: 6.6px;">Huella dactilar</div></td>
            <td style="width: 38%;"><div class="linea">VºBº RRHH</div></td>
        </tr>
    </table>
</div>
