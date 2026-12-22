{{-- «Declaración jurada de domicilio» (Ley 28882). --}}
<div class="carta" style="font-size: 10.5px; line-height: 1.9; padding: 0 18px;">
    <div class="logo-solo">
        @if ($logo)<img src="{{ $logo }}" alt="">@else<span class="rs">{{ $empresa->razon_social }}</span>@endif
    </div>
    <h2 style="margin-top: 26px; font-size: 15px;">DECLARACIÓN JURADA DE DOMICILIO</h2>
    <div class="sub" style="font-size: 9.5px;">(LEY DE SIMPLIFICACIÓN DE LA CERTIFICACIÓN DOMICILIARIA)</div>

    <p style="text-align: justify;">
        Yo <span class="lleno">{{ $d['nombre'] }}</span>
        con Documento de identidad {{ $d['documento'] }} N.º <span class="lleno">{{ $f->numero_documento }}</span>, en pleno ejercicio de mis
        derechos ciudadanos y de conformidad con lo dispuesto en la Ley N.º 28882 de Simplificación de la Certificación Domiciliaria,
        en su artículo 1.º DECLARO BAJO JURAMENTO: que mi domicilio actual se encuentra ubicado en dirección/distrito/provincia/departamento:
    </p>
    <p><span class="lleno" style="display: block; min-height: 16px;">{{ $d['domicilio_completo'] }}</span></p>
    <p style="text-align: justify;">
        Realizo la presente declaración jurada manifestando que la información proporcionada es verdadera y autorizo la verificación de lo
        declarado. En caso de falsedad declaro haber incurrido en el delito contra la Fe Pública, falsificación de documentos (Artículo 427.º
        del Código Penal, en concordancia con el Artículo IV inciso 1.7) «Principio de Presunción de Veracidad» del Título Preliminar de la
        Ley del Procedimiento Administrativo General, Ley N.º 27444.
    </p>
    <p>En señal de conformidad firmo el presente documento.</p>

    <p style="text-align: right; margin-top: 60px;">
        <span class="lleno">{{ $d['lugar_firma'] ?: '..............................' }}</span>, {{ $d['dia'] }} de {{ $d['mes'] }} del {{ $d['anio'] }}
    </p>

    <table style="margin-top: 50px;">
        <tr>
            <td style="width: 60%; vertical-align: bottom;">
                <div style="width: 70%; border-top: 0.8px dotted #111827; text-align: center;">Firma</div>
                <div>NOMBRE: <b>{{ $d['nombre'] }}</b></div>
                <div>DNI: <b>{{ $f->numero_documento }}</b></div>
            </td>
            <td style="text-align: center; vertical-align: bottom;">
                <div class="huella" style="width: 90px; height: 100px;"></div>
                <div>Impresión Digital</div>
            </td>
        </tr>
    </table>
</div>
