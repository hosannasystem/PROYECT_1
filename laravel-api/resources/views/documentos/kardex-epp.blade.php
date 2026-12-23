{{-- Kardex de entrega de EPP (KardexEppPdf): un folio por hoja. Se arma en memoria: no se guarda. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Kardex de EPP — {{ $p['nombre_completo'] }}</title>
    <style>
        @page { margin: 24px 26px 34px 26px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 7px; color: #111827; }
        table { border-collapse: collapse; width: 100%; }
        .salto { page-break-after: always; }
        .cab td { border: 0.8px solid #6b7280; vertical-align: middle; }
        .cab .logo { width: 20%; text-align: center; padding: 4px; }
        .cab .logo img { max-width: 120px; max-height: 44px; }
        .cab .logo .rs { font-size: 8px; font-weight: bold; }
        .cab .tit { text-align: center; font-size: 13px; font-weight: bold; background: #f3f4f6; }
        .cab .ctl { width: 20%; text-align: center; font-size: 7px; line-height: 1.5; }
        .datos { margin-top: 8px; table-layout: fixed; }
        .datos td { border: 0.6px solid #6b7280; padding: 3px 4px; font-size: 7.5px; word-wrap: break-word; }
        .datos .et { background: #e5e7eb; font-weight: bold; font-size: 6.8px; }
        .datos .folio { background: #46b1e1; font-weight: bold; }
        .datos .num { font-weight: bold; font-size: 11px; text-align: center; }
        .k { margin-top: 8px; table-layout: fixed; }
        .k th, .k td { border: 0.6px solid #475569; padding: 3px 1px; text-align: center; word-wrap: break-word; }
        .k th { background: #46b1e1; font-weight: bold; font-size: 5.8px; }
        .k th.cargo { font-size: 7.5px; }
        .k td { height: 13px; font-size: 6.4px; }
        .k .desc { text-align: left; padding-left: 3px; }
        .k .g { border-left: 1.4px solid #1e293b; }
        .k thead { display: table-header-group; }
        .k tr { page-break-inside: avoid; }
        .pie { margin-top: 6px; font-size: 6.4px; color: #6b7280; }
    </style>
</head>
<body>
@foreach ($folios as $folio)
    <div class="{{ $loop->last ? '' : 'salto' }}">
        @include('documentos.rrhh._cabecera')

        <table class="datos">
            <tr>
                <td class="et" style="width: 10%;">RAZÓN SOCIAL</td><td style="width: 34%;">{{ $empresa->razon_social }}</td>
                <td class="et" style="width: 7%;">RUC</td><td style="width: 13%;">{{ $empresa->ruc }}</td>
                <td class="et" style="width: 8%;">PROYECTO</td><td>{{ $obra->codigo }} — {{ $obra->nombre }}</td>
            </tr>
            <tr>
                <td class="et">NOMBRES Y APELLIDOS</td><td>{{ $p['nombre_completo'] }}</td>
                <td class="et">DNI</td><td>{{ $p['dni'] }}</td>
                <td class="et">CARGO</td><td>{{ $p['cargo'] }}</td>
            </tr>
            <tr>
                <td class="folio" colspan="1">NÚMERO DE FOLIO</td><td class="num" colspan="5" style="text-align: left;">{{ $folio->numero }}</td>
            </tr>
        </table>

        <table class="k">
            <thead>
                <tr>
                    <th rowspan="3" style="width: 3%;">ÍTEM</th>
                    <th rowspan="3" style="width: 16%;">DESCRIPCIÓN</th>
                    <th colspan="{{ $max * 3 }}" class="g cargo">CARGO DE ENTREGA</th>
                </tr>
                <tr>
                    @for ($n = 1; $n <= $max; $n++)<th colspan="3" class="g">{{ $n }}</th>@endfor
                </tr>
                <tr>
                    @for ($n = 1; $n <= $max; $n++)<th class="g" style="width: 4.8%;">FECHA</th><th style="width: 4.6%;">CONDICIÓN</th><th style="width: 4.1%;">N.º VALE</th>@endfor
                </tr>
            </thead>
            <tbody>
                @forelse ($folio->items as $i => $item)
                    @php $entregas = $item->entregas->keyBy('numero'); @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td class="desc">{{ $item->descripcion }}</td>
                        @for ($n = 1; $n <= $max; $n++)
                            @php $e = $entregas->get($n); @endphp
                            <td class="g">{{ $e?->fecha->format('d/m/Y') }}</td><td>{{ $e?->condicion }}</td><td>{{ $e?->vale }}</td>
                        @endfor
                    </tr>
                @empty
                    <tr><td colspan="{{ $max * 3 + 2 }}">Este folio no tiene EPP.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="pie">Impreso el {{ $fecha }}</div>
    </div>
@endforeach
</body>
</html>
