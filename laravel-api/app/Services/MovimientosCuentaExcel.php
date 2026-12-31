<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Los movimientos de una cuenta en Excel, con el modelo del usuario: se bajan
 * y, con ese mismo modelo lleno, se suben. Al subir no se repite lo que ya
 * está (los pagos a proveedores, por ejemplo) y nada se guarda si hay errores.
 */
class MovimientosCuentaExcel
{
    public const MAX = 1000;

    private const TITULOS = ['fecha' => 'FECHA DE OPERACIÓN', 'fecha_valor' => 'FECHA DE VALOR', 'origen' => 'ORIGEN', 'concepto' => 'CONCEPTO', 'operacion' => 'NÚMERO DE OPERACIÓN', 'referencia' => 'REFERENCIA', 'cargo' => 'CARGO', 'abono' => 'ABONO', 'saldo' => 'SALDO'];

    private const LARGOS = ['concepto' => [200, 'El concepto'], 'operacion' => [40, 'El número de operación'], 'origen' => [60, 'El origen'], 'referencia' => [60, 'La referencia']];

    private const MESES = ['ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SETIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];

    /** @param array $d CuentasEmpresa::detalle; $vacio = el modelo sin movimientos, para llenarlo */
    public static function descargar(array $d, bool $vacio = false): Response
    {
        $c = $d['cuenta'];
        $libro = new Spreadsheet;
        $h = $libro->getActiveSheet()->setTitle('MOVIMIENTOS');
        $texto = fn (string $celda, ?string $v) => $v === null || $v === '' ? null : $h->setCellValueExplicit($celda, $v, DataType::TYPE_STRING);
        $fecha = fn (string $celda, string $v) => $h->setCellValue($celda, Date::PHPToExcel(new \DateTime("$v 00:00:00", new \DateTimeZone('UTC'))))->getStyle($celda)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $gris = function (string $celdas) use ($h) {
            $h->getStyle($celdas)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('A6A6A6');
            $h->getStyle($celdas)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        };

        foreach (['A1' => 'MOVIMIENTOS DE CUENTAS', 'A2' => 'DESDE', 'C2' => 'HASTA', 'A3' => 'SELECCIONAR CUENTA', 'B3' => $c['banco'], 'C3' => $c['numero'], 'A4' => 'MONEDA', 'B4' => $c['moneda_codigo']] as $celda => $v) {
            $texto($celda, $v);
        }
        $fecha('B2', $d['desde']);
        $fecha('D2', $d['hasta']);
        $h->getStyle('D2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $h->getStyle('A1:A2')->getFont()->setBold(true);
        $gris('B2');
        $gris('D2');

        foreach (array_values(self::TITULOS) as $i => $t) {
            $texto('ABCDEFGHI'[$i].'5', $t);
        }
        foreach (array_combine(range('A', 'I'), [23, 18, 20, 52, 24, 20, 14, 14, 16]) as $letra => $ancho) {
            $h->getColumnDimension($letra)->setWidth($ancho);
        }
        $texto('A6', 'SALDO INICIAL');
        $h->setCellValue('I6', $d['saldo_anterior']);
        $f = 6;
        foreach ($vacio ? [] : $d['data'] as $x) {
            $f++;
            $fecha("A$f", $x['fecha']);
            $fecha("B$f", $x['fecha_valor']);
            foreach (['C' => $x['origen'], 'D' => $x['detalle'], 'E' => $x['operacion'], 'F' => $x['referencia']] as $letra => $v) {
                $texto("$letra$f", $v);
            }
            $h->setCellValue("G$f", $x['sale'])->setCellValue("H$f", $x['entra'])->setCellValue("I$f", $x['saldo']);
        }
        if ($vacio) {
            $f += 40;
            $h->getStyle("A7:B$f")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            // Como texto: si no, Excel les cambia las últimas cifras a los números largos.
            $h->getStyle("C7:F$f")->getNumberFormat()->setFormatCode('@');
        } else {
            $f++;
            $dia = Carbon::parse($d['hasta']);
            $texto("A$f", "SALDO FINAL AL {$dia->day} DE ".self::MESES[$dia->month - 1]." DE {$dia->year}");
            $h->setCellValue("G$f", $d['sale'])->setCellValue("H$f", $d['entra'])->setCellValue("I$f", $d['saldo_final'])->mergeCells("A$f:F$f");
            $h->getStyle("A$f:I$f")->getFont()->setBold(true);
        }
        $h->getStyle("G6:I$f")->getNumberFormat()->setFormatCode('#,##0.00');
        $h->getStyle("A5:I$f")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $h->getStyle("A5:I$f")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $h->getStyle("G5:I$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $h->getStyle('A5:I5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('00B0F0');
        $h->getStyle('A5:I5')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $gris('A6');
        $gris('I6');
        $h->freezePane('A6');
        $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), 'movimientos.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Cómo quedaría cada fila del Excel, sin guardar nada: nuevo, existe, parecido (hay que decidir) o error. */
    public static function revisar(CuentaEmpresa $c, string $ruta): array
    {
        $filas = self::comparar($c, self::leer($c, $ruta));

        return ['filas' => $filas->map(fn ($x) => array_diff_key($x, ['ya' => 1])), 'resumen' => array_merge(['nuevo' => 0, 'existe' => 0, 'parecido' => 0, 'error' => 0], $filas->countBy('estado')->all()), 'cambios' => $filas->whereNotNull('cambia')->count()];
    }

    /**
     * Registra las filas nuevas y completa el origen, la referencia y la fecha de valor de las que ya estaban.
     *
     * @param array<int, int> $incluir filas «parecido» que sí se registran
     */
    public static function guardar(CuentaEmpleado $quien, CuentaEmpresa $c, string $ruta, array $incluir): array
    {
        $leidas = self::leer($c, $ruta);

        return DB::transaction(function () use ($quien, $c, $leidas, $incluir) {
            CuentaEmpresa::whereKey($c->id)->lockForUpdate()->first();
            $filas = self::comparar($c, $leidas);
            if (($e = $filas->firstWhere('estado', 'error')) !== null) {
                self::error("Fila {$e['fila']}: {$e['nota']}");
            }
            $nuevas = $filas->filter(fn ($x) => $x['estado'] === 'nuevo' || ($x['estado'] === 'parecido' && in_array($x['fila'], $incluir)));
            // El estado de cuenta puede venir de lo último a lo primero: se registra en el orden en que pasó.
            $orden = $nuevas->isNotEmpty() && $nuevas->first()['fecha'] > $nuevas->last()['fecha'] ? $nuevas->reverse() : $nuevas;
            CuentasEmpresa::moverVarios($quien, $c, $orden->map(fn ($x) => ['tipo' => $x['abono'] === null ? 'egreso' : 'ingreso', 'monto' => $x['abono'] ?? $x['cargo'], 'fecha_valor' => $x['fecha_valor'] === $x['fecha'] ? null : $x['fecha_valor']]
                + array_intersect_key($x, array_flip(['fecha', 'concepto', 'operacion', 'origen', 'referencia'])))->values());
            $cambian = $filas->whereNotNull('cambia');
            foreach ($cambian as $x) {
                CuentasEmpresa::completar($c->empresa_id, $x['ya']['clase'], $x['ya']['id'], $x['cambia']);
            }

            return ['registrados' => $nuevas->count(), 'completados' => $cambian->count()];
        });
    }

    /** Junta cada fila con el movimiento que ya está en la cuenta, si lo hay. */
    private static function comparar(CuentaEmpresa $c, Collection $filas): Collection
    {
        $buenas = $filas->whereNull('nota');
        if ($buenas->isEmpty()) {
            return $filas;
        }
        $dia = fn (string $f, int $n) => Carbon::parse($f)->addDays($n)->toDateString();
        $hay = CuentasEmpresa::detalle($c, $dia($buenas->min('fecha'), -7), $dia($buenas->max('fecha'), 7))['data']->keyBy('clave');
        $igual = fn ($a, $b) => mb_strtoupper(trim((string) $a)) === mb_strtoupper(trim((string) $b));
        $mismoMonto = fn ($m, $x) => $m['entra'] === ($x['abono'] === null ? null : (float) $x['abono']) && $m['sale'] === ($x['cargo'] === null ? null : (float) $x['cargo']);
        $tomar = function (callable $es) use (&$hay) {
            $m = $hay->first($es);
            $m && $hay->forget($m['clave']);

            return $m;
        };

        // Primero los iguales; lo que sobre se compara después con los que solo se parecen.
        $filas = $filas->map(function ($x) use ($tomar, $igual, $mismoMonto) {
            if ($x['nota'] !== null || ! ($m = $tomar(fn ($m) => $m['fecha'] === $x['fecha'] && $mismoMonto($m, $x) && $igual($m['operacion'], $x['operacion']) && ($x['operacion'] !== null || $igual($m['detalle'], $x['concepto']))))) {
                return $x;
            }
            $cambia = array_filter(['fecha_valor' => $x['fecha_valor'], 'origen' => $x['origen'], 'referencia' => $x['referencia']], fn ($v, $k) => $v !== null && $v !== $m[$k], ARRAY_FILTER_USE_BOTH);

            return ['estado' => 'existe', 'ya' => $m, 'cambia' => $cambia ?: null, 'nota' => $cambia ? 'Ya está registrado. Se le pone: '.implode(', ', array_map(fn ($k) => ['fecha_valor' => 'fecha de valor', 'origen' => 'origen', 'referencia' => 'referencia'][$k], array_keys($cambia))).'.' : 'Ya está registrado: no se repite.'] + $x;
        });

        return $filas->map(function ($x) use ($tomar, $igual, $mismoMonto, $c) {
            foreach ($x['estado'] === 'existe' ? array_slice(self::LARGOS, 2) : self::LARGOS as $campo => [$max, $nombre]) {
                if (mb_strlen((string) $x[$campo]) > $max) {
                    return ['estado' => 'error', 'cambia' => null, 'nota' => "$nombre va hasta $max letras."] + $x;
                }
            }
            if ($x['nota'] !== null) {
                return $x;
            }
            if ($x['fecha'] < $c->saldo_fecha->toDateString()) {
                return ['estado' => 'error', 'nota' => "El saldo inicial es del {$c->saldo_fecha->format('d/m/Y')}: lo anterior ya está incluido. Quita esta fila."] + $x;
            }
            $m = $tomar(fn ($m) => $mismoMonto($m, $x) && ($m['fecha'] === $x['fecha'] || ($x['operacion'] !== null && $igual($m['operacion'], $x['operacion']))));

            return $m ? ['estado' => 'parecido', 'nota' => 'Se parece a uno que ya está: '.Carbon::parse($m['fecha'])->format('d/m/Y')." · {$m['detalle']} · operación ".($m['operacion'] ?? '—').'. Márcalo solo si es otro.'] + $x : ['estado' => 'nuevo'] + $x;
        });
    }

    /** Las filas del Excel ya limpias. Con «nota» = tiene un error. */
    private static function leer(CuentaEmpresa $c, string $ruta): Collection
    {
        [$h, $titulos, $col] = self::hoja($ruta);
        self::esLaCuenta($c, $h, $titulos);
        $filas = collect();
        for ($f = $titulos + 1; $f <= $h->getHighestDataRow(); $f++) {
            $v = array_map(fn ($n) => self::valor($h, $n, $f), $col);
            $primera = ApusExcel::comparable((string) $v['fecha']);
            if (str_starts_with($primera, 'SALDO FINAL') || str_starts_with($primera, 'TOTAL')) {
                break;
            }
            // Filas vacías o solo con la fecha, como la última del modelo.
            if (str_starts_with($primera, 'SALDO') || ! array_filter([$v['concepto'], $v['operacion'], $v['cargo'], $v['abono']], fn ($x) => $x !== null)) {
                continue;
            }
            if ($filas->count() >= self::MAX) {
                self::error('El Excel tiene más de '.self::MAX.' movimientos. Súbelo por partes.');
            }
            $filas->push(self::fila($f, $v));
        }

        return $filas->isEmpty() ? self::error('El Excel no tiene movimientos: llena las filas debajo de los títulos.') : $filas;
    }

    private static function fila(int $f, array $v): array
    {
        $nota = null;
        $falla = function (string $t) use (&$nota) {
            $nota ??= $t;

            return null;
        };
        $texto = fn ($x) => ($t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $x)))) === '' ? null : $t;
        $codigo = function ($x, string $nombre) use ($texto, $falla) {
            if ((is_int($x) || is_float($x)) && abs($x) >= 1e15) {
                return $falla("$nombre es muy largo y Excel le cambia las últimas cifras. Ponle formato de texto a esa celda y escríbelo otra vez.");
            }

            return $texto(is_float($x) && floor($x) === $x ? number_format($x, 0, '', '') : $x);
        };
        $monto = function ($x, string $nombre) use ($falla) {
            $n = is_string($x) ? preg_replace('/^(S\/\.?|\$)|[\s,]/u', '', trim($x)) : $x;
            if ($n === null || $n === '' || $n === '-') {
                return null;
            }
            if (! is_numeric($n) || abs((float) $n - round((float) $n, 2)) > 0.000001 || (float) $n < 0 || (float) $n > 999999999999) {
                return $falla("$nombre debe ser un número positivo, con hasta 2 decimales.");
            }

            return round((float) $n, 2) === 0.0 ? null : number_format((float) $n, 2, '.', '');
        };
        $fecha = self::fecha($v['fecha']) ?? $falla($v['fecha'] === null ? 'Falta la fecha de operación.' : 'La fecha de operación no es válida (ejemplo: 31/12/2026).');
        $valor = $v['fecha_valor'] === null ? null : (self::fecha($v['fecha_valor']) ?? $falla('La fecha de valor no es válida (ejemplo: 31/12/2026).'));
        $x = ['fila' => $f, 'fecha' => $fecha, 'fecha_valor' => $valor, 'origen' => $codigo($v['origen'], 'El origen'), 'concepto' => $texto($v['concepto']), 'operacion' => $codigo($v['operacion'], 'El número de operación'), 'referencia' => $codigo($v['referencia'], 'La referencia'),
            'cargo' => $monto($v['cargo'], 'El cargo'), 'abono' => $monto($v['abono'], 'El abono')];
        if ($x['concepto'] === null) {
            $falla('Falta el concepto.');
        }
        if (($x['cargo'] === null) === ($x['abono'] === null)) {
            $falla($x['cargo'] === null ? 'Falta el monto: escribe el cargo o el abono.' : 'Tiene cargo y abono: debe llevar solo uno.');
        }
        if ($fecha !== null && $fecha > CuentasEmpresa::hoy()) {
            $falla('La fecha de operación no puede ser futura.');
        }

        return $x + ['estado' => $nota === null ? 'nuevo' : 'error', 'nota' => $nota, 'cambia' => null];
    }

    private static function fecha(mixed $v): ?string
    {
        if (is_int($v) || is_float($v)) {
            return $v >= 36526 && $v < 73051 ? Date::excelToDateTimeObject(floor($v))->format('Y-m-d') : null; // 2000 a 2099
        }
        [$d, $m, $a] = match (true) {
            (bool) preg_match('#^\s*(\d{1,2})[/.-](\d{1,2})[/.-](20\d{2})\s*$#', (string) $v, $p) => [$p[1], $p[2], $p[3]],
            (bool) preg_match('#^\s*(20\d{2})-(\d{1,2})-(\d{1,2})\s*$#', (string) $v, $p) => [$p[3], $p[2], $p[1]],
            default => [0, 0, 0],
        };

        return checkdate((int) $m, (int) $d, (int) $a) ? sprintf('%04d-%02d-%02d', $a, $m, $d) : null;
    }

    /** @return array{0: Worksheet, 1: int, 2: array<string, int>} la hoja, la fila de los títulos y la columna de cada uno */
    private static function hoja(string $ruta): array
    {
        try {
            $lector = IOFactory::createReaderForFile($ruta);
            $lector->setReadDataOnly(true);
            $hojas = $lector->load($ruta)->getAllSheets();
        } catch (Throwable) {
            self::error('No se pudo leer el archivo. ¿Es un Excel válido?');
        }
        $busca = array_flip(array_map(ApusExcel::comparable(...), self::TITULOS));
        foreach ($hojas as $h) {
            for ($f = 1; $f <= min(30, $h->getHighestDataRow()); $f++) {
                $col = [];
                for ($n = 1; $n <= 20; $n++) {
                    if (($que = $busca[ApusExcel::comparable(trim((string) self::valor($h, $n, $f)))] ?? null) !== null) {
                        $col[$que] ??= $n;
                    }
                }
                if (count(array_diff_key(self::TITULOS, $col, ['saldo' => 1])) === 0) {
                    return [$h, $f, array_diff_key($col, ['saldo' => 1])];
                }
            }
        }
        self::error('No encontré los títulos del modelo ('.implode(', ', self::TITULOS).'). Baja el modelo y llénalo.');
    }

    /** Si arriba dice el número de cuenta, debe ser el de esta. */
    private static function esLaCuenta(CuentaEmpresa $c, Worksheet $h, int $titulos): void
    {
        for ($f = 1; $f < $titulos; $f++) {
            if (! str_contains(ApusExcel::comparable((string) self::valor($h, 1, $f)), 'CUENTA') || str_starts_with(ApusExcel::comparable((string) self::valor($h, 1, $f)), 'MOVIMIENTOS')) {
                continue;
            }
            $n = self::valor($h, 3, $f);
            $n = mb_strtoupper(preg_replace('/\s+/u', '', is_float($n) ? number_format($n, 0, '', '') : (string) $n));
            if ($n !== '' && $n !== $c->numero) {
                self::error("Ese Excel es de la cuenta $n y elegiste {$c->banco} {$c->numero}. Elige la cuenta correcta o corrige el número en el Excel.");
            }
        }
    }

    /** Lo escrito en la celda; de una fórmula, su último resultado. Vacía = null. */
    private static function valor(Worksheet $h, int $columna, int $fila): mixed
    {
        if (! $h->cellExists([$columna, $fila])) {
            return null;
        }
        $celda = $h->getCell([$columna, $fila]);
        $v = $celda->isFormula() ? $celda->getOldCalculatedValue() : $celda->getValue();
        $v = is_int($v) || is_float($v) || $v === null ? $v : trim((string) $v);

        return $v === '' ? null : $v;
    }

    private static function error(string $texto): never
    {
        throw ValidationException::withMessages(['archivo' => [$texto]]);
    }
}
