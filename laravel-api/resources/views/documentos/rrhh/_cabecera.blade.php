{{-- Encabezado: logo de la empresa | título | código, versión y fecha de aprobación (Configuración de RRHH). --}}
<table class="cab">
    <tr>
        <td class="logo">
            @if ($logo)
                <img src="{{ $logo }}" alt="">
            @else
                <div class="rs">{{ $empresa->razon_social }}</div>
            @endif
        </td>
        <td class="tit">{{ $titulo }}</td>
        <td class="ctl">
            CÓDIGO: {{ $ctl['codigo'] ?? '' }}<br>
            Versión: {{ $ctl['version'] }}<br>
            Fecha Aprobación: {{ $ctl['fecha'] ?? '' }}
        </td>
    </tr>
</table>
