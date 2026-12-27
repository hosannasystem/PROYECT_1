<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\PresupuestoGasto;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lee el Excel del presupuesto TYM (tiempo y materiales): la hoja del costo
 * directo (cantidad × horas × meses × precio), la del gasto general (con días
 * en vez de horas) y, del pie, la utilidad y otros costos. Manda el subtotal
 * escrito en el Excel: si no multiplicó los meses o los días, aquí tampoco (se
 * dejan vacíos y se avisa). No guarda nada.
 */
class TymExcel
{
    public const FILAS_MAXIMO = 2000;

    /** Cómo se llaman las horas y los meses en presupuesto_gastos. */
    private const EN_GASTOS = ['horas' => 'incidencia', 'meses' => 'duracion'];

    private const PIE = '/^(TOTAL\b.*|COSTO DIRECTO|GASTOS? GENERAL(ES)?|UTILIDAD|OTROS|SUB ?TOTAL|IGV)$/';

    public static function revisar(string $ruta): array
    {
        $hojas = GastosExcel::hojas($ruta);
        $directo = $gastos = null;
        foreach ($hojas as $h) {
            [$fila, $col, $esGasto] = self::titulos($h);
            if ($fila === null) {
                continue;
            }
            if ($esGasto) {
                $gastos ??= self::hoja($h, $fila, $col, true);
            } else {
                $directo ??= self::hoja($h, $fila, $col, false);
            }
        }
        if (! $directo) {
            throw ValidationException::withMessages(['archivo' => ['No encontré la hoja del costo directo TYM. Debe tener las columnas ITEM, DESCRIPCION, CANTIDAD, UNIDAD DE MEDIDA, CANTIDAD DE HH, CANTIDAD DE MESES, PRECIO UNITARIO y SUBTOTAL.']]);
        }
        if ($gastos) {
            $enDirecto = array_column(array_filter($directo['filas'], fn ($f) => $f['centro_costo'] !== null), 'fila', 'centro_costo');
            foreach ($gastos['filas'] as &$f) {
                if (isset($enDirecto[$f['centro_costo'] ?? ''])) {
                    $f['avisos'][] = "El centro de costo {$f['centro_costo']} también está en el costo directo (fila {$enDirecto[$f['centro_costo']]}).";
                }
            }
            unset($f);
        }

        return ['directo' => $directo, 'gastos' => $gastos] + GastosExcel::resumen($hojas);
    }

    /** @return array{0: ?int, 1: array<string, int>, 2: bool} fila de los títulos, la columna de cada uno y si es la del gasto general */
    private static function titulos(Worksheet $h): array
    {
        $columnas = min(20, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
        for ($f = 1; $f <= min(30, $h->getHighestDataRow()); $f++) {
            $col = [];
            for ($c = 1; $c <= $columnas; $c++) {
                $t = ApusExcel::comparable(ApusExcel::escrito($h, $c, $f));
                $que = match (true) {
                    str_starts_with($t, 'CENTRO') => 'centro_costo',
                    $t === 'ITEM' => 'item',
                    str_starts_with($t, 'DESCRIPCION') => 'descripcion',
                    str_starts_with($t, 'UNIDAD'), $t === 'UND', $t === 'UND.' => 'unidad',
                    (bool) preg_match('/^(CANTIDAD|CANT\.?) DE (HH|HM|HORAS)/', $t) => 'horas',
                    (bool) preg_match('/^(CANTIDAD|CANT\.?) DE DIAS/', $t) => 'dias',
                    (bool) preg_match('/^(CANTIDAD|CANT\.?) DE MESES/', $t) => 'meses',
                    str_starts_with($t, 'CANTIDAD'), $t === 'CANT.' => 'cantidad',
                    str_starts_with($t, 'PRECIO') => 'precio',
                    str_starts_with($t, 'SUBTOTAL'), str_starts_with($t, 'SUB TOTAL'), str_starts_with($t, 'PARCIAL') => 'parcial',
                    default => null,
                };
                if ($que !== null) {
                    $col[$que] ??= $c;
                }
            }
            if (isset($col['item'], $col['descripcion'], $col['unidad'], $col['cantidad'], $col['meses'], $col['precio'], $col['parcial']) && (isset($col['horas']) || isset($col['dias']))) {
                $esGasto = ! isset($col['horas']);
                $col['horas'] ??= $col['dias'];

                return [$f, $col, $esGasto];
            }
        }

        return [null, [], false];
    }

    /** @return array{filas: array<int, array<string, mixed>>, con_errores: int, total: string, total_excel: ?string} */
    private static function hoja(Worksheet $h, int $titulos, array $col, bool $esGasto): array
    {
        $ultima = $h->getHighestDataRow();
        if ($ultima - $titulos > self::FILAS_MAXIMO) {
            throw ValidationException::withMessages(['archivo' => ["La hoja «{$h->getTitle()}» tiene más de ".self::FILAS_MAXIMO.' filas.']]);
        }
        $filas = [];
        $vistos = [];
        $totalExcel = null;
        for ($f = $titulos + 1; $f <= $ultima; $f++) {
            $item = trim(ltrim(ApusExcel::texto($h, $col['item'], $f), "'`´ "));
            $descripcion = ApusExcel::texto($h, $col['descripcion'], $f);
            $primera = ApusExcel::comparable($item !== '' ? $item : $descripcion);
            if (preg_match(self::PIE, $primera)) {
                if (str_starts_with($primera, 'TOTAL')) {
                    $t = ApusExcel::numero($h, $col['parcial'], $f);
                    $totalExcel = is_string($t) ? Apu::redondear($t, 2) : null;
                }

                break;
            }
            if ($item === '' && $descripcion === '' && ApusExcel::texto($h, $col['parcial'], $f) === '') {
                continue;
            }
            // Los grupos pueden venir con el número y el nombre juntos: «3.- COSTO DIRECTO - EQUIPOS».
            if ($descripcion === '' && preg_match('/^(G?\d+(?:\.\d+)*)[\s.\-–—):]+(\p{L}.*)$/iu', $item, $m)) {
                [$item, $descripcion] = [$m[1], $m[2]];
            }
            $filas[] = self::fila($h, $f, $col, strtoupper(preg_replace('/\s+/', '', $item)), $descripcion, $esGasto, $vistos);
        }
        if (! $filas) {
            throw ValidationException::withMessages(['archivo' => ["La hoja «{$h->getTitle()}» no tiene filas."]]);
        }
        self::revisarRepetidos($filas, $vistos);
        self::ponerAvisos($filas, $vistos);

        // Los días y los meses del gasto general van en las columnas de siempre.
        if ($esGasto) {
            foreach ($filas as &$x) {
                foreach (self::EN_GASTOS as $de => $a) {
                    $x[$a] = $x[$de];
                    unset($x[$de]);
                }
            }
            unset($x);
        }
        $calculadas = array_map(fn ($x) => $esGasto ? $x : $x + ['incidencia' => $x['horas'], 'duracion' => $x['meses']], $filas);
        [$calculadas, $total] = PresupuestoGasto::calcular($calculadas);
        if (! $esGasto) {
            $calculadas = array_map(fn ($x) => array_diff_key($x['es_titulo'] ? ['horas' => null, 'meses' => null] + $x : $x, ['incidencia' => 1, 'duracion' => 1]), $calculadas);
        }

        return ['filas' => $calculadas, 'con_errores' => count(array_filter($calculadas, fn ($x) => $x['errores'])), 'total' => $total, 'total_excel' => $totalExcel];
    }

    private static function fila(Worksheet $h, int $f, array $col, string $item, string $descripcion, bool $esGasto, array &$vistos): array
    {
        if ($esGasto && preg_match('/^\d/', $item)) {
            $item = 'G'.$item; // los del gasto general llevan G, para no confundirse con el costo directo
        }
        $centro = isset($col['centro_costo']) ? mb_strtoupper(ltrim(ApusExcel::texto($h, $col['centro_costo'], $f), "'`´ ")) : '';
        $x = ['fila' => $f, 'item' => $item, 'descripcion' => $descripcion, 'centro_costo' => $centro === '' ? null : $centro,
            'unidad' => ApusExcel::texto($h, $col['unidad'], $f) ?: null, 'errores' => [], 'avisos' => []];
        if (! preg_match($esGasto ? '/^G\d+(\.\d+)*$/' : '/^\d+(\.\d+)*$/', $item) || strlen($item) > 40) {
            $ejemplo = $esGasto ? 'G1.01' : '2.1.1';
            $x['errores'][] = $item === '' ? "Falta el ítem (ejemplo {$ejemplo})." : "El ítem «{$item}» no es válido (ejemplo {$ejemplo}).";
        } else {
            $vistos[$item][] = $f;
        }
        if ($descripcion === '' || mb_strlen($descripcion) > 500) {
            $x['errores'][] = $descripcion === '' ? 'Falta la descripción.' : 'La descripción tiene más de 500 letras.';
        }
        foreach (['unidad' => 'La unidad', 'centro_costo' => 'El centro de costo'] as $c => $que) {
            if (mb_strlen((string) $x[$c]) > 20) {
                $x['errores'][] = "{$que} tiene más de 20 letras.";
            }
        }
        foreach (['cantidad' => 'La cantidad', 'horas' => $esGasto ? 'La cantidad de días' : 'La cantidad de horas', 'meses' => 'La cantidad de meses', 'precio' => 'El precio unitario'] as $c => $que) {
            $n = ApusExcel::numero($h, $col[$c], $f);
            if ($n === false) {
                $x['errores'][] = "{$que} no es un número válido.";
            }
            $x[$c] = is_string($n) ? Apu::redondear($n, 4) : null;
        }
        $x['parcial_excel'] = is_string($n = ApusExcel::numero($h, $col['parcial'], $f)) ? Apu::redondear($n, 2) : null;

        return $x;
    }

    /** Ítems y centros de costo repetidos, y grupos que faltan. */
    private static function revisarRepetidos(array &$filas, array $vistos): void
    {
        $centros = [];
        foreach ($filas as &$x) {
            $suyas = $vistos[$x['item']] ?? [];
            if (count($suyas) > 1 && $suyas[0] !== $x['fila']) {
                $x['errores'][] = "El ítem {$x['item']} está repetido (también en la fila {$suyas[0]}). Cambia uno de los dos, junto con sus filas de abajo: por ejemplo, ".self::libre($x['item'], $vistos).' está libre.';
            }
            if ($x['centro_costo'] !== null) {
                if (isset($centros[$x['centro_costo']])) {
                    $x['errores'][] = "El centro de costo {$x['centro_costo']} está repetido (también en la fila {$centros[$x['centro_costo']]}).";
                }
                $centros[$x['centro_costo']] ??= $x['fila'];
            }
            $padre = PresupuestoGasto::padre($x['item']);
            if ($padre !== null && ! $x['errores'] && ! isset($vistos[$padre])) {
                $x['errores'][] = "Falta la fila de su grupo, {$padre}.";
            }
        }
    }

    private static function libre(string $item, array $vistos): string
    {
        preg_match('/^(.*?)(\d+)$/', $item, $m);
        do {
            $m[2] = str_pad((string) ((int) $m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
        } while (isset($vistos[$m[1].$m[2]]));

        return $m[1].$m[2];
    }

    /** Lo que se puede guardar, pero conviene mirar. También ajusta la fila al subtotal del Excel. */
    private static function ponerAvisos(array &$filas, array $vistos): void
    {
        $grupos = [];
        foreach (array_keys($vistos) as $item) {
            $grupos[PresupuestoGasto::padre((string) $item) ?? ''] = true;
        }
        foreach ($filas as &$x) {
            if ($x['errores'] || count($vistos[$x['item']]) > 1) {
                continue; // con un ítem repetido no se sabe cuál es el grupo
            }
            if (isset($grupos[$x['item']])) {
                if (array_filter([$x['cantidad'], $x['horas'], $x['meses'], $x['precio']], fn ($v) => $v !== null)) {
                    $x['avisos'][] = 'Es un grupo: no se toman sus números, suma las filas de abajo.';
                }
                foreach (['unidad', 'cantidad', 'horas', 'meses', 'precio'] as $c) {
                    $x[$c] = null;
                }
            } elseif ($x['precio'] === null) {
                $x['avisos'][] = 'Sin precio: queda en 0.';
            } elseif ($x['cantidad'] === null) {
                $x['cantidad'] = '1.0000';
                $x['avisos'][] = 'Falta la cantidad: se toma 1.';
            }
            if ($x['precio'] !== null && $x['parcial_excel'] !== null) {
                self::seguirSubtotal($x);
            }
        }
    }

    private static function seguirSubtotal(array &$x): void
    {
        $sale = fn (?string $horas, ?string $meses) => PresupuestoGasto::parcial($horas, $x['cantidad'], $meses, $x['precio']);
        $igual = fn (string $p) => abs((float) bcsub($x['parcial_excel'], $p, 2)) <= 0.02;
        $calculado = $sale($x['horas'], $x['meses']);
        if ($igual($calculado)) {
            return;
        }
        $deQue = str_starts_with($x['item'], 'G') ? 'días' : 'horas';
        $formas = [[['meses'], 'los meses'], [['horas'], $deQue === 'días' ? 'los días' : 'las horas'], [['horas', 'meses'], "ni {$deQue} ni meses"]];
        foreach ($formas as [$sin, $texto]) {
            if ($igual($sale(...array_map(fn ($c) => in_array($c, $sin, true) ? null : $x[$c], ['horas', 'meses'])))) {
                foreach ($sin as $c) {
                    $x[$c] = null;
                }
                $x['avisos'][] = "Tu Excel no multiplica {$texto}: se respeta su subtotal, ".number_format((float) $x['parcial_excel'], 2).' (multiplicando todo serían '.number_format((float) $calculado, 2).').';

                return;
            }
        }
        $x['avisos'][] = 'En tu Excel el subtotal es '.number_format((float) $x['parcial_excel'], 2).'; aquí sale '.number_format((float) $calculado, 2)." (cantidad × {$deQue} × meses × precio).";
    }
}
