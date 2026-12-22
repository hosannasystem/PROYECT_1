{{-- «Declaración jurada de ingresos de renta de quinta categoría». --}}
<div class="carta" style="font-size: 11px; line-height: 1.9; padding: 0 30px;">
    <div class="logo-solo">
        @if ($logo)<img src="{{ $logo }}" alt="">@else<span class="rs">{{ $empresa->razon_social }}</span>@endif
    </div>
    <h2 style="margin-top: 30px; font-size: 13px; text-decoration: underline;">DECLARACIÓN JURADA DE INGRESOS DE<br>RENTA DE QUINTA CATEGORÍA</h2>

    <p style="text-align: justify; margin-top: 34px;">
        Yo <span class="lleno">{{ $d['nombre'] }}</span>, identificado (a) con {{ $d['documento'] }} N.º
        <span class="lleno">{{ $f->numero_documento }}</span>, domiciliado (a) en <span class="lleno">{{ $d['domicilio_completo'] ?: '..............................................................' }}</span>,
        mediante la presente declaro:
    </p>

    <table style="margin: 18px 0;">
        <tr>
            <td style="width: 50%;">SÍ &nbsp; {{ $caja($f->quinta_ingresos === true, 'grande') }}</td>
            <td>NO &nbsp; {{ $caja($f->quinta_ingresos === false, 'grande') }}</td>
        </tr>
    </table>

    <p>Haber recibido ingresos y Retenciones de Quinta Categoría, en el periodo {{ $d['anio'] }} (año en curso).</p>
    <p style="text-align: justify;">
        Comprometiéndome a presentar el Certificado de Renta 5ta. Categoría al momento de la firma de contrato, asumiendo la total
        responsabilidad en caso de no hacerlo.
    </p>

    <p style="margin-top: 26px;"><span class="lleno">{{ $d['lugar_firma'] ?: '....................' }}</span>, {{ $d['dia'] }} de {{ $d['mes'] }} de {{ $d['anio'] }}</p>

    <table style="margin-top: 50px;">
        <tr>
            <td style="width: 55%; vertical-align: bottom;">
                <div style="width: 75%; border-top: 0.8px solid #111827;"></div>
                <div>{{ $d['documento'] }} <b>{{ $f->numero_documento }}</b></div>
            </td>
            <td style="text-align: center; vertical-align: bottom;">
                <div class="huella" style="width: 90px; height: 100px; border-radius: 10px;"></div>
            </td>
        </tr>
    </table>

    <p style="margin-top: 60px; text-align: justify;">
        Nota: En caso de haber percibido ingresos, deberá adjuntar copia del certificado de impuesto a la renta correspondiente al año en curso.
    </p>
</div>
