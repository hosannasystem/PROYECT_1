{{-- «Formato de elección del sistema pensionario» (2 páginas, como el modelo). --}}
@php
    $tipoDoc = $f->tipo_documento ?: 'dni';
    $afiliado = $f->sistema_pension === 'snp' ? 'onp' : ($f->sistema_pension === 'afp' ? $f->afp_nombre : null);
@endphp
<div class="carta">
    <div class="logo-solo">
        @if ($logo)<img src="{{ $logo }}" alt="">@else<span class="rs">{{ $empresa->razon_social }}</span>@endif
    </div>
    <div class="marco" style="margin-top: 10px;">
        <div class="bloque">
            <h2>FORMATO DE ELECCIÓN DEL SISTEMA PENSIONARIO</h2>
            <div class="rot" style="margin-top: 10px;">I. DATOS DEL TRABAJADOR</div>
            <table class="fila">
                <colgroup><col style="width: 30%"><col style="width: 70%"></colgroup>
                <tr><td>1. APELLIDO PATERNO:</td><td class="rayado">{{ $v($f->apellido_paterno) }}</td></tr>
                <tr><td>2. APELLIDO MATERNO:</td><td class="rayado">{{ $v($f->apellido_materno) }}</td></tr>
                <tr><td>3. NOMBRES:</td><td class="rayado">{{ $v($f->nombres) }}</td></tr>
                <tr><td style="vertical-align: top;">4. TIPO DE DOCUMENTO:</td><td>
                    <table class="fila">
                        @foreach (['dni' => 'DNI', 'ce' => 'Carné de Extranjería', 'pasaporte' => 'Pasaporte', 'otro' => 'Otro'] as $k => $t)
                            <tr>
                                <td style="width: 6%;">{{ $caja($tipoDoc === $k) }}</td>
                                <td style="width: 36%;">{{ $t }}</td><td style="width: 8%;">N.º :</td>
                                <td class="rayado">{{ $tipoDoc === $k ? $f->numero_documento : '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td></tr>
                <tr><td>5. SEXO</td><td>F {{ $caja($f->sexo === 'F') }} &nbsp;&nbsp; M {{ $caja($f->sexo === 'M') }}</td></tr>
                <tr><td>6. FECHA DE NACIMIENTO:</td><td>DÍA <span class="lleno">{{ $d['nac_dia'] ?? '' }}&nbsp;&nbsp;&nbsp;</span> &nbsp; MES <span class="lleno">{{ $d['nac_mes'] ?? '' }}&nbsp;&nbsp;&nbsp;</span> &nbsp; AÑO <span class="lleno">{{ $d['nac_anio'] ?? '' }}&nbsp;&nbsp;&nbsp;</span></td></tr>
                <tr><td style="vertical-align: top; padding-top: 14px;">7. DOMICILIO</td><td style="padding-top: 6px;">
                    <div class="rayado">{{ $v($f->domicilio_direccion) }}&nbsp;</div>
                    <div style="font-size: 8px;">AVENIDA &nbsp;&nbsp; CALLE &nbsp;&nbsp; JIRÓN &nbsp;&nbsp; OTROS</div>
                    <table class="fila" style="width: 80%;">
                        <tr><td style="width: 34%;">DISTRITO</td><td class="rayado">{{ $v($d['domicilio']['distrito']) }}</td></tr>
                        <tr><td>PROVINCIA</td><td class="rayado">{{ $v($d['domicilio']['provincia']) }}</td></tr>
                        <tr><td>DEPARTAMENTO</td><td class="rayado">{{ $v($d['domicilio']['departamento']) }}</td></tr>
                    </table>
                </td></tr>
            </table>
        </div>
        <div class="bloque">
            <div class="rot">II. DATOS DE LA ENTIDAD EMPLEADORA</div>
            <table class="fila">
                <colgroup><col style="width: 45%"><col style="width: 55%"></colgroup>
                <tr><td>1. NOMBRE O RAZÓN SOCIAL:</td><td><b>{{ $empresa->razon_social }}</b></td></tr>
                <tr><td>2. N.º DE RUC:</td><td><b>{{ $empresa->ruc }}</b></td></tr>
                <tr><td>3. DEPARTAMENTO DEL DOMICILIO FISCAL:</td><td><b>{{ $v($departamentoFiscal) }}</b></td></tr>
            </table>
        </div>
        <div class="bloque">
            <div class="rot">III. DATOS DEL VÍNCULO LABORAL</div>
            <table class="fila">
                <colgroup><col style="width: 50%"><col style="width: 40%"><col style="width: 10%"></colgroup>
                <tr><td>1. FECHA DE INICIO DE LA RELACIÓN LABORAL</td><td class="rayado">{{ $d['fecha_inicio'] }}</td><td></td></tr>
                <tr><td>2. REMUNERACIÓN</td><td class="rayado">S/ {{ $d['remuneracion'] ?? '' }}</td><td></td></tr>
            </table>
        </div>
        <div class="bloque">
            <div class="rot">IV. ELECCIÓN DEL SISTEMA PENSIONARIO</div>
            <div>1. DESEO AFILIARME (Marcar el que corresponda)</div>
            <table class="fila">
                <tr>
                    <td style="width: 38%;">SISTEMA NACIONAL DE PENSIONES</td><td style="width: 10%;">{{ $caja($f->pension_elige === 'snp') }}</td>
                    <td style="width: 44%;">SISTEMA PRIVADO DE PENSIONES (AFP)</td><td>{{ $caja($f->pension_elige === 'spp') }}</td>
                </tr>
            </table>
            <div style="margin-top: 6px;">* Si deseas afiliarte al Sistema Privado de Pensiones, llenar los siguientes datos:</div>
            <table class="fila" style="width: 75%; margin-top: 4px;">
                <colgroup><col style="width: 36%"><col style="width: 64%"></colgroup>
                <tr><td>Correo electrónico:</td><td class="rayado">{{ $v($f->correo) }}</td></tr>
                <tr><td>Teléfono Fijo:</td><td class="rayado">{{ $v($f->telefono_domicilio) }}</td></tr>
                <tr><td>Teléfono Móvil:</td><td class="rayado">{{ $v($f->telefono_celular) }}</td></tr>
            </table>
            <div style="margin-top: 8px;">Envío de estado de cuenta por correo electrónico: &nbsp;&nbsp;&nbsp; SÍ {{ $caja($f->estado_cuenta_por_correo === true) }} &nbsp;&nbsp; NO {{ $caja($f->estado_cuenta_por_correo === false) }}</div>
        </div>
    </div>
</div>

<div class="carta" style="page-break-before: always;">
    <div class="marco" style="margin-top: 40px;">
        <div class="bloque">
            <div>2. ESTOY ACTUALMENTE AFILIADO (Marcar el que corresponda)</div>
            <table class="fila" style="width: 80%; margin-top: 4px;">
                <tr><td style="width: 30%;">INTEGRA</td><td style="width: 20%;">{{ $caja($afiliado === 'integra') }}</td><td style="width: 30%;">PRIMA</td><td>{{ $caja($afiliado === 'prima') }}</td></tr>
                <tr><td>PROFUTURO</td><td>{{ $caja($afiliado === 'profuturo') }}</td><td>HABITAT</td><td>{{ $caja($afiliado === 'habitat') }}</td></tr>
                <tr><td>HORIZONTE</td><td>{{ $caja(false) }}</td><td>ONP</td><td>{{ $caja($afiliado === 'onp') }}</td></tr>
            </table>
        </div>
        <div class="bloque" style="padding-bottom: 30px;">
            <div style="margin-top: 4px;">DECLARO HABER RECIBIDO EL BOLETÍN INFORMATIVO SOBRE LAS CARACTERÍSTICAS, DIFERENCIAS Y DEMÁS PECULIARIDADES DE LOS SISTEMAS PENSIONARIOS VIGENTES SPP-SNP.</div>
            <table class="fila" style="margin-top: 50px;">
                <tr><td style="width: 45%; text-align: right; padding-right: 14px;">Firma del trabajador</td><td style="border-bottom: 0.7px solid #111827;"></td><td style="width: 10%;"></td></tr>
            </table>
            <div style="text-align: center; margin-top: 30px;">
                <span class="lleno">{{ $d['lugar_firma'] ?: '..................' }}</span>, {{ $d['dia'] }} de {{ $d['mes'] }} de {{ $d['anio'] }}
            </div>
        </div>
    </div>
</div>
