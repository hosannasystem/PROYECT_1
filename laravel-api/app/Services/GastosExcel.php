<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\PresupuestoGasto;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Lee los gastos generales del Excel de Control de proyecto: la hoja con las
 * columnas Item, Descripción, Unidad, Incidencia, Cantidad, Duración, Unitario
 * y Parcial. Si en el libro está el resumen del presupuesto, toma de ahí la
 * utilidad (%) y otros costos. No guarda nada.
 */
class GastosExcel
{
    public const FILAS_MAXIMO = 1000;

    private const NUMEROS = ['incidencia' => 'la incidencia', 'cantidad' => 'la cantidad', 'duracion' => 'la duración', 'precio' => 'el precio unitario'];

    public static function revisar(string $ruta): array
    {
        $hojas = self::hojas($ruta);
        foreach ($hojas as $h) {
            [$fila, $col] = self::titulos($h);
            if ($fila !== null) {
                return self::filas($h, $fila, $col) + self::resumen($hojas);
            }
        }
        throw ValidationException::withMessages(['archivo' => ['No encontré la hoja de gastos generales. Debe tener las columnas Item, Descripción, Unidad, Incidencia, Cantidad, Duración, Unitario y Parcial.']]);
    }

    /** @return array<int, Worksheet> */
    public static function hojas(string $ruta): array
    {
        try {
            $lector = IOFactory::createReaderForFile($ruta);
            $lector->setReadDataOnly(true);

            return $lector->load($ruta)->getAllSheets();
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
    }

    /** @return array{0: ?int, 1: array<string, int>} fila de los títulos y la columna de cada uno */
    private static function titulos(Worksheet $h): array
    {
        $columnas = min(20, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
        for ($f = 1; $f <= min(30, $h->getHighestDataRow()); $f++) {
            $col = [];
            for ($c = 1; $c <= $columnas; $c++) {
                $t = ApusExcel::comparable(ApusExcel::escrito($h, $c, $f));
                $que = match (true) {
                    $t === 'ITEM' => 'item',
                    str_starts_with($t, 'DESCRIPCION') => 'descripcion',
                    str_starts_with($t, 'UNIDAD'), $t === 'UND', $t === 'UND.' => 'unidad',
                    str_starts_with($t, 'INCIDENCIA') => 'incidencia',
                    str_starts_with($t, 'CANTIDAD') => 'cantidad',
                    str_starts_with($t, 'DURACION') => 'duracion',
                    str_starts_with($t, 'UNITARIO'), str_starts_with($t, 'PRECIO') => 'precio',
                    str_starts_with($t, 'PARCIAL') => 'parcial',
                    default => null,
                };
                if ($que !== null) {
                    $col[$que] ??= $c;
                }
            }
            if (count($col) === 8) {
                return [$f, $col];
            }
        }

        return [null, []];
    }

    private static function filas(Worksheet $h, int $titulos, array $col): array
    {
        $ultima = $h->getHighestDataRow();
        if ($ultima - $titulos > self::FILAS_MAXIMO) {
            throw ValidationException::withMessages(['archivo' => ['La hoja de gastos generales tiene más de '.self::FILAS_MAXIMO.' filas.']]);
        }
        $filas = [];
        $vistos = [];
        $totalExcel = null;
        for ($f = $titulos + 1; $f <= $ultima; $f++) {
            $item = strtoupper(preg_replace('/\s+/', '', ApusExcel::texto($h, $col['item'], $f)));
            $descripcion = ApusExcel::texto($h, $col['descripcion'], $f);
            if ($item === '') {
                $primera = '';
                for ($c = 1; $c <= $col['descripcion'] && $primera === ''; $c++) {
                    $primera = ApusExcel::comparable(ApusExcel::texto($h, $c, $f));
                }
                if (str_starts_with($primera, 'TOTAL')) {
                    $t = ApusExcel::numero($h, $col['parcial'], $f);
                    $totalExcel = is_string($t) ? Apu::redondear($t, 2) : null;

                    break;
                }
                if ($descripcion === '' && ApusExcel::texto($h, $col['parcial'], $f) === '') {
                    continue;
                }
            }
            $x = ['fila' => $f, 'item' => $item, 'descripcion' => $descripcion, 'unidad' => ApusExcel::texto($h, $col['unidad'], $f) ?: null, 'errores' => [], 'avisos' => []];
            if (! preg_match('/^[A-Z]*\d+(\.\d+)*$/', $item) || strlen($item) > 40) {
                $x['errores'][] = $item === '' ? 'Falta el ítem (ejemplo G1.2.1).' : "El ítem «{$item}» no es válido (ejemplo G1.2.1).";
            } elseif (isset($vistos[$item])) {
                $x['errores'][] = "El ítem {$item} está repetido (fila {$vistos[$item]}).";
            } else {
                $vistos[$item] = $f;
            }
            if ($descripcion === '' || mb_strlen($descripcion) > 500) {
                $x['errores'][] = $descripcion === '' ? 'Falta la descripción.' : 'La descripción tiene más de 500 letras.';
            }
            if (mb_strlen((string) $x['unidad']) > 20) {
                $x['errores'][] = 'La unidad tiene más de 20 letras.';
            }
            foreach (self::NUMEROS as $c => $que) {
                $n = ApusExcel::numero($h, $col[$c], $f);
                if ($n === false) {
                    $x['errores'][] = ucfirst($que).' no es un número válido.';
                }
                $x[$c] = is_string($n) ? Apu::redondear($n, 4) : null;
            }
            $x['parcial_excel'] = ($n = ApusExcel::numero($h, $col['parcial'], $f)) ? Apu::redondear($n, 2) : null;
            $filas[] = $x;
        }
        if (! $filas) {
            throw ValidationException::withMessages(['archivo' => ['La hoja de gastos generales no tiene filas.']]);
        }

        foreach ($filas as &$x) {
            $padre = PresupuestoGasto::padre($x['item']);
            if ($padre !== null && ! $x['errores'] && ! isset($vistos[$padre])) {
                $x['errores'][] = "Falta la fila de su grupo, {$padre}.";
            }
        }
        unset($x);
        $conHijas = array_flip(array_filter(array_map(fn ($x) => PresupuestoGasto::padre($x['item']), $filas)));
        foreach ($filas as &$x) {
            if (isset($conHijas[$x['item']])) {
                if (array_filter(array_intersect_key($x, self::NUMEROS), fn ($v) => $v !== null)) {
                    $x['avisos'][] = 'Es un título: no se toman sus números, suma las filas de abajo.';
                }

                continue;
            }
            if ($x['precio'] === null) {
                $x['avisos'][] = 'Sin precio: queda en 0.';
            } else {
                $faltan = array_filter(['incidencia', 'cantidad', 'duracion'], fn ($c) => $x[$c] === null);
                foreach ($faltan as $c) {
                    $x[$c] = '1.0000';
                }
                if ($faltan) {
                    $x['avisos'][] = 'Falta '.implode(' y ', array_map(fn ($c) => self::NUMEROS[$c], $faltan)).': se toma 1.';
                }
            }
        }
        unset($x);
        [$filas, $total] = PresupuestoGasto::calcular($filas);
        foreach ($filas as &$x) {
            if (! $x['es_titulo'] && $x['parcial_excel'] !== null && abs((float) bcsub($x['parcial_excel'], $x['parcial'], 2)) > 0.02) {
                $x['avisos'][] = "En tu Excel el parcial es {$x['parcial_excel']}; aquí sale {$x['parcial']} (incidencia × cantidad × duración × precio).";
            }
        }

        return ['filas' => $filas, 'con_errores' => count(array_filter($filas, fn ($x) => $x['errores'])), 'total' => $total, 'total_excel' => $totalExcel];
    }

    /** La utilidad (0.10 o 10 %) y otros costos, si alguna hoja trae el resumen del presupuesto. */
    public static function resumen(array $hojas): array
    {
        $r = ['utilidad_porcentaje' => null, 'otros_costos' => null];
        foreach ($hojas as $h) {
            $columnas = min(15, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
            for ($f = 1; $f <= min(6000, $h->getHighestDataRow()); $f++) {
                for ($c = 1; $c <= 4; $c++) {
                    $t = ApusExcel::comparable(ApusExcel::escrito($h, $c, $f));
                    if (! preg_match('/^(UTILIDAD\b|OTROS( COSTOS)?$)/', $t, $m)) {
                        continue;
                    }
                    $numeros = [];
                    for ($k = $c + 1; $k <= $columnas; $k++) {
                        $n = ApusExcel::numero($h, $k, $f);
                        if (is_string($n)) {
                            $numeros[] = $n;
                        }
                    }
                    if ($m[1] === 'UTILIDAD' && count($numeros) > 1 && bccomp($numeros[0], '1', 8) <= 0) {
                        $r['utilidad_porcentaje'] ??= Apu::redondear(bcmul($numeros[0], '100', 8), 4);
                    } elseif ($m[1] !== 'UTILIDAD' && $numeros) {
                        $r['otros_costos'] ??= Apu::redondear(end($numeros), 2);
                    }
                }
            }
        }

        return $r;
    }
}
