<?php

namespace App\Services;

use App\Models\Cronograma;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * El «Reporte diario» en PDF y Excel con el formato de la obra, y el resumen
 * del mes en Excel. Se arman al pedirlos, sin montos. De dónde sale cada parte:
 * - Staff: los empleados que asistieron ese día según el tareo.
 * - Mano de obra y equipos: las horas del APU y las reales del propio reporte.
 * - Insumos y herramientas: ConsumoReporteDiario, con el saldo en campo a la
 *   fecha del reporte.
 * - Lo que el sistema no lleva (mano de obra indirecta, vehículos de staff,
 *   horas inoperativas y stand by) sale con guion, para completarlo a mano.
 * - Fotos: solo salen antes de aprobar y en el PDF que va por correo; después
 *   se borran del servidor y queda su título.
 * - Firmas: el nombre de cada área de la obra, con espacio para firmar.
 */
class ReporteDiarioDocumento
{
    private const ESTADOS = ['borrador' => 'BORRADOR', 'enviado' => 'POR REVISAR', 'observado' => 'OBSERVADO', 'aprobado' => 'APROBADO'];

    private const INDIRECTA = ['Mecánico', 'Electricista', 'Lubricador', 'Llantero', 'Asistente de equipos'];

    /** Quiénes firman: cómo sale => áreas de la obra donde se busca su nombre. */
    private const FIRMAS = [
        'RESIDENTE DE OBRA' => [AlcanceStock::AREA_RESIDENTE], 'CONTROL DE CALIDAD' => ['Control de calidad'], 'TOPÓGRAFO - CADISTA' => ['Topografía'],
        'SUPERVISOR SSOMA' => ['SSOMA'], 'CONTROL DE PROYECTOS' => ['Control de proyecto', 'Oficina técnica'], 'SUPERVISIÓN' => [],
    ];

    // ───────────────────────── Los datos ─────────────────────────

    /** @return array<string, mixed> */
    public static function datos(Proyecto $proyecto, string $fecha): array
    {
        $dia = ReportesDiarios::dia($proyecto, $fecha);
        abort_unless($dia['reporte'], 404, 'Ese día no tiene reporte.');
        $r = ReporteDiario::findOrFail($dia['reporte']['id']);
        $turno = DB::table('rrhh_turnos')->whereIn('proyecto_id', self::obras($proyecto))->where('activo', true)
            ->orderByRaw('proyecto_id = ? DESC', [$proyecto->id])->orderBy('orden')->first(['nombre', 'ingreso', 'salida']);

        return [
            'empresa' => Empresa::findOrFail($proyecto->empresa_id), 'proyecto' => $proyecto, 'fecha' => $r->fecha->format('d/m/Y'),
            'codigo' => "{$proyecto->codigo}-RD", 'numero' => ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', '<=', $fecha)->count(),
            'estado' => self::ESTADOS[$r->estado],
            'aprobado' => $r->estado === ReporteDiario::APROBADO ? $r->revisado_en?->timezone('America/Lima')->format('d/m/Y') : null,
            'turno' => $turno ? Str::ucfirst(mb_strtolower($turno->nombre)) : '—',
            'horario' => $turno ? substr($turno->ingreso, 0, 5).' - '.substr($turno->salida, 0, 5) : '—',
            'staff' => self::staff($proyecto, $fecha), 'indirecta' => self::INDIRECTA,
            'mano_obra' => self::horas($r, 'mano_obra'), 'equipos' => self::horas($r, 'equipo'),
            'partidas' => self::partidas($proyecto, collect($dia['partidas'])->whereNotNull('hoy')->keyBy('id')),
            'personal' => PersonalReporteDiario::delDia($r), 'cuadrillas' => PersonalReporteDiario::cuadrillas($r),
            'consumo' => ConsumoReporteDiario::delDia($proyecto, $r),
            'fotos' => DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->orderBy('id')->get(['titulo', 'ruta'])->all(),
            'aviso_fotos' => $r->estado === ReporteDiario::APROBADO && $r->correo_en ? "Las fotos se enviaron por correo a {$r->correos} el {$r->correo_en->timezone('America/Lima')->format('d/m/Y H:i')}; no se guardan en el sistema." : null,
            'comentarios' => [...array_map(fn ($c) => ['titulo' => $c['titulo'], 'texto' => $c['texto'], 'autor' => $c['autor']], $dia['comentarios']), ['titulo' => 'Supervisión', 'texto' => null, 'autor' => null]],
            'firmas' => self::firmas($proyecto),
        ];
    }

    /** La obra y, si es un adicional, también la principal. @return list<int> */
    private static function obras(Proyecto $proyecto): array
    {
        return array_values(array_filter([$proyecto->id, $proyecto->proyecto_padre_id]));
    }

    /** @return list<array{cargo: string, total: int, horas: float}> */
    private static function staff(Proyecto $proyecto, string $fecha): array
    {
        return DB::table('tareo_dias as d')->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')->join('tareos as t', 't.id', '=', 'tt.tareo_id')
            ->where('t.proyecto_id', $proyecto->proyecto_padre_id ?? $proyecto->id)->whereNotNull('tt.empleado_id')->whereDate('d.fecha', $fecha)
            ->whereIn('d.rrhh_leyenda_tareo_id', HistorialTrabajador::letras($proyecto->empresa_id)[0])
            ->groupBy('tt.cargo')->orderBy('tt.cargo')->selectRaw('tt.cargo, COUNT(DISTINCT tt.empleado_id) total, SUM(d.horas) horas')->get()
            ->map(fn ($f) => ['cargo' => $f->cargo ?? 'STAFF', 'total' => (int) $f->total, 'horas' => (float) $f->horas])->all();
    }

    /**
     * Las horas por cargo o equipo; el que es detalle de otro va debajo de él y lo dice: sus horas cuentan contra las de ese.
     *
     * @return Collection<int, object> {tipo, descripcion, apu, reales}
     */
    private static function conDetalles(Builder $horas): Collection
    {
        $filas = $horas->get(['presupuesto_partida_id as partida', 'tipo', 'clave', 'descripcion', 'horas_apu', 'horas']);
        $originales = HorasApu::originales($filas->pluck('partida')->unique());

        return $filas->each(fn ($f) => $f->de = $originales["{$f->partida}|{$f->clave}"] ?? null)->groupBy(fn ($f) => "{$f->clave}|{$f->de}")
            ->map(fn (Collection $g) => (object) ['tipo' => $g[0]->tipo, 'de' => $g[0]->de, 'nombre' => $g->min('descripcion'), 'descripcion' => $g->min('descripcion').($g[0]->de === null ? '' : " (detalle de {$g[0]->de})"),
                'apu' => $g->reduce(fn ($s, $f) => bcadd($s, $f->horas_apu, 2), '0'), 'reales' => $g->reduce(fn ($s, $f) => bcadd($s, $f->horas, 2), '0')])
            ->sortBy([['tipo', 'desc'], fn ($a, $b) => [$a->de ?? $a->nombre, $a->de !== null, $a->nombre] <=> [$b->de ?? $b->nombre, $b->de !== null, $b->nombre]])->values();
    }

    /** Horas del día por cargo o equipo, sumando sus partidas. @return list<array{descripcion: string, apu: float, reales: float}> */
    private static function horas(ReporteDiario $r, string $tipo): array
    {
        return self::conDetalles(DB::table('reporte_diario_horas')->where('reporte_diario_id', $r->id)->where('tipo', $tipo))
            ->map(fn ($f) => ['descripcion' => $f->descripcion, 'apu' => (float) $f->apu, 'reales' => (float) $f->reales])->all();
    }

    /**
     * Las partidas pedidas con sus títulos encima. Los números van como texto exacto.
     *
     * @param  Collection<int, array<string, mixed>>  $con  id => ['anterior', 'hoy', …]
     * @return list<array<string, mixed>>
     */
    private static function partidas(Proyecto $proyecto, Collection $con): array
    {
        [$filas, $titulos, $grupo] = [[], [], ''];
        foreach (Cronograma::presupuesto($proyecto)->partidas()->orderBy('orden')->get() as $p) {
            $titulos = array_filter($titulos, fn ($n) => $n < $p->nivel, ARRAY_FILTER_USE_KEY);
            if ($p->nivel === 1) {
                $grupo = "{$p->item}. {$p->descripcion}";
            }
            $base = ['grupo' => $grupo, 'item' => $p->item, 'nivel' => $p->nivel, 'descripcion' => $p->descripcion];
            if ($p->es_titulo) {
                $titulos[$p->nivel] = $base + ['titulo' => true];

                continue;
            }
            if (! $con->has($p->id)) {
                continue;
            }
            array_push($filas, ...array_values($titulos)); // cada título sale una sola vez
            $titulos = [];
            $x = $con[$p->id];
            $acumulado = bcadd($x['anterior'], $x['hoy'], 4);
            $filas[] = $base + ['titulo' => false, 'id' => $p->id, 'unidad' => $p->unidad, 'metrado' => $p->metrado, 'anterior' => $x['anterior'], 'actual' => $x['hoy'],
                'acumulado' => $acumulado, 'avance' => bccomp((string) $p->metrado, '0', 4) > 0 ? (float) $acumulado / (float) $p->metrado : null, 'saldo' => bcsub((string) $p->metrado, $acumulado, 4)];
        }

        return $filas;
    }

    /** @return list<array{area: string, nombre: ?string}> */
    public static function firmas(Proyecto $proyecto): array
    {
        $gente = Empleado::whereIn('proyecto_id', self::obras($proyecto))->where('activo', true)->where('digitador', false)->with('area')
            ->orderByRaw('proyecto_id = ? DESC', [$proyecto->id])->orderBy('id')->get();

        return array_map(fn ($area, $nombres) => ['area' => $area, 'nombre' => ($e = $gente->first(fn ($e) => in_array($e->area?->nombre, $nombres, true))) ? mb_strtoupper($e->nombre_completo) : null],
            array_keys(self::FIRMAS), self::FIRMAS);
    }

    /** «1,234.5»: sin ceros de más. */
    public static function numero(string|float|null $n): string
    {
        return $n === null ? '' : preg_replace('/\.?0+$/', '', number_format((float) $n, 4));
    }

    private static function nombre(Proyecto $proyecto, string $que): string
    {
        return Str::slug("reporte-diario-{$proyecto->codigo}-$que");
    }

    // ───────────────────────── PDF ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function pdf(Proyecto $proyecto, string $fecha): array
    {
        $pdf = Pdf::loadHTML(self::html($proyecto, $fecha))->setPaper('a4')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 92, $canvas->get_height() - 22, 'Página {PAGE_NUM} de {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 6.5, [0.4, 0.4, 0.4]);

        return ['nombre' => self::nombre($proyecto, $fecha).'.pdf', 'contenido' => $dompdf->output()];
    }

    public static function html(Proyecto $proyecto, string $fecha): string
    {
        $d = self::datos($proyecto, $fecha);
        $d['fotos'] = array_map(fn ($f) => ['titulo' => $f->titulo, 'imagen' => $f->ruta && ($x = Storage::disk('local')->get($f->ruta)) ? 'data:image/jpeg;base64,'.base64_encode($x) : null], $d['fotos']);

        return view('documentos.reporte-diario', $d + ['logo' => ReporteListadoPdf::logoEnLinea($d['empresa']), 'n' => self::numero(...)])->render();
    }

    // ───────────────────────── Excel del día ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function excel(Proyecto $proyecto, string $fecha): array
    {
        $d = self::datos($proyecto, $fecha);
        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Cambria')->setSize(10);
        $h = $libro->getActiveSheet()->setTitle('RD_'.str_replace('/', '-', $d['fecha']))->setShowGridlines(false);
        foreach (['A' => 2, 'B' => 16, 'C' => 13.8, 'D' => 20.1, 'E' => 16.7, 'F' => 10.9, 'G' => 12, 'H' => 3.7, 'I' => 8.2, 'J' => 7.7, 'K' => 10, 'L' => 12, 'M' => 14, 'N' => 15.4, 'O' => 14.9, 'P' => 15.1] as $c => $ancho) {
            $h->getColumnDimension($c)->setWidth($ancho);
        }
        // Cabecera
        foreach (range(2, 5) as $f) {
            $h->getRowDimension($f)->setRowHeight(19);
        }
        self::pon($h, 'B2:D5', '', centro: true);
        self::logo($h, $d['empresa']);
        self::pon($h, 'E2:N5', 'REPORTE DIARIO DE OBRA', negrita: true, centro: true);
        $h->getStyle('E2')->getFont()->setSize(20);
        self::pon($h, 'O2:P2', $d['codigo'], negrita: true, centro: true);
        foreach ([[3, 'Revisión', '1'], [4, 'Fecha aprob.', $d['aprobado'] ?? '-'], [5, 'Estado', $d['estado']]] as [$f, $t, $v]) {
            self::pon($h, "O$f", $t);
            self::pon($h, "P$f", $v, centro: true);
        }
        foreach ([[7, 7, 'Subcontratista', $d['empresa']->razon_social], [8, 8, 'Contrato', $proyecto->numero_contrato ?? '—'], [9, 10, 'Proyecto', $proyecto->nombre]] as [$a, $b, $t, $v]) {
            self::pon($h, $a === $b ? "B$a" : "B$a:B$b", $t, negrita: true, fondo: 'D9D9D9');
            self::pon($h, "C$a:M$b", $v);
        }
        foreach ([[7, 'Fecha', $d['fecha']], [8, 'Reporte N°', $d['numero']], [9, 'Turno', $d['turno']], [10, 'De', $d['horario']]] as [$f, $t, $v]) {
            self::pon($h, "N$f", $t, negrita: true, fondo: 'D9D9D9');
            self::pon($h, "O$f:P$f", $v, centro: true);
        }

        // 1 y 2 a la izquierda; 3, 4 y 5 a la derecha
        $f = self::cuadro($h, 12, '1. STAFF', ['B:E' => 'Cargo', 'F' => 'Total', 'G' => 'Total HH'], array_map(fn ($x) => [$x['cargo'], $x['total'], $x['horas']], $d['staff']), 'Sub total staff');
        $izq = self::cuadro($h, $f + 1, '2. MANO DE OBRA', ['B:E' => 'Descripción', 'F' => 'HH APU', 'G' => 'HH reales'], array_map(fn ($x) => [$x['descripcion'], $x['apu'], $x['reales']], $d['mano_obra']), 'Sub total mano de obra');
        $f = self::cuadro($h, 12, '3. MANO DE OBRA INDIRECTA', ['I:N' => 'Descripción', 'O' => 'Total', 'P' => 'Total HH'], array_map(fn ($x) => [$x, '-', '-'], $d['indirecta']));
        $f = self::cuadro($h, $f + 1, '4. VEHÍCULO DE TRANSPORTE DE STAFF', ['I:N' => 'Descripción', 'O' => 'Total', 'P' => 'Total HM'], [['', '-', '-']]);
        $der = self::cuadro($h, $f + 1, '5. EQUIPOS DIRECTOS EN OBRA', ['I:L' => 'Descripción', 'M' => 'HM APU', 'N' => 'HM opera (reales)', 'O' => 'HM inopera', 'P' => 'HM stand by'],
            array_map(fn ($x) => [$x['descripcion'], $x['apu'], $x['reales'], '-', '-'], $d['equipos']), 'Total');

        // 6.1
        $f = max($izq, $der) + 1;
        self::titulo($h, $f++, '6. ACTIVIDADES DIARIAS');
        self::titulo($h, $f++, '6.1. PARTIDAS CONTRACTUALES');
        $cab = ['B' => 'GRUPO DE PARTIDA', 'C' => 'PARTIDA', 'D:I' => 'DESCRIPCIÓN', 'J' => 'Und', 'K' => 'Metrado base', 'L' => 'Metrado anterior', 'M' => 'Metrado actual', 'N' => 'Metrado acumulado', 'O' => '% avance total', 'P' => 'Saldo'];
        foreach ($cab as $c => $t) {
            self::pon($h, self::rango($c, $f), $t, negrita: true, centro: true, fondo: 'D9D9D9');
        }
        $h->getRowDimension($f)->setRowHeight(30);
        foreach ($d['partidas'] as $x) {
            $f++;
            foreach (['B' => $x['grupo'], 'C' => $x['item'], 'D:I' => str_repeat('   ', $x['nivel'] - 1).$x['descripcion'], 'J' => $x['unidad'] ?? ''] as $c => $v) {
                self::pon($h, self::rango($c, $f), $v, negrita: $x['titulo'], centro: $c === 'J');
            }
            $h->getStyle("B$f")->getFont()->setSize(8);
            $h->getRowDimension($f)->setRowHeight(14 * max(1, (int) ceil(mb_strlen($x['descripcion']) / 62), (int) ceil(mb_strlen($x['grupo']) / 18)));
            foreach ($x['titulo'] ? array_fill_keys(range('K', 'P'), '') : ['K' => (float) $x['metrado'], 'L' => (float) $x['anterior'], 'M' => (float) $x['actual'], 'N' => "=L$f+M$f", 'O' => "=IF(K$f=0,\"\",N$f/K$f)", 'P' => "=K$f-N$f"] as $c => $v) {
                self::pon($h, "$c$f", $v, formula: true);
                $h->getStyle("$c$f")->getNumberFormat()->setFormatCode($c === 'O' ? '0.00%' : '#,##0.00##');
            }
        }
        if (! $d['partidas']) {
            self::pon($h, 'B'.(++$f).":P$f", 'Sin partidas', centro: true);
        }

        // 6.2
        $f += 2;
        self::titulo($h, $f++, '6.2. PANEL FOTOGRÁFICO');
        foreach (array_chunk($d['fotos'], 3) as $k => $tres) {
            $h->getRowDimension($f)->setRowHeight(array_filter(array_column($tres, 'ruta')) ? 232 : 15);
            foreach (['B:E' => 466, 'F:L' => 452, 'M:P' => 416] as $c => $ancho) { // ancho en píxeles, para centrar la foto
                $i = ['B' => 0, 'F' => 1, 'M' => 2][$c[0]];
                $x = $tres[$i] ?? null;
                self::pon($h, self::rango($c, $f), '');
                self::pon($h, self::rango($c, $f + 1), $x ? 'Figura N° '.($k * 3 + $i + 1).': '.($x->titulo ?? 'sin título') : '', centro: true);
                if ($x?->ruta && Storage::disk('local')->exists($x->ruta)) {
                    $img = (new Drawing)->setPath(Storage::disk('local')->path($x->ruta))->setCoordinates($c[0].$f)->setOffsetY(5);
                    $img->setResizeProportional(true)->setWidthAndHeight(400, 296);
                    self::centrar($h, $img, $c[0], intdiv($ancho - $img->getWidth(), 2));
                    $img->setWorksheet($h);
                }
            }
            $h->getRowDimension($f + 1)->setRowHeight(42);
            $f += 2;
        }
        if (! $d['fotos'] || $d['aviso_fotos']) {
            self::pon($h, "B$f:P$f", $d['fotos'] ? $d['aviso_fotos'] : 'Sin fotos', centro: true);
            $f++;
        }

        // 6.3 a 6.6
        $f++;
        self::titulo($h, $f++, "6.3. INSUMOS CONSUMIDOS (entregado, consumido total y saldo en campo hasta el {$d['fecha']})");
        $f = self::filas($h, $f, ['B' => 'PARTIDA', 'C:E' => 'INSUMO', 'F:G' => 'N.° de vale', 'H:I' => 'Und', 'J:K' => 'Según APU', 'L' => 'Consumido hoy', 'M' => 'Diferencia', 'N' => 'Entregado con vales', 'O' => 'Consumido total', 'P' => 'Saldo en campo'],
            array_map(fn ($x) => [$x['item'], $x['descripcion'], $x['vales'], $x['unidad'], $x['apu'], $x['cantidad'], $x['diferencia'], $x['entregado'], $x['total'], $x['saldo']], $d['consumo']['insumos']), 4, 'Sin insumos');
        $f++;
        self::titulo($h, $f++, '6.4. HERRAMIENTAS MANUALES');
        $f = self::filas($h, $f, ['B' => 'PARTIDA', 'C:N' => 'HERRAMIENTA', 'O:P' => 'Cantidad'], array_map(fn ($x) => [$x['item'], $x['nombre'], $x['cantidad']], $d['consumo']['herramientas']), 2, 'Sin herramientas');

        $f++;
        self::titulo($h, $f++, '6.5. PERSONAL POR PARTIDA');
        $f = self::filas($h, $f, ['B' => 'PARTIDA', 'C:E' => 'CARGO', 'F:N' => 'NOMBRE', 'O:P' => 'Horas'], array_map(fn ($x) => array_values($x), $d['personal']), 3, 'Sin nombres');

        $f++;
        self::titulo($h, $f++, '6.6. CUADRILLA POR PARTIDA');
        $f = self::filas($h, $f, ['B' => 'PARTIDA', 'C:E' => 'CARGO', 'F:K' => 'MOTIVO DEL REFUERZO', 'L' => 'Cuadrilla APU', 'M' => 'Cuadrilla real', 'N' => 'Refuerzo', 'O:P' => 'HH reales'],
            array_map(fn ($x) => [$x['item'], $x['cargo'], $x['motivo'] ?? '', $x['apu'], $x['real'], $x['refuerzo'], $x['horas']], $d['cuadrillas']), 3, 'Sin cuadrilla real');

        // 7 a 11
        foreach ($d['comentarios'] as $i => $c) {
            $f++;
            self::titulo($h, $f++, ($i + 7).'. COMENTARIOS DE '.mb_strtoupper($c['titulo']));
            self::pon($h, "B$f:P$f", $c['texto'] ?? '', arriba: true);
            $lineas = array_sum(array_map(fn ($l) => max(1, (int) ceil(mb_strlen($l) / 165)), explode("\n", $c['texto'] ?? '')));
            $h->getRowDimension($f)->setRowHeight(min(409, 14 * max(4, $lineas + 1)));
            $f++;
        }

        // 12
        $f++;
        self::titulo($h, $f++, '12. FIRMAS');
        foreach (array_chunk($d['firmas'], 3) as $tres) {
            $h->getRowDimension($f + 1)->setRowHeight(58);
            foreach (['B:E', 'F:L', 'M:P'] as $i => $c) {
                self::pon($h, self::rango($c, $f), $tres[$i]['area'], negrita: true, centro: true, fondo: 'D9D9D9');
                self::pon($h, self::rango($c, $f + 1), '');
                self::pon($h, self::rango($c, $f + 2), $tres[$i]['nombre'] ?? 'Nombre:', centro: $tres[$i]['nombre'] !== null);
                self::pon($h, self::rango($c, $f + 3), "Fecha: {$d['fecha']}", centro: true);
            }
            $f += 4;
        }
        $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)->setPrintArea("A1:P$f");
        self::pie($h);

        return self::archivo($libro, self::nombre($proyecto, $fecha));
    }

    // ───────────────────────── Excel del mes ─────────────────────────

    /** Partidas ejecutadas, metrados por día y horas del mes. Solo cuentan los reportes aprobados. @return array{nombre: string, contenido: string} */
    public static function excelMes(Proyecto $proyecto, string $mes): array
    {
        $desde = CarbonImmutable::parse("$mes-01");
        $hasta = $desde->endOfMonth()->toDateString();
        $reportes = ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', '<=', $hasta)->orderBy('fecha')->get();
        $aprobados = $reportes->where('estado', ReporteDiario::APROBADO);
        $delMes = $aprobados->filter(fn ($r) => $r->fecha->toDateString() >= $desde->toDateString());
        $faltan = $reportes->filter(fn ($r) => $r->estado !== ReporteDiario::APROBADO)->map(fn ($r) => $r->fecha->format('d/m/Y'));
        $x = DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')->whereIn('r.id', $aprobados->pluck('id'))
            ->get(['x.presupuesto_partida_id as id', 'x.metrado', 'r.fecha']);
        $suma = fn (Collection $g) => $g->reduce(fn ($t, $m) => bcadd($t, $m->metrado, 4), '0.0000');
        $filas = self::partidas($proyecto, $x->groupBy('id')->map(function (Collection $g) use ($suma, $desde) {
            [$antes, $en] = $g->partition(fn ($m) => substr($m->fecha, 0, 10) < $desde->toDateString());

            return ['anterior' => $suma($antes), 'hoy' => $suma($en)];
        }));

        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Cambria')->setSize(10);
        $sub = ["OBRA: {$proyecto->codigo} — {$proyecto->nombre}", 'MES: '.mb_strtoupper($desde->locale('es')->isoFormat('MMMM YYYY'))." · Reportes aprobados en el mes: {$delMes->count()}",
            $faltan->isEmpty() ? 'Todos los reportes hasta fin de mes están aprobados.' : 'NO incluye los reportes sin aprobar: '.$faltan->implode(', ')];

        $h = $libro->getActiveSheet()->setTitle('Partidas ejecutadas');
        $f = self::encabezado($h, 'PARTIDAS EJECUTADAS', $sub, ['GRUPO DE PARTIDA' => 30, 'PARTIDA' => 14, 'DESCRIPCIÓN' => 60, 'UND' => 7, 'METRADO BASE' => 13, 'ANTERIOR AL MES' => 13, 'DEL MES' => 13, 'ACUMULADO' => 13, '% AVANCE' => 11, 'SALDO' => 13]);
        foreach ($filas as $p) {
            $f++;
            foreach ([$p['grupo'], $p['item'], str_repeat('   ', $p['nivel'] - 1).$p['descripcion'], $p['unidad'] ?? '',
                ...($p['titulo'] ? ['', '', '', '', '', ''] : [(float) $p['metrado'], (float) $p['anterior'], (float) $p['actual'], "=F$f+G$f", "=IF(E$f=0,\"\",H$f/E$f)", "=E$f-H$f"])] as $i => $v) {
                $c = Coordinate::stringFromColumnIndex($i + 1).$f;
                self::pon($h, $c, $v, negrita: $p['titulo'], formula: $i > 3);
                $i > 3 && $h->getStyle($c)->getNumberFormat()->setFormatCode($i === 8 ? '0.00%' : '#,##0.00##');
            }
        }

        $dias = $delMes->map(fn ($r) => $r->fecha->toDateString())->values()->all();
        $h = $libro->createSheet()->setTitle('Metrado por día');
        $f = self::encabezado($h, 'METRADO POR DÍA', $sub, ['PARTIDA' => 14, 'DESCRIPCIÓN' => 60, 'UND' => 7] + array_combine(array_map(fn ($d) => substr($d, 8).'/'.substr($d, 5, 2), $dias), array_fill(0, count($dias), 9)) + ['TOTAL DEL MES' => 13]);
        $porDia = $x->groupBy('id')->map(fn ($g) => $g->mapWithKeys(fn ($m) => [substr($m->fecha, 0, 10) => $m->metrado]));
        $fin = Coordinate::stringFromColumnIndex(3 + count($dias));
        foreach ($filas as $p) {
            if ($p['titulo'] || bccomp($p['actual'], '0', 4) === 0) {
                continue;
            }
            $f++;
            foreach ([$p['item'], $p['descripcion'], $p['unidad'], ...array_map(fn ($d) => isset($porDia[$p['id']][$d]) ? (float) $porDia[$p['id']][$d] : '', $dias), $dias ? "=SUM(D$f:$fin$f)" : ''] as $i => $v) {
                $c = Coordinate::stringFromColumnIndex($i + 1).$f;
                self::pon($h, $c, $v, formula: $i > 2);
                $i > 2 && $h->getStyle($c)->getNumberFormat()->setFormatCode('#,##0.00##');
            }
        }

        $h = $libro->createSheet()->setTitle('Horas');
        $f = self::encabezado($h, 'HORAS DEL MES: APU CONTRA REALES', $sub, ['TIPO' => 16, 'DESCRIPCIÓN' => 50, 'HORAS APU' => 14, 'HORAS REALES' => 14, 'DIFERENCIA' => 14]);
        foreach (self::conDetalles(DB::table('reporte_diario_horas')->whereIn('reporte_diario_id', $delMes->pluck('id'))) as $r) {
            $f++;
            foreach ([$r->tipo === 'mano_obra' ? 'MANO DE OBRA' : 'EQUIPO', $r->descripcion, (float) $r->apu, (float) $r->reales, "=D$f-C$f"] as $i => $v) {
                $c = Coordinate::stringFromColumnIndex($i + 1).$f;
                self::pon($h, $c, $v, formula: $i > 1);
                $i > 1 && $h->getStyle($c)->getNumberFormat()->setFormatCode('#,##0.00');
            }
        }
        // Previsto contra consumido
        $consumo = ConsumoReporteDiario::delMes($proyecto, $aprobados->pluck('id'), $delMes->pluck('id'), $hasta);
        $sub[] = "Entregado con vales, consumido total y saldo en campo: desde el inicio de la obra hasta el {$desde->endOfMonth()->format('d/m/Y')}.";
        $cifras = ['UND' => 9, 'SEGÚN APU EN EL MES' => 14, 'CONSUMIDO EN EL MES' => 14, 'DIFERENCIA' => 13, 'ENTREGADO CON VALES' => 14, 'CONSUMIDO TOTAL' => 14, 'SALDO EN CAMPO' => 13];
        self::insumos($libro->createSheet()->setTitle('Insumos por partida'), 'INSUMOS POR PARTIDA: APU CONTRA CONSUMIDO', $sub, ['PARTIDA' => 14, 'DESCRIPCIÓN' => 45, 'INSUMO' => 45] + $cifras,
            $consumo['insumos']->map(fn ($x) => [[$x['item'], $x['partida'], $x['descripcion']], $x]));
        $suma = fn (Collection $g, string $c) => $g->reduce(fn ($t, $x) => bcadd($t, $x[$c] ?? '0', 4), '0');
        self::insumos($libro->createSheet()->setTitle('Insumos de la obra'), 'INSUMOS DE TODA LA OBRA: APU CONTRA CONSUMIDO', $sub, ['INSUMO' => 60] + $cifras,
            $consumo['insumos']->groupBy('clave')->sortBy(fn ($g) => $g[0]['descripcion'])->map(fn ($g) => [[$g[0]['descripcion']], ['unidad' => $g[0]['unidad'], 'apu' => $g->whereNotNull('apu')->isEmpty() ? null : $suma($g, 'apu'),
                'cantidad' => $suma($g, 'cantidad'), 'entregado' => $suma($g, 'entregado'), 'total' => $suma($g, 'total')]]));
        array_pop($sub);
        $h = $libro->createSheet()->setTitle('Herramientas');
        $f = self::encabezado($h, 'HERRAMIENTAS MANUALES DEL MES', $sub, ['PARTIDA' => 14, 'DESCRIPCIÓN' => 60, 'HERRAMIENTA' => 45, 'DÍAS QUE SE USÓ' => 12, 'MAYOR CANTIDAD EN UN DÍA' => 16]);
        foreach ($consumo['herramientas'] as $x) {
            $f++;
            foreach (array_values($x) as $i => $v) {
                self::pon($h, Coordinate::stringFromColumnIndex($i + 1).$f, $v);
            }
        }
        $h = $libro->createSheet()->setTitle('Personal');
        $f = self::encabezado($h, 'PERSONAL POR PARTIDA EN EL MES', $sub, ['NOMBRE' => 45, 'CARGO' => 16, 'PARTIDA' => 14, 'DESCRIPCIÓN' => 60, 'DÍAS' => 9, 'HORAS' => 12]);
        foreach (PersonalReporteDiario::delMes($delMes->pluck('id')) as $x) {
            $f++;
            foreach ([$x->nombre, $x->cargo, $x->item, $x->partida, (int) $x->dias, (float) $x->horas] as $i => $v) {
                self::pon($h, Coordinate::stringFromColumnIndex($i + 1).$f, $v);
            }
            $h->getStyle("F$f")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        foreach ($libro->getAllSheets() as $h) {
            $h->freezePane('A7');
            $h->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
            self::pie($h);
        }
        $libro->setActiveSheetIndex(0);

        return self::archivo($libro, self::nombre($proyecto, "resumen-$mes"));
    }

    /** Un cuadro de insumos del mes. @param  Collection<array-key, array{0: list<string>, 1: array<string, mixed>}>  $filas  sus nombres y sus cifras */
    private static function insumos(Worksheet $h, string $titulo, array $sub, array $columnas, Collection $filas): void
    {
        $f = self::encabezado($h, $titulo, $sub, $columnas);
        $h->getRowDimension(6)->setRowHeight(42);
        foreach ($filas as [$nombres, $x]) {
            $f++;
            $n = count($nombres) + 1; // columna de la unidad
            [$apu, $mes, $entregado, $total] = array_map(fn ($k) => Coordinate::stringFromColumnIndex($n + $k).$f, [1, 2, 4, 5]);
            foreach ([...$nombres, $x['unidad'], $x['apu'] === null ? '-' : (float) $x['apu'], (float) $x['cantidad'], $x['apu'] === null ? '-' : "=$mes-$apu", (float) $x['entregado'], (float) $x['total'], "=$entregado-$total"] as $i => $v) {
                $c = Coordinate::stringFromColumnIndex($i + 1).$f;
                self::pon($h, $c, $v, formula: $i >= $n);
                if ($i >= $n) {
                    $h->getStyle($c)->getNumberFormat()->setFormatCode('#,##0.00##');
                    $h->getStyle($c)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
        }
    }

    // ───────────────────────── Ayudas del Excel ─────────────────────────

    /** Un cuadro de ancho completo; de la columna $n en adelante van números. Devuelve la fila que sigue. @param  array<string, string>  $columnas  'B:E' => título */
    private static function filas(Worksheet $h, int $f, array $columnas, array $filas, int $n, string $vacio): int
    {
        foreach ($columnas as $c => $t) {
            self::pon($h, self::rango($c, $f), $t, negrita: true, centro: true, fondo: 'D9D9D9');
        }
        $h->getRowDimension($f++)->setRowHeight(28);
        foreach ($filas as $x) {
            foreach (array_keys($columnas) as $i => $c) {
                self::pon($h, self::rango($c, $f), $i < $n ? $x[$i] : ($x[$i] === null ? '-' : (float) $x[$i]));
                if ($i >= $n) {
                    $h->getStyle(self::rango($c, $f))->getNumberFormat()->setFormatCode('#,##0.00##');
                    $h->getStyle(self::rango($c, $f))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
            $h->getRowDimension($f++)->setRowHeight(min(409, 14 * max((int) ceil(mb_strlen($x[1]) / 70), ...array_map(fn ($t) => 1 + substr_count((string) $t, "\n"), $x))));
        }
        if (! $filas) {
            self::pon($h, "B$f:P$f", $vacio, centro: true);
            $f++;
        }

        return $f;
    }

    /** Un texto va siempre como texto, nunca como fórmula, salvo las que arma el sistema ($formula). */
    private static function pon(Worksheet $h, string $rango, string|int|float $v, bool $negrita = false, bool $centro = false, ?string $fondo = null, bool $formula = false, bool $arriba = false): void
    {
        $celda = explode(':', $rango)[0];
        is_string($v) && ! ($formula && str_starts_with($v, '=')) ? ($v !== '' && $h->setCellValueExplicit($celda, $v, DataType::TYPE_STRING)) : $h->setCellValue($celda, $v);
        str_contains($rango, ':') && $h->mergeCells($rango);
        $s = $h->getStyle($rango);
        $s->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $s->getAlignment()->setWrapText(true)->setVertical($arriba ? Alignment::VERTICAL_TOP : Alignment::VERTICAL_CENTER);
        $centro && $s->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $negrita && $s->getFont()->setBold(true);
        $fondo && $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($fondo);
    }

    /** 'D:I', 7 => 'D7:I7'. */
    private static function rango(string $columnas, int $f): string
    {
        return implode(':', array_map(fn ($c) => $c.$f, explode(':', $columnas)));
    }

    private static function titulo(Worksheet $h, int $f, string $texto, string $columnas = 'B:P'): void
    {
        self::pon($h, self::rango($columnas, $f), $texto, negrita: true, fondo: '595959');
        $h->getStyle(self::rango($columnas, $f))->getFont()->getColor()->setRGB('FFFFFF');
    }

    /** Un cuadro de personal o equipos; devuelve la fila que sigue. @param  array<string, string>  $columnas  'B:E' => título */
    private static function cuadro(Worksheet $h, int $f, string $titulo, array $columnas, array $filas, ?string $total = null): int
    {
        $rangos = array_keys($columnas);
        self::titulo($h, $f++, $titulo, $rangos[0][0].':'.substr(end($rangos), -1));
        foreach ($columnas as $c => $t) {
            self::pon($h, self::rango($c, $f), $t, negrita: true, centro: true, fondo: 'D9D9D9');
        }
        max(array_map('mb_strlen', array_slice($columnas, 1))) > 12 && $h->getRowDimension($f)->setRowHeight(28);
        $ini = ++$f;
        foreach ($filas ?: [array_fill(0, count($columnas), '-')] as $x) {
            foreach ($rangos as $i => $c) {
                self::pon($h, self::rango($c, $f), $x[$i], centro: $i > 0);
            }
            $f++;
        }
        if ($total !== null) {
            foreach ($rangos as $i => $c) {
                self::pon($h, self::rango($c, $f), $i ? "=SUM($c$ini:$c".($f - 1).')' : $total, negrita: true, centro: $i > 0, fondo: 'D9D9D9', formula: true);
            }
            $f++;
        }

        return $f;
    }

    /** Título, datos y cabecera de un cuadro del mes; devuelve la fila de la cabecera (6). @param  array<string, int>  $columnas  título => ancho */
    private static function encabezado(Worksheet $h, string $titulo, array $sub, array $columnas): int
    {
        $h->setCellValueExplicit('A1', $titulo, DataType::TYPE_STRING)->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        foreach ($sub as $i => $t) {
            $h->setCellValueExplicit('A'.($i + 2), $t, DataType::TYPE_STRING);
        }
        $i = 0;
        foreach ($columnas as $t => $ancho) {
            $c = Coordinate::stringFromColumnIndex(++$i);
            self::titulo($h, 6, (string) $t, "$c:$c");
            $h->getStyle($c.'6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $h->getColumnDimension($c)->setWidth($ancho);
        }

        $h->getRowDimension(6)->setRowHeight(28);

        return 6;
    }

    /** Corre la foto $x píxeles desde esa columna (Excel recorta un desplazamiento mayor que la propia columna). */
    private static function centrar(Worksheet $h, Drawing $img, string $columna, int $x): void
    {
        while ($x > ($ancho = (int) ($h->getColumnDimension($columna)->getWidth() * 7 + 5))) {
            $x -= $ancho;
            $columna++;
        }
        $img->setCoordinates($columna.preg_replace('/\D/', '', $img->getCoordinates()))->setOffsetX(max(0, $x));
    }

    public static function logo(Worksheet $h, Empresa $empresa, string $celda = 'B2', int $ancho = 330, int $alto = 70): void
    {
        $logo = ReporteListadoPdf::logoEnLinea($empresa);
        $imagen = $logo ? @imagecreatefromstring(base64_decode(explode(',', $logo, 2)[1])) : false;
        if (! $imagen) {
            $h->setCellValueExplicit($celda, $empresa->razon_social, DataType::TYPE_STRING);

            return;
        }
        imagesavealpha($imagen, true);
        $d = (new MemoryDrawing)->setImageResource($imagen)->setRenderingFunction(MemoryDrawing::RENDERING_PNG)->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $d->setCoordinates($celda)->setOffsetX(8)->setOffsetY(4);
        $d->setResizeProportional(true)->setWidthAndHeight($ancho, $alto);
        $d->setWorksheet($h);
    }

    public static function pie(Worksheet $h): void
    {
        $h->getPageMargins()->setTop(0.4)->setBottom(0.5)->setLeft(0.3)->setRight(0.3);
        $h->getHeaderFooter()->setOddFooter('&RPágina &P de &N');
    }

    /** @return array{nombre: string, contenido: string} */
    public static function archivo(Spreadsheet $libro, string $nombre): array
    {
        ob_start();
        try {
            (new Xlsx($libro))->save('php://output');
        } finally {
            $contenido = ob_get_clean();
        }
        $libro->disconnectWorksheets();

        return ['nombre' => "$nombre.xlsx", 'contenido' => $contenido];
    }
}
