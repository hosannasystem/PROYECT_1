<?php

namespace App\Services;

use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

/**
 * Lee el «calendario valorizado de avance de obra»: Item, Descripción, Metrado,
 * Parcial y una columna por periodo, con sus fechas en los títulos («27/11 -
 * 03/12», o DEL fecha AL fecha) y los montos de cada partida. Une cada fila con
 * su partida del presupuesto y reparte el metrado y el parcial DEL PRESUPUESTO
 * en la misma proporción. No guarda nada.
 */
class CronogramaExcel
{
    public const FILAS_MAXIMO = 5000;

    private const COLUMNAS_MAXIMO = 80;

    /** Lo repartido puede diferir del parcial del Excel en esto, por redondeos. */
    private const TOLERANCIA = 0.05;

    /**
     * @return array{hoja: string, periodos: list<array{desde: string, hasta: string}>, filas: list<array<string, mixed>>, errores: list<string>, avisos: list<string>, total: string, con_errores: int}
     */
    public static function revisar(string $ruta, Proyecto $proyecto, Presupuesto $presupuesto): array
    {
        $sinPeriodos = false;
        foreach (self::hojas($ruta) as $h) {
            [$titulos, $col] = self::titulos($h);
            if ($titulos === null) {
                continue;
            }
            $datos = self::primeraConItem($h, $titulos, $col);
            $periodos = self::periodos($h, $titulos, $datos, $col, $proyecto);
            if ($periodos === []) {
                $sinPeriodos = true;

                continue;
            }

            return self::unir(self::filas($h, $datos, $col, $periodos), $periodos, $proyecto, $presupuesto) + ['hoja' => $h->getTitle()];
        }
        throw ValidationException::withMessages(['archivo' => [$sinPeriodos
            ? 'Encontré las partidas, pero no las fechas de los periodos. Van en los títulos de cada columna, así: 27/11 - 03/12.'
            : 'No encontré el cronograma. Debe tener las columnas Item, Descripción, Metrado y Parcial, y una columna por semana o por mes con sus fechas.']]);
    }

    // ───────────────────────── Leer ─────────────────────────

    /** Las hojas visibles, solo hasta donde puede llegar un cronograma. También las usan PlanillaExcel y RegularizacionExcel. @return array<int, Worksheet> */
    public static function hojas(string $ruta, int $columnas = self::COLUMNAS_MAXIMO): array
    {
        try {
            $lector = IOFactory::createReaderForFile($ruta);
            $lector->setReadDataOnly(true);
            $lector->setReadFilter(new class(self::FILAS_MAXIMO + 60, $columnas) implements IReadFilter
            {
                public function __construct(private int $filas, private int $columnas) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->filas && Coordinate::columnIndexFromString($columnAddress) <= $this->columnas;
                }
            });
            if ($lector instanceof Xlsx && ($visibles = self::visibles($ruta))) {
                $lector->setLoadSheetsOnly($visibles);
            }

            return $lector->load($ruta)->getAllSheets();
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
    }

    /** Nombres de las hojas que no están ocultas (las ocultas suelen ser copias muy pesadas). */
    private static function visibles(string $ruta): array
    {
        $zip = new ZipArchive;
        if ($zip->open($ruta) !== true) {
            return [];
        }
        $xml = @simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'), options: LIBXML_NONET);
        $zip->close();
        $nombres = [];
        foreach ($xml->sheets->sheet ?? [] as $s) {
            if (! in_array((string) $s['state'], ['hidden', 'veryHidden'], true)) {
                $nombres[] = (string) $s['name'];
            }
        }

        return $nombres;
    }

    /** @return array{0: ?int, 1: array<string, int>} */
    private static function titulos(Worksheet $h): array
    {
        $columnas = min(20, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
        for ($f = 1; $f <= min(40, $h->getHighestDataRow()); $f++) {
            $col = [];
            for ($c = 1; $c <= $columnas; $c++) {
                $t = str_replace(' ', '', ApusExcel::comparable(ApusExcel::escrito($h, $c, $f))); // «D E S C R I P C I Ó N»
                $que = match (true) {
                    $t === 'ITEM' => 'item',
                    str_starts_with($t, 'DESCRIPCION') => 'descripcion',
                    str_starts_with($t, 'UND'), str_starts_with($t, 'UNIDAD') => 'unidad',
                    str_starts_with($t, 'METRADO') => 'metrado',
                    str_starts_with($t, 'PARCIAL') => 'parcial',
                    default => null,
                };
                if ($que !== null) {
                    $col[$que] ??= $c;
                }
            }
            if (isset($col['item'], $col['descripcion'], $col['metrado'], $col['parcial'])) {
                return [$f, $col];
            }
        }

        return [null, []];
    }

    private static function primeraConItem(Worksheet $h, int $titulos, array $col): int
    {
        $ultima = $h->getHighestDataRow();
        for ($f = $titulos + 1; $f <= $ultima; $f++) {
            if (self::item($h, $col['item'], $f) !== '') {
                return $f;
            }
        }

        return $ultima + 1;
    }

    private static function item(Worksheet $h, int $c, int $f): string
    {
        $t = preg_replace('/\s+/', '', ApusExcel::escrito($h, $c, $f));

        return preg_match('/^\d+(\.\d+)*$/', $t) ? $t : '';
    }

    /**
     * Cada columna después del parcial con dos fechas en sus títulos.
     *
     * @return array<int, array{desde: string, hasta: string}> columna => fechas
     */
    private static function periodos(Worksheet $h, int $titulos, int $datos, array $col, Proyecto $proyecto): array
    {
        $anio = self::anioInicial($h, $titulos, $proyecto);
        $periodos = [];
        $anterior = null;
        $columnas = min(self::COLUMNAS_MAXIMO, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
        for ($c = $col['parcial'] + 1; $c <= $columnas; $c++) {
            $fechas = [];
            for ($f = $titulos; $f < $datos; $f++) {
                foreach (self::fechas(ApusExcel::escrito($h, $c, $f)) as [$d, $m, $a]) {
                    // Sin año: el mismo de la fecha anterior, o el siguiente si el mes ya pasó.
                    $a ??= $anterior ? $anterior[0] + ($m < $anterior[1] ? 1 : 0) : $anio;
                    if (checkdate($m, $d, $a)) {
                        $anterior = [$a, $m];
                        $fechas[] = sprintf('%04d-%02d-%02d', $a, $m, $d);
                    }
                }
            }
            if (count($fechas) === 2) {
                $periodos[$c] = ['desde' => $fechas[0], 'hasta' => $fechas[1]];
            }
        }

        return $periodos;
    }

    /** Las fechas de un texto: 27/11, 27/11/2026, 2026-11-27 o el número con que Excel guarda una fecha. @return list<array{0: int, 1: int, 2: ?int}> */
    public static function fechas(string $t): array
    {
        if (preg_match('/^\d{5}(\.\d+)?$/', $t) && $t >= 36526 && $t <= 73050) {
            $x = Date::excelToDateTimeObject((float) $t);

            return [[(int) $x->format('j'), (int) $x->format('n'), (int) $x->format('Y')]];
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $t, $m)) {
            return [[(int) $m[3], (int) $m[2], (int) $m[1]]];
        }
        preg_match_all('#(?<![\d/])(\d{1,2})[/.-](\d{1,2})(?:[/.-](\d{4}|\d{2}))?(?![\d/])#', $t, $x, PREG_SET_ORDER);

        return array_map(fn ($m) => [(int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] + (strlen($m[3]) === 2 ? 2000 : 0) : null], $x);
    }

    /** El año de la primera fecha completa que hay encima de los títulos («INICIO: 27/11/2026»), o el del inicio de la obra. */
    private static function anioInicial(Worksheet $h, int $titulos, Proyecto $proyecto): int
    {
        for ($f = 1; $f < $titulos; $f++) {
            for ($c = 1; $c <= 20; $c++) {
                foreach (self::fechas(ApusExcel::escrito($h, $c, $f)) as [, , $a]) {
                    if ($a !== null) {
                        return $a;
                    }
                }
            }
        }

        return (int) substr((string) ($proyecto->fecha_inicio ?? now()), 0, 4);
    }

    /** Las partidas (filas con ítem y metrado) y sus montos por periodo. @return list<array<string, mixed>> */
    private static function filas(Worksheet $h, int $datos, array $col, array $periodos): array
    {
        $ultima = $h->getHighestDataRow();
        $filas = [];
        $titulos = self::titulosEntre($h, $datos, $col['item']);
        for ($f = $datos; $f <= $ultima; $f++) {
            $item = self::item($h, $col['item'], $f);
            $metrado = $item === '' ? null : ApusExcel::numero($h, $col['metrado'], $f);
            if ($item === '' || $metrado === null || isset($titulos[$f])) {
                continue; // títulos, totales y notas
            }
            if (count($filas) >= self::FILAS_MAXIMO) {
                throw ValidationException::withMessages(['archivo' => ['El cronograma tiene más de '.self::FILAS_MAXIMO.' partidas.']]);
            }
            $x = ['fila' => $f, 'item' => $item, 'descripcion' => ApusExcel::texto($h, $col['descripcion'], $f), 'errores' => [], 'avisos' => []];
            $x['unidad'] = isset($col['unidad']) ? ApusExcel::texto($h, $col['unidad'], $f) : '';
            $x['metrado'] = $metrado;
            $x['parcial'] = ApusExcel::numero($h, $col['parcial'], $f);
            $x['montos'] = [];
            foreach (array_keys($periodos) as $i => $c) {
                $monto = ApusExcel::numero($h, $c, $f);
                $escrito = $monto === false ? ApusExcel::escrito($h, $c, $f) : '';
                if (is_numeric($escrito) && abs((float) $escrito) < 0.005) {
                    continue; // -0.00000001, de una resta en el Excel
                }
                if (is_numeric($escrito) && $escrito < 0) {
                    $x['errores'][] = 'El monto de la columna '.Coordinate::stringFromColumnIndex($c).' es negativo ('.number_format((float) $escrito, 2).').';
                } elseif ($monto === false) {
                    $x['errores'][] = 'El monto de la columna '.Coordinate::stringFromColumnIndex($c).' no es un número válido.';
                } elseif ((float) $monto > 0) {
                    $x['montos'][$i] = (float) $monto;
                }
            }
            if ($metrado === false || ! is_string($x['parcial'])) {
                $x['errores'][] = 'El metrado o el parcial no es un número válido.';
                $x['parcial'] = null;
            }
            $filas[] = $x;
        }

        return $filas;
    }

    /** Las filas que tienen otras debajo (02.01 si le sigue 02.01.01): algunos Excel les ponen metrado 0. @return array<int, true> */
    private static function titulosEntre(Worksheet $h, int $datos, int $columna): array
    {
        $titulos = [];
        $antes = null;
        for ($f = $datos, $ultima = $h->getHighestDataRow(); $f <= $ultima; $f++) {
            $item = self::item($h, $columna, $f);
            if ($item === '') {
                continue;
            }
            if ($antes && str_starts_with($item, $antes[1].'.')) {
                $titulos[$antes[0]] = true;
            }
            $antes = [$f, $item];
        }

        return $titulos;
    }

    // ───────────────────────── Comparar con el presupuesto ─────────────────────────

    /**
     * También la usa CronogramaPantalla.
     *
     * @param  list<array<string, mixed>>  $filas  con fila, item, descripcion, metrado, parcial, montos, errores y avisos
     */
    public static function unir(array $filas, array $periodos, Proyecto $proyecto, Presupuesto $presupuesto): array
    {
        $partidas = $presupuesto->partidas()->where('es_titulo', false)->get();
        [$errores, $avisos] = self::revisarPeriodos(array_values($periodos), $proyecto);
        $suya = self::emparejar($filas, $partidas);
        $repetidos = collect($filas)->countBy(fn ($f) => self::sinCeros($f['item']))->filter(fn ($n) => $n > 1);
        if ($repetidos->count() > 5) {
            $errores[] = "Hay {$repetidos->count()} ítems repetidos (por ejemplo {$repetidos->keys()->first()}). Si tu obra está dividida en módulos con los mismos ítems, el sistema todavía no los maneja.";
        }

        $total = '0.00';
        $vistas = [];
        foreach ($filas as $i => &$f) {
            /** @var ?PresupuestoPartida $p */
            $p = $suya[$i] ?? null;
            $f['partida_id'] = $p?->id;
            $f['programado'] = [];
            if (! $p) {
                $f['errores'][] = 'No está en el presupuesto de esta obra: revisa su ítem y su descripción.';
            } elseif (isset($vistas[$p->id])) {
                $f['errores'][] = "Se repite: ya está en la fila {$vistas[$p->id]}.";
            }
            $suma = array_sum($f['montos']);
            if ($f['parcial'] !== null && abs($suma - (float) $f['parcial']) > self::TOLERANCIA) {
                $f['errores'][] = 'Los periodos suman '.number_format($suma, 2).' y el parcial es '.number_format((float) $f['parcial'], 2).': falta repartir o sobra '.number_format(abs($suma - (float) $f['parcial']), 2).'.';
            } elseif ($suma <= 0 && $p && bccomp($p->parcial, '0', 2) > 0) {
                $f['errores'][] = 'No tiene montos en ningún periodo.';
            }
            if ($p) {
                $vistas[$p->id] ??= $f['fila'];
                if (self::sinCeros($p->item) !== self::sinCeros($f['item'])) {
                    $f['avisos'][] = "En el presupuesto es la partida {$p->item}.";
                }
                if (is_string($f['metrado']) && abs((float) $f['metrado'] - (float) $p->metrado) > 0.0001) {
                    $f['avisos'][] = 'Metrado: Excel '.self::corto($f['metrado']).', presupuesto '.self::corto((string) $p->metrado).'. Se usa el del presupuesto.';
                }
                if ($f['parcial'] !== null && abs((float) $f['parcial'] - (float) $p->parcial) > max(1, 0.001 * (float) $p->parcial)) {
                    $f['avisos'][] = 'Parcial: Excel '.number_format((float) $f['parcial'], 2).', presupuesto '.number_format((float) $p->parcial, 2).'. Se usa el del presupuesto.';
                }
                $f['item_presupuesto'] = $p->item;
                $f['descripcion_presupuesto'] = $p->descripcion;
                if ($f['errores'] === [] && $suma > 0) {
                    $f['programado'] = self::repartir($f['montos'], (string) $p->metrado, (string) $p->parcial);
                    $total = bcadd($total, $p->parcial, 2);
                }
            }
            unset($f['montos']);
        }
        unset($f);

        $faltan = $partidas->filter(fn ($p) => $p->valoriza && bccomp($p->parcial, '0', 2) > 0 && ! isset($vistas[$p->id]));
        if ($faltan->isNotEmpty()) {
            $errores[] = "{$faltan->count()} partida(s) del presupuesto no están en el cronograma: ".$faltan->take(8)->pluck('item')->implode(', ').($faltan->count() > 8 ? '…' : '').'.';
        }

        return ['periodos' => array_values($periodos), 'filas' => $filas, 'errores' => $errores, 'avisos' => $avisos, 'total' => $total,
            'con_errores' => count($errores) + count(array_filter($filas, fn ($f) => $f['errores'] !== []))];
    }

    /** @return array{0: list<string>, 1: list<string>} errores y avisos */
    private static function revisarPeriodos(array $periodos, Proyecto $proyecto): array
    {
        $errores = $avisos = [];
        $dia = fn (string $f) => date('d/m/Y', strtotime($f));
        foreach ($periodos as $i => $p) {
            if ($p['desde'] > $p['hasta']) {
                $errores[] = 'El periodo '.($i + 1)." empieza el {$dia($p['desde'])} y termina antes, el {$dia($p['hasta'])}.";
            }
            if ($i === 0) {
                continue;
            }
            $antes = $periodos[$i - 1]['hasta'];
            if ($p['desde'] <= $antes) {
                $errores[] = 'El periodo '.($i + 1)." empieza el {$dia($p['desde'])}, pero el anterior termina el {$dia($antes)}.";
            } elseif ($p['desde'] !== date('Y-m-d', strtotime("$antes +1 day"))) {
                $avisos[] = "Entre el {$dia($antes)} y el {$dia($p['desde'])} hay días sin programar.";
            }
        }
        [$inicio, $fin] = [substr((string) $proyecto->fecha_inicio, 0, 10), substr((string) $proyecto->fecha_fin, 0, 10)];
        [$desde, $hasta] = [$periodos[0]['desde'], end($periodos)['hasta']];
        if (($inicio !== '' && $inicio !== $desde) || ($fin !== '' && $fin !== $hasta)) {
            $avisos[] = "El cronograma va del {$dia($desde)} al {$dia($hasta)}, y la obra está registrada ".($inicio !== '' ? "del {$dia($inicio)}" : 'sin fecha de inicio').($fin !== '' ? " al {$dia($fin)}" : '').'.';
        }

        return [$errores, $avisos];
    }

    /**
     * La partida de cada fila: la del mismo ítem si es el mismo trabajo; las
     * que quedan, por descripción y metrado, si solo una coincide.
     *
     * @return array<int, PresupuestoPartida>
     */
    private static function emparejar(array $filas, Collection $partidas): array
    {
        $porItem = $partidas->keyBy(fn ($p) => self::sinCeros($p->item));
        $igual = fn (array $f, PresupuestoPartida $p) => self::nombre($f['descripcion']) === self::nombre($p->descripcion);
        $suya = $tomadas = [];
        foreach ($filas as $i => $f) {
            $p = $porItem[self::sinCeros($f['item'])] ?? null;
            if ($p && $igual($f, $p)) {
                $suya[$i] = $p;
                $tomadas[$p->id] = true;
            }
        }
        foreach ($filas as $i => $f) {
            if (isset($suya[$i])) {
                continue;
            }
            $hay = $partidas->filter(fn ($p) => ! isset($tomadas[$p->id]) && $igual($f, $p) && abs((float) $p->metrado - (float) $f['metrado']) < 0.0001);
            $p = $hay->count() === 1 ? $hay->first() : null;
            // El mismo ítem con otro nombre: solo si se parece bastante.
            if (! $p && ($q = $porItem[self::sinCeros($f['item'])] ?? null) && ! isset($tomadas[$q->id])) {
                similar_text(self::nombre($f['descripcion']), self::nombre($q->descripcion), $porciento);
                $p = $porciento >= 75 ? $q : null;
            }
            if ($p) {
                $suya[$i] = $p;
                $tomadas[$p->id] = true;
            }
        }

        return $suya;
    }

    /** Reparte metrado y parcial en la proporción de esos montos; el último periodo se lleva el redondeo. */
    private static function repartir(array $montos, string $metrado, string $parcial): array
    {
        $suma = array_sum($montos);
        $ultimo = array_key_last($montos);
        [$quedaM, $quedaP] = [bcadd($metrado, '0', 4), bcadd($parcial, '0', 2)];
        $r = [];
        foreach ($montos as $i => $monto) {
            $m = $i === $ultimo ? $quedaM : self::menor(number_format((float) $metrado * $monto / $suma, 4, '.', ''), $quedaM, 4);
            $p = $i === $ultimo ? $quedaP : self::menor(number_format((float) $parcial * $monto / $suma, 2, '.', ''), $quedaP, 2);
            $quedaM = bcsub($quedaM, $m, 4);
            $quedaP = bcsub($quedaP, $p, 2);
            $r[$i] = ['metrado' => $m, 'monto' => $p];
        }

        return $r;
    }

    private static function menor(string $a, string $b, int $decimales): string
    {
        return bccomp($a, $b, $decimales) > 0 ? $b : $a;
    }

    private static function nombre(string $t): string
    {
        return preg_replace('/[^A-Z0-9]/', '', ApusExcel::comparable($t));
    }

    private static function sinCeros(string $item): string
    {
        return implode('.', array_map(fn ($p) => ltrim($p, '0') ?: '0', explode('.', $item)));
    }

    private static function corto(string $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 4), '0'), '.');
    }
}
