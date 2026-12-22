{{-- Formatos de ingreso del trabajador, ya llenados (FichaTrabajadorPdf). Se arman en memoria: no se guardan. --}}
@php
    $v = fn ($x) => ($x === null || $x === '') ? '' : $x;
    $x = fn ($cond) => $cond ? 'X' : '';
    // Casilla con X o vacía (siempre del mismo ancho).
    $caja = fn ($cond, $clase = '') => new \Illuminate\Support\HtmlString('<span class="caja '.$clase.'">'.($cond ? 'X' : '&nbsp;').'</span>');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Formatos de ingreso — {{ $d['nombre'] }}</title>
    <style>
        @page { margin: 28px 34px 30px 34px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.4px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .salto { page-break-after: always; }
        /* Encabezado con logo | título | control del formato */
        .cab td { border: 0.8px solid #6b7280; vertical-align: middle; }
        .cab .logo { width: 22%; text-align: center; padding: 4px; }
        .cab .logo img { max-width: 110px; max-height: 42px; }
        .cab .logo .rs { font-size: 7px; font-weight: bold; }
        .cab .tit { text-align: center; font-size: 10px; font-weight: bold; background: #f3f4f6; }
        .cab .ctl { width: 20%; text-align: center; font-size: 6.4px; line-height: 1.45; }
        /* Tablas de la ficha */
        .t { margin-top: 7px; table-layout: fixed; }
        .t td, .t th { border: 0.6px solid #6b7280; padding: 1.6px 3px; vertical-align: top; word-wrap: break-word; }
        .t th { background: #d9d9d9; font-weight: bold; text-align: center; font-size: 6.8px; }
        .t .sec { background: #bfbfbf; font-weight: bold; font-size: 7.6px; text-align: left; }
        .t .et { background: #e5e7eb; font-weight: bold; font-size: 6.6px; }
        .t .val { height: 10px; font-size: 7.6px; }
        .t .c { text-align: center; }
        .t .mk { text-align: center; font-weight: bold; }
        .nota { font-size: 6.6px; color: #374151; }
        /* Casilla para marcar: letra de ancho fijo para que la X quede centrada */
        .caja { font-family: 'DejaVu Sans Mono', monospace; border: 0.8px solid #111827; padding: 0 2px; font-weight: bold; }
        .caja.grande { font-size: 15px; padding: 3px 8px; }
        .firmas { margin-top: 34px; table-layout: fixed; }
        .firmas td { text-align: center; vertical-align: bottom; padding: 0 10px; }
        .linea { border-top: 0.7px solid #111827; padding-top: 2px; font-weight: bold; font-size: 7px; }
        .huella { width: 64px; height: 74px; border: 0.8px solid #111827; margin: 0 auto; }
        /* Formatos tipo carta (pensionario y declaraciones) */
        .carta { font-size: 10px; line-height: 1.7; }
        .carta h2 { text-align: center; font-size: 13px; margin: 6px 0 2px 0; }
        .carta .sub { text-align: center; font-size: 9px; margin-bottom: 16px; }
        .lleno { border-bottom: 0.7px dotted #111827; font-weight: bold; padding: 0 1px; }
        .marco { border: 1px solid #111827; padding: 10px 16px; }
        .marco .bloque { border-bottom: 1px solid #111827; padding: 6px 0 8px 0; }
        .marco .bloque:last-child { border-bottom: none; }
        .rot { font-weight: bold; text-decoration: underline; }
        .fila td { padding: 1.5px 0; vertical-align: bottom; }
        .rayado { border-bottom: 0.7px solid #111827; font-weight: bold; padding-left: 3px; }
        .logo-solo img { max-width: 120px; max-height: 44px; }
        .logo-solo .rs { font-size: 9px; font-weight: bold; }
    </style>
</head>
<body>
@foreach ($tipos as $tipo)
    <div class="{{ $loop->last ? '' : 'salto' }}">
        @include('documentos.rrhh.'.$tipo, ['ctl' => $formatos[$tipo]])
    </div>
@endforeach
</body>
</html>
