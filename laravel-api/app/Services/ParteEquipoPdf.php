<?php

namespace App\Services;

use App\Models\Empresa;
use App\Models\EquipoParte;
use App\Models\EstadoPersonal;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** PDF del «Parte de equipo diario», como la hoja que se ve en pantalla. Se arma en memoria: no se guarda. */
class ParteEquipoPdf
{
    /** Hasta cuántas líneas las actividades y los tiempos van uno al lado del otro. */
    private const AL_LADO = 18;

    public function descargar(EquipoParte $parte): Response
    {
        $pdf = Pdf::loadHTML($this->html($parte))->setPaper('a4')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);
        $nombre = Str::slug("parte-{$parte->numero}-{$parte->equipo_codigo}-{$parte->fecha->toDateString()}-{$parte->turno}").'.pdf';

        return response($dompdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"$nombre\"", 'Cache-Control' => 'no-store, private, max-age=0']);
    }

    public function html(EquipoParte $parte): string
    {
        $empresa = Empresa::findOrFail($parte->empresa_id);
        $p = json_decode(json_encode($parte->fresh()->hoja()), true); // lo mismo que recibe la pantalla
        $pesado = $p['tipo'] === 'pesado';

        return view('documentos.parte-equipo', [
            'p' => $p, 'empresa' => $empresa, 'logo' => ReporteListadoPdf::logoEnLinea($empresa), 'pesado' => $pesado,
            'conActividades' => $pesado || $p['actividades'] !== [],
            'alLado' => ($pesado || $p['actividades'] !== []) && max(count($p['actividades']), count($p['tiempos'])) <= self::AL_LADO,
            'resumen' => self::resumen($p, $pesado),
            'hm' => fn (?int $min) => $min ? intdiv($min, 60).':'.str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) : '',
            'dia' => fn (string $f) => date('d/m/Y', strtotime($f)),
            'cuando' => fn (string $en) => CarbonImmutable::parse($en)->setTimezone(EstadoPersonal::ZONA)->format('d/m/Y H:i'),
        ])->render();
    }

    /** Las mismas filas que filasHoras() en la pantalla: [texto, nota, valor, clase]. */
    private static function resumen(array $p, bool $pesado): array
    {
        $h = $p['horas'];
        $v = fn ($n) => $n === null ? '—' : "$n h";
        $asignadas = ['Horas asignadas', '', $v($h['asignadas']), ''];
        if (! $pesado) {
            return [$asignadas, ['Tiempo no productivo', '', $v($h['apagado']), '']];
        }

        return [
            $asignadas,
            ['Horas de horómetro', '', $v($p['total']), ''],
            ['Tiempo muerto con motor encendido', '', $v($h['encendido']), ''],
            ['Horas productivas', 'horómetro menos ese tiempo muerto', $v($h['productivas']), 'fuerte'],
            ['Tiempo muerto con motor apagado', 'aparte: no se resta del horómetro', $v($h['apagado']), ''],
            ['Diferencia con lo asignado', '', ($h['diferencia'] > 0 ? '+' : '').$v($h['diferencia']), $h['diferencia'] < 0 ? 'rojo' : ($h['diferencia'] > 0 ? 'verde' : '')],
        ];
    }
}
