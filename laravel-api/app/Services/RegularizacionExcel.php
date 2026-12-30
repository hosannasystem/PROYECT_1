<?php

namespace App\Services;

use App\Models\Cronograma;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\RegularizacionReporte;
use App\Models\ReporteDiario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Los días que se están regularizando, todos en un Excel: las partidas a la
 * izquierda y una columna por día con su metrado. Se descarga con lo que ya
 * tiene cada día, se llena y se sube:
 *
 * - Solo cambian los días distintos a lo guardado; una fila o columna que no
 *   viene se queda como está. Lo enviado o aprobado no se cambia desde aquí.
 * - Las horas, el personal y el consumo que ya tenía una partida se conservan.
 * - Se revisa guardando de verdad y deshaciéndolo: las reglas son las mismas de
 *   ReportesDiarios. Con un solo error no se guarda ningún día.
 */
class RegularizacionExcel
{
    private const TITULOS = ['ITEM' => 11, 'DESCRIPCION' => 52, 'UND' => 7, 'METRADO BASE' => 12, 'OTROS DIAS' => 11, 'SUMA' => 11, 'FALTA' => 11, 'MOTIVO SI PASA DEL METRADO BASE' => 30];

    private const FILA_TITULOS = 8;

    private const COL_MOTIVO = 8;

    // ───────────────────────── Descargar ─────────────────────────

    /** @return array{nombre: string, contenido: string} */
    public static function modelo(Proyecto $proyecto): array
    {
        $r = self::activa($proyecto);
        $fechas = self::abiertas($proyecto, $r);
        if (! $fechas) {
            self::error('Los días de esta regularización siguen cerrados por una valorización: primero hay que abrirla en «Resumen de metrados».');
        }
        [$partidas, $reportes] = [self::partidas($proyecto), self::reportes($proyecto)];
        $hecho = self::metrados($reportes);
        $motivos = DB::table('reporte_diario_partidas')->whereIn('reporte_diario_id', $reportes->pluck('id'))->whereNotNull('motivo')->orderBy('reporte_diario_id')->pluck('motivo', 'presupuesto_partida_id');
        $letra = fn (int $c) => Coordinate::stringFromColumnIndex($c);
        $fijas = count(self::TITULOS);
        [$primera, $ultima] = [$letra($fijas + 1), $letra($fijas + count($fechas))];

        $libro = new Spreadsheet;
        $libro->getDefaultStyle()->getFont()->setName('Cambria')->setSize(10);
        $h = $libro->getActiveSheet()->setTitle('REPORTES DIARIOS');
        foreach (['REPORTES DIARIOS POR REGULARIZAR', self::obra($proyecto), "DÍAS: del {$r->fechas()}",
            'Escribe en las celdas amarillas (o anaranjadas, si no era día laborable) el metrado que se hizo cada día. Si no se hizo nada, déjala vacía.',
            'Las columnas plomas ya se enviaron o aprobaron: no se cambian aquí. Para corregirlas, Control de proyecto las observa en «Reporte diario».',
            'No cambies los ítems ni las fechas. Si FALTA sale en rojo, la partida pasa de su metrado base: corrígela o escribe el motivo.'] as $i => $texto) {
            $h->setCellValueExplicit('A'.($i + 1), $texto, DataType::TYPE_STRING);
        }
        $h->getStyle('A1:A3')->getFont()->setBold(true);
        $h->getStyle('A1')->getFont()->setSize(14);

        $t = self::FILA_TITULOS;
        $c = 0;
        foreach (self::TITULOS as $titulo => $ancho) {
            $h->setCellValue($letra(++$c).$t, $titulo)->getColumnDimension($letra($c))->setWidth($ancho);
        }
        $trabajo = Cronograma::diasDeTrabajo($proyecto->empresa_id, array_map(fn ($f) => ['desde' => $f, 'hasta' => $f], $fechas), Cronograma::vigente($proyecto)->dias_laborables);
        $fijos = []; // columnas que no se llenan
        foreach ($fechas as $i => $f) {
            $l = $letra(++$c);
            $estado = $reportes->get($f)?->estado;
            $fijos[$l] = in_array($estado, [ReporteDiario::ENVIADO, ReporteDiario::APROBADO], true);
            $h->setCellValueExplicit($l.($t - 1), mb_strtoupper(['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'][CarbonImmutable::parse($f)->dayOfWeek]).($estado ? "\n".mb_strtoupper($estado) : ''), DataType::TYPE_STRING);
            $h->setCellValue("$l$t", Date::PHPToExcel(CarbonImmutable::parse($f, 'UTC')))->getColumnDimension($l)->setWidth(13);
        }
        $h->getStyle("$primera$t:$ultima$t")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $h->getStyle("$primera".($t - 1).":$ultima".($t - 1))->applyFromArray(['font' => ['size' => 8], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_BOTTOM, 'wrapText' => true]]);
        $h->getRowDimension($t - 1)->setRowHeight(26);
        $h->getRowDimension($t)->setRowHeight(32);

        $color = fn (string $rango, string $rgb) => $h->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
        $n = $t;
        foreach (Cronograma::presupuesto($proyecto)->partidas()->orderBy('orden')->get() as $p) {
            if (! $p->es_titulo && ! $partidas->has($p->item)) {
                continue;
            }
            $n++;
            $h->setCellValueExplicit("A$n", $p->item, DataType::TYPE_STRING);
            $h->setCellValueExplicit("B$n", $p->descripcion, DataType::TYPE_STRING);
            if ($p->es_titulo) {
                $h->getStyle("A$n:$ultima$n")->getFont()->setBold(true);
                $color("A$n:$ultima$n", 'EEF2F7');

                continue;
            }
            $h->setCellValueExplicit("C$n", (string) $p->unidad, DataType::TYPE_STRING);
            $otros = collect($hecho)->except($fechas)->reduce(fn ($s, $x) => bcadd($s, $x[$p->id] ?? '0', 4), '0');
            $h->setCellValue("D$n", (float) $p->metrado)->setCellValue("E$n", (float) $otros)->setCellValue("F$n", "=ROUND(E$n+SUM($primera$n:$ultima$n),4)")->setCellValue("G$n", "=ROUND(D$n-F$n,4)");
            if (isset($motivos[$p->id])) {
                $h->setCellValueExplicit("H$n", $motivos[$p->id], DataType::TYPE_STRING);
            }
            $color("H$n", 'FFFBE6');
            foreach ($fechas as $i => $f) {
                $l = $letra($fijas + 1 + $i);
                $color("$l$n", $fijos[$l] ? 'D9D9D9' : ($trabajo[$i] ? 'FFFBE6' : 'FCE4D6'));
                if (isset($hecho[$f][$p->id])) {
                    $h->setCellValue("$l$n", (float) $hecho[$f][$p->id]);
                }
            }
        }
        $datos = $t + 1;
        $h->getStyle("A$t:$ultima$t")->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true]]);
        $h->getStyle("A$t:$ultima$n")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $h->getStyle("B$datos:B$n")->getAlignment()->setWrapText(true);
        $h->getStyle("H$datos:H$n")->getAlignment()->setWrapText(true);
        $h->getStyle("A$datos:$ultima$n")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $h->getStyle("C$datos:C$n")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $h->getStyle("D$datos:G$n")->getNumberFormat()->setFormatCode('#,##0.00##');
        $h->getStyle("$primera$datos:$ultima$n")->getNumberFormat()->setFormatCode('#,##0.00##');
        $rojo = (new Conditional)->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition("AND(ISNUMBER(G$datos),G$datos<0)");
        $rojo->getStyle()->getFont()->setBold(true)->getColor()->setRGB('C00000');
        $h->getStyle("G$datos:G$n")->setConditionalStyles([$rojo]);
        $h->freezePane("C$datos");
        $h->setSelectedCell("$primera$datos");

        return ReporteDiarioDocumento::archivo($libro, "reportes-por-regularizar-{$proyecto->codigo}");
    }

    // ───────────────────────── Subir ─────────────────────────

    /**
     * Revisa el Excel y dice qué cambiaría; con $guardar, y si no hay errores, lo guarda y (con $enviar) lo manda a revisión.
     *
     * @param  ?string  $huella  la que devolvió la revisión: si algo cambió desde entonces, no se guarda
     * @return array{errores: list<string>, no_envia: list<string>, dias: list<array<string, mixed>>, huella: string, guardado: bool}
     */
    public static function importar(Empleado $quien, Proyecto $proyecto, string $ruta, bool $guardar = false, bool $enviar = false, ?string $huella = null): array
    {
        $r = self::activa($proyecto);
        $partidas = self::partidas($proyecto);
        [$celdas, $motivos, $errores] = self::leer($ruta, $proyecto, $r, $partidas);
        if ($enviar && $quien->digitador) {
            self::error('Como digitador puedes guardar los borradores; los envía tu jefe de Producción.');
        }
        DB::beginTransaction();
        try {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $reportes = self::reportes($proyecto);
            $actual = md5($r->id.$reportes->map(fn ($x) => "{$x->id}:{$x->estado}:{$x->cambios}")->implode(','));
            if ($guardar && $huella !== $actual) {
                self::error('Alguien cambió un reporte mientras revisabas. Vuelve a elegir el archivo para revisarlo otra vez.');
            }
            $x = self::comparar($proyecto, $partidas, $reportes, $celdas, $motivos);
            $errores = [...$errores, ...$x['errores']];
            $noEnvia = [];
            if (! $errores) {
                $cambian = array_filter($x['dias'], fn ($d) => $d['cambios']);
                $errores = self::escribir($quien, $proyecto, $cambian, $motivos, false);
                // Otra vez, con todos los días ya puestos: recién entonces se sabe qué partida pasa de su metrado.
                if (! $errores && ($motivos || $enviar || ! $guardar)) {
                    $mandar = $enviar || (! $guardar && ! $quien->digitador);
                    $fallas = self::escribir($quien, $proyecto, $mandar ? $x['dias'] : $cambian, $motivos, $mandar);
                    $mandar ? $noEnvia = $fallas : $errores = $fallas;
                }
            }
            $listo = $guardar && ! $errores && ! $noEnvia;
            $listo ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['errores' => $errores, 'no_envia' => $noEnvia, 'huella' => $actual, 'guardado' => $listo,
            'dias' => array_values(array_map(fn ($d) => ['fecha' => $d['fecha'], 'estado' => $d['estado'], 'partidas' => count($d['metrados']), 'cambios' => $d['cambios']], $x['dias']))];
    }

    /**
     * Las celdas de cada día: fecha => (id de la partida => metrado, o null si está vacía).
     *
     * @param  Collection<string, PresupuestoPartida>  $partidas  por ítem
     * @return array{0: array<string, array<int, ?string>>, 1: array<int, string>, 2: list<string>} celdas, motivos y errores
     */
    private static function leer(string $ruta, Proyecto $proyecto, RegularizacionReporte $r, Collection $partidas): array
    {
        $h = null;
        foreach (CronogramaExcel::hojas($ruta, 400) as $hoja) {
            for ($t = 1; $t <= 20 && ! $h; $t++) {
                if (self::texto($hoja, 1, $t) === 'ITEM' && self::texto($hoja, self::COL_MOTIVO, $t) === array_key_last(self::TITULOS)) {
                    [$h, $titulos] = [$hoja, $t];
                }
            }
        }
        if (! $h) {
            self::error('Ese no es el Excel de regularización. Descárgalo con el botón «Descargar Excel» y llénalo sin cambiar sus títulos.');
        }
        if (self::texto($h, 1, 2) !== self::obra($proyecto)) {
            self::error("Ese Excel es de otra obra. Descarga el de {$proyecto->codigo}.");
        }
        $errores = [];
        $fechas = [];
        $columnas = Coordinate::columnIndexFromString($h->getHighestDataColumn());
        for ($c = count(self::TITULOS) + 1; $c <= $columnas; $c++) {
            $v = $h->getCell([$c, $titulos])->getValue();
            if ($v === null || trim((string) $v) === '') {
                continue;
            }
            $f = self::fecha($v);
            $l = Coordinate::stringFromColumnIndex($c);
            if ($f === null) {
                $errores[] = "Columna $l: «{$v}» no es una fecha.";
            } elseif (in_array($f, $fechas, true)) {
                $errores[] = 'El '.self::corta($f).' está en dos columnas.';
            } elseif (! $r->incluye($f)) {
                $errores[] = 'El '.self::corta($f)." no está en los días que se regularizan, del {$r->fechas()}.";
            } else {
                $fechas[$c] = $f;
            }
        }
        $celdas = array_fill_keys($fechas, []);
        $motivos = $vistos = [];
        for ($n = $titulos + 1, $fin = $h->getHighestDataRow(); $n <= $fin; $n++) {
            $item = self::texto($h, 1, $n);
            $p = $partidas->get($item);
            $escrito = collect($fechas)->map(fn ($f, $c) => self::metrado($h, $c, $n));
            if (! $p) {
                if ($escrito->contains(fn ($m) => $m !== null)) {
                    $errores[] = "Fila $n: ".($item === '' ? 'tiene metrados, pero no dice de qué ítem.' : "«{$item}» es un título o no está en el presupuesto; no lleva metrados.");
                }

                continue;
            }
            if (isset($vistos[$p->id])) {
                $errores[] = "Fila $n: {$p->item} está repetida.";

                continue;
            }
            $vistos[$p->id] = true;
            foreach ($escrito as $c => $m) {
                if ($m === false) {
                    $errores[] = "{$p->item}, ".self::corta($fechas[$c]).' (celda '.Coordinate::stringFromColumnIndex($c)."$n): escribe un número mayor que cero, con 4 decimales como máximo.";
                } else {
                    $celdas[$fechas[$c]][$p->id] = $m;
                }
            }
            $motivo = trim((string) preg_replace('/\s+/u', ' ', self::texto($h, self::COL_MOTIVO, $n)));
            if (mb_strlen($motivo) > 500) {
                $errores[] = "{$p->item}: el motivo es muy largo (máximo 500 letras).";
            } elseif ($motivo !== '') {
                $motivos[$p->id] = $motivo;
            }
        }
        if (! $errores && ! $vistos) {
            self::error('El Excel no tiene ninguna partida del presupuesto.');
        }

        return [$celdas, $motivos, array_slice($errores, 0, 50)];
    }

    /**
     * Qué días cambian y cuáles esperan su envío (los borradores y observados), contra lo guardado.
     *
     * @return array{dias: array<string, array{fecha: string, estado: ?string, reporte: ?ReporteDiario, metrados: array<int, string>, cambios: list<array<string, mixed>>}>, errores: list<string>}
     */
    private static function comparar(Proyecto $proyecto, Collection $partidas, Collection $reportes, array $celdas, array $motivos): array
    {
        $porId = $partidas->keyBy('id');
        $hecho = self::metrados($reportes);
        [$dias, $errores] = [[], []];
        ksort($celdas);
        foreach ($celdas as $f => $suyas) {
            $reporte = $reportes->get($f);
            $antes = $hecho[$f] ?? [];
            $cambios = [];
            $ahora = $antes;
            foreach ($suyas as $id => $m) {
                if (bccomp($antes[$id] ?? '0', $m ?? '0', 4) === 0) {
                    continue;
                }
                $cambios[] = ['item' => $porId[$id]->item, 'descripcion' => $porId[$id]->descripcion, 'unidad' => $porId[$id]->unidad, 'antes' => $antes[$id] ?? null, 'ahora' => $m];
                $ahora[$id] = $m;
            }
            $ahora = array_filter($ahora, fn ($m) => $m !== null);
            $hecho[$f] = $ahora;
            if (! $cambios && ! $reporte?->estaAbierto()) {
                continue;
            }
            $items = implode(', ', array_slice(array_column($cambios, 'item'), 0, 5));
            if ($reporte && ! $reporte->estaAbierto()) {
                $errores[] = 'El '.self::corta($f).' ya está '.($reporte->estado === ReporteDiario::APROBADO ? 'aprobado' : 'enviado')." y en tu Excel cambió ({$items}). Deja esa columna como estaba, o pide a Control de proyecto que lo observe.";
            } elseif ($cambios && $aviso = CierreValorizacion::avisoDia($proyecto, $f)) {
                $errores[] = 'El '.self::corta($f).": $aviso";
            } elseif ($cambios && ! $ahora) {
                $errores[] = 'El '.self::corta($f).' quedó sin ningún metrado. Escribe al menos una partida'.($reporte->estado === ReporteDiario::BORRADOR ? ', o elimina ese borrador en «Reporte diario».' : '.');
            }
            $dias[$f] = ['fecha' => $f, 'estado' => $reporte?->estado, 'reporte' => $reporte, 'metrados' => $ahora, 'cambios' => $cambios];
        }
        // Lo que pasa de su metrado base necesita motivo, venga de donde venga.
        foreach ($porId as $id => $p) {
            $suma = array_reduce($hecho, fn ($s, $x) => bcadd($s, $x[$id] ?? '0', 4), '0');
            if (bccomp($suma, (string) $p->metrado, 4) > 0 && ! isset($motivos[$id]) && collect($dias)->contains(fn ($d) => isset($d['metrados'][$id]))) {
                $en = collect($hecho)->filter(fn ($x) => isset($x[$id]))->map(fn ($x, $f) => self::corta($f).': '.self::numero($x[$id]))->sortKeys();
                $errores[] = "{$p->item} suma ".self::numero($suma).' y su metrado base es '.self::numero((string) $p->metrado)." {$p->unidad} ({$en->take(5)->implode(', ')}".($en->count() > 5 ? '…' : '').'). Corrígelo o escribe el motivo en su columna.';
            }
        }

        return ['dias' => $dias, 'errores' => array_slice($errores, 0, 50)];
    }

    /** Guarda cada día con las reglas de siempre. @return list<string> los errores, con su fecha */
    private static function escribir(Empleado $quien, Proyecto $proyecto, array $dias, array $motivos, bool $enviar): array
    {
        $errores = [];
        foreach ($dias as $d) {
            $r = ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', $d['fecha'])->first();
            try {
                ReportesDiarios::guardar($quien, $proyecto, $d['fecha'], $r?->cambios ?? 0, self::filas($r, $d['metrados'], $motivos), $enviar);
            } catch (ValidationException $e) {
                foreach (array_unique(collect($e->errors())->flatten()->all()) as $m) {
                    $errores[] = self::corta($d['fecha']).': '.$m;
                }
            }
        }

        return array_slice($errores, 0, 50);
    }

    /** Lo del día como lo manda la pantalla, con las horas, el personal y el consumo que ya tenía cada partida. */
    private static function filas(?ReporteDiario $r, array $metrados, array $motivos): array
    {
        $de = fn (string $tabla) => $r ? DB::table($tabla)->where('reporte_diario_id', $r->id)->orderBy('orden')->get()->groupBy('presupuesto_partida_id') : collect();
        [$horas, $personal, $consumo] = [$de('reporte_diario_horas'), $de('reporte_diario_personal'), $de('reporte_diario_insumos')];

        return collect($metrados)->map(function (string $m, int $id) use ($horas, $personal, $consumo, $motivos) {
            $suyo = $consumo[$id] ?? collect();

            return ['partida_id' => $id, 'metrado' => $m, 'motivo' => $motivos[$id] ?? null,
                'horas' => ($horas[$id] ?? collect())->map(fn ($x) => ['clave' => $x->clave, 'horas' => $x->horas, 'cuadrilla' => $x->cuadrilla_real, 'motivo' => $x->motivo_refuerzo])->all(),
                'personal' => ($personal[$id] ?? collect())->map(fn ($x) => ['clave' => $x->clave, 'trabajador_id' => $x->trabajador_id, 'horas' => $x->horas])->all(),
                'insumos' => $suyo->where('tipo', 'material')->map(fn ($x) => ['clave' => $x->clave, 'cantidad' => $x->cantidad])->values()->all(),
                'herramientas' => $suyo->where('tipo', 'herramienta')->map(fn ($x) => ['nombre' => $x->descripcion, 'cantidad' => $x->cantidad])->values()->all()];
        })->values()->all();
    }

    // ───────────────────────── Ayudas ─────────────────────────

    private static function activa(Proyecto $proyecto): RegularizacionReporte
    {
        return RegularizacionReportes::activa($proyecto) ?? self::error('No hay ninguna regularización abierta: la abre Control de proyecto en «Reporte diario».');
    }

    /** Los días que se regularizan, sin los de una valorización cerrada. @return list<string> */
    private static function abiertas(Proyecto $proyecto, RegularizacionReporte $r): array
    {
        $cerradas = DB::table('valorizaciones')->where('proyecto_id', $proyecto->id)->whereNotNull('cerrado_en')->get([DB::raw('desde::text AS desde'), DB::raw('hasta::text AS hasta')]);
        $fechas = [];
        for ($d = CarbonImmutable::parse($r->desde->toDateString()), $fin = $r->hasta->toDateString(); $d->toDateString() <= $fin; $d = $d->addDay()) {
            $f = $d->toDateString();
            if (! $cerradas->contains(fn ($v) => $v->desde <= $f && $f <= $v->hasta)) {
                $fechas[] = $f;
            }
        }

        return $fechas;
    }

    /** Las que lleva el reporte diario, por ítem. @return Collection<string, PresupuestoPartida> */
    private static function partidas(Proyecto $proyecto): Collection
    {
        return Cronograma::presupuesto($proyecto)->partidas()->where('es_titulo', false)->whereNotNull('metrado')->orderBy('orden')->get()->keyBy('item');
    }

    /** Todos los de la obra, por fecha. @return Collection<string, ReporteDiario> */
    private static function reportes(Proyecto $proyecto): Collection
    {
        return ReporteDiario::where('proyecto_id', $proyecto->id)->orderBy('fecha')->get()->keyBy(fn ($r) => $r->fecha->toDateString());
    }

    /** fecha => (id de la partida => metrado). @return array<string, array<int, string>> */
    private static function metrados(Collection $reportes): array
    {
        $por = DB::table('reporte_diario_partidas')->whereIn('reporte_diario_id', $reportes->pluck('id'))->get()->groupBy('reporte_diario_id');

        return $reportes->map(fn ($r) => ($por[$r->id] ?? collect())->pluck('metrado', 'presupuesto_partida_id')->all())->all();
    }

    /** null si está vacía o es 0; false si no es un metrado. */
    private static function metrado(Worksheet $h, int $c, int $f): string|false|null
    {
        try {
            $v = $h->getCell([$c, $f])->getCalculatedValue();
        } catch (Throwable) {
            return false;
        }
        if (is_int($v) || is_float($v)) {
            $v = number_format($v, 4, '.', '');
        }
        $v = trim((string) $v);
        if (preg_match('/^\d+,\d{1,2}$/D', $v)) {
            $v = str_replace(',', '.', $v); // «20,5» escrito como texto
        }
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^\d{1,8}(\.\d{1,4})?$/D', $v)) {
            return false;
        }

        return bccomp($v, '0', 4) === 0 ? null : bcadd($v, '0', 4);
    }

    private static function texto(Worksheet $h, int $c, int $f): string
    {
        return trim((string) $h->getCell([$c, $f])->getValue());
    }

    private static function fecha(mixed $v): ?string
    {
        if (is_numeric($v)) {
            return $v > 1 && $v < 100000 ? Date::excelToDateTimeObject((float) $v)->format('Y-m-d') : null;
        }

        return preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#D', trim((string) $v), $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
    }

    private static function obra(Proyecto $proyecto): string
    {
        return "OBRA: {$proyecto->codigo} — {$proyecto->nombre}";
    }

    private static function corta(string $f): string
    {
        return CarbonImmutable::parse($f)->format('d/m/Y');
    }

    private static function numero(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
    }

    private static function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['archivo' => [$mensaje]]);
    }
}
