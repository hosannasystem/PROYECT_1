<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $r['titulo'] }}</title>
    <style>
        @page { margin: 20px 20px 34px 20px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5px; color: #1f2937; }
        .cabecera { width: 100%; border-bottom: 2px solid #002060; padding-bottom: 5px; margin-bottom: 6px; }
        .cabecera td { vertical-align: middle; }
        .logo img { max-width: 48px; max-height: 48px; }
        .iniciales { width: 46px; height: 31px; padding-top: 14px; text-align: center; background: #002060; color: #fff; font-size: 14px; font-weight: bold; }
        .empresa { font-size: 11px; font-weight: bold; color: #002060; }
        .datos { font-size: 7px; color: #4b5563; }
        .titulo { text-align: right; }
        .titulo h1 { font-size: 13px; margin: 0; color: #002060; }
        @include('documentos.partes.horometro-estilos')
    </style>
</head>
<body>
    <table class="cabecera">
        <tr>
            <td style="width: 54px;">@if ($logo)<div class="logo"><img src="{{ $logo }}" alt=""></div>@else<div class="iniciales">{{ mb_strtoupper(mb_substr($empresa->razon_social, 0, 2)) }}</div>@endif</td>
            <td><div class="empresa">{{ $empresa->razon_social }}</div><div class="datos">RUC {{ $empresa->ruc }} · {{ $empresa->direccion }}</div></td>
            <td class="titulo"><h1>{{ $r['titulo'] }}</h1><div class="datos">Impreso el {{ $fecha }}</div></td>
        </tr>
    </table>
    @include('documentos.partes.horometro')
</body>
</html>
