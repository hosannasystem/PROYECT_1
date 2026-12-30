<?php

namespace App\Services;

use App\Models\Planilla;
use App\Models\Proyecto;
use App\Models\Trabajador;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lee la planilla quincenal de construcción civil: arriba AÑO, NOMINA, Nº
 * QUINCENA y el periodo (DESDE y HASTA); abajo DNI, APELLIDOS Y NOMBRES,
 * F.INGRESO, CATEGORIA y TOTAL GASTO DE PLANILLA; al final, el total. El total
 * que vale es la suma de las filas. No guarda nada. Lo que sirve igual para la
 * planilla mensual (PlanillaMensualExcel) es público.
 */
class PlanillaExcel
{
    public const DATOS = ['dni', 'nombre', 'ingreso', 'categoria', 'monto'];

    public const CATEGORIAS = ['OPERARIO', 'OFICIAL', 'PEON'];

    private const FILAS_MAXIMO = 2000;

    private const OBLIGATORIAS = ['dni' => 'DNI', 'nombre' => 'APELLIDOS Y NOMBRES', 'categoria' => 'CATEGORIA', 'monto' => 'TOTAL GASTO DE PLANILLA'];

    public const TITULOS = ['dni' => '/^(DNI|N.{0,3} ?(DE )?(DNI|DOC))/', 'nombre' => '/NOMBRE/', 'ingreso' => '/INGRESO/', 'categoria' => '/CATEGORIA|CARGO/', 'monto' => '/(TOTAL|GASTO|COSTO).*PLANILLA/'];

    /** @return array{hoja: string, desde: string, hasta: string, nomina: ?string, filas: list<array<string, mixed>>, total: string, total_excel: ?string, errores: list<string>, avisos: list<string>, reemplaza: ?array<string, mixed>, con_errores: bool} */
    public static function revisar(string $ruta, Proyecto $proyecto): array
    {
        return self::leer(...[...self::buscarHoja($ruta, self::TITULOS, self::OBLIGATORIAS), $proyecto]);
    }

    /**
     * La hoja con la planilla, su fila de títulos y sus columnas.
     *
     * @param  array<string, string>  $formas  cómo se reconoce cada título
     * @param  array<string, string>  $obligatorias  su nombre, para decir cuál falta
     * @return array{0: Worksheet, 1: int, 2: array<string, int>}
     */
    public static function buscarHoja(string $ruta, array $formas, array $obligatorias): array
    {
        $casi = [];
        foreach (CronogramaExcel::hojas($ruta) as $h) {
            [$titulos, $col] = self::titulos($h, $formas);
            if (count($col) >= 3 && count($col) > count($casi)) {
                $casi = $col;
            }
            if (array_diff_key($obligatorias, $col) === []) {
                return [$h, $titulos, $col];
            }
        }
        throw ValidationException::withMessages(['archivo' => [$casi ? 'Falta la columna '.implode(' y la columna ', array_diff_key($obligatorias, $casi)).'.'
            : 'No se encontró la planilla. Debe tener los títulos '.implode(', ', $obligatorias).' y F.INGRESO.']]);
    }

    /** La fila de títulos con más columnas conocidas. @return array{0: int, 1: array<string, int>} */
    private static function titulos(Worksheet $h, array $formas): array
    {
        $mejor = [0, []];
        $columnas = min(40, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
        for ($f = 1; $f <= min(40, $h->getHighestDataRow()); $f++) {
            $col = [];
            for ($c = 1; $c <= $columnas; $c++) {
                $t = HorasTym::clave(ApusExcel::escrito($h, $c, $f));
                foreach ($t === '' ? [] : $formas as $que => $forma) {
                    if (! isset($col[$que]) && preg_match($forma, $t)) {
                        $col[$que] = $c;

                        break;
                    }
                }
            }
            if (count($col) > count($mejor[1])) {
                $mejor = [$f, $col];
            }
        }

        return $mejor;
    }

    private static function leer(Worksheet $h, int $titulos, array $col, Proyecto $proyecto): array
    {
        [$errores, $avisos] = [[], []];
        $arriba = self::arriba($h, $titulos);
        [$desde, $hasta] = self::periodo($arriba, $errores, $avisos);
        [$leidas, $totalExcel] = self::filas($h, $titulos, $col);
        $filas = self::comparar(self::repetidos(array_map(fn ($x) => self::fila(...$x), $leidas)), $proyecto, $hasta);
        $total = self::total($filas, $totalExcel, 'los trabajadores', $errores, $avisos);
        $previa = $desde ? Planilla::where('proyecto_id', $proyecto->id)->whereDate('desde', $desde)->first() : null;

        return ['hoja' => $h->getTitle(), 'desde' => $desde, 'hasta' => $hasta, 'nomina' => ($arriba['NOMINA'] ?? '') === '' ? null : mb_strtoupper(mb_substr($arriba['NOMINA'], 0, 100)),
            'filas' => $filas, 'total' => $total, 'total_excel' => $totalExcel, 'errores' => $errores, 'avisos' => $avisos,
            'reemplaza' => $previa ? ['total' => $previa->total, 'subido_nombre' => $previa->subido_nombre, 'subido_en' => $previa->created_at->toIso8601String()] : null,
            'con_errores' => $errores !== [] || array_filter(array_column($filas, 'errores')) !== []];
    }

    /** Lo escrito debajo de los títulos hasta la fila del total. @return array{0: list<array{0: int, 1: array<string, string>, 2: ?string}>, 1: ?string} fila, textos y monto de cada una; el total del Excel */
    public static function filas(Worksheet $h, int $titulos, array $col): array
    {
        $filas = [];
        $totalExcel = null;
        $ultima = min($h->getHighestDataRow(), $titulos + self::FILAS_MAXIMO + 5);
        for ($f = $titulos + 1; $f <= $ultima; $f++) {
            $x = array_map(fn (int $c) => ApusExcel::escrito($h, $c, $f), $col) + ['ingreso' => ''];
            $monto = self::numero($x['monto']);
            if ($x['dni'] === '' || preg_match('/^TOTAL/', HorasTym::clave($x['dni']))) {
                if (self::esTotal($h, $f, $col['monto'])) {
                    $totalExcel = $monto === null ? null : bcadd($monto, '0', 2);

                    break;
                }
                if ($x['dni'] === '' && $x['nombre'] === '' && ($monto === null || bccomp($monto, '0', 2) === 0)) {
                    continue;
                }
            }
            $filas[] = [$f, $x, $monto];
        }

        return [$filas, $totalExcel];
    }

    /** La suma de las filas; avisa si el total del Excel es otro. */
    public static function total(array $filas, ?string $totalExcel, string $quienes, array &$errores, array &$avisos): string
    {
        if ($filas === []) {
            $errores[] = 'No hay nadie debajo de los títulos.';
        } elseif (count($filas) > self::FILAS_MAXIMO) {
            $errores[] = 'Son demasiadas filas (máximo '.self::FILAS_MAXIMO.').';
        }
        $total = array_reduce($filas, fn ($t, $x) => bcadd($t, $x['monto'] ?? '0', 2), '0.00');
        if ($totalExcel === null) {
            $avisos[] = 'Tu Excel no tiene la fila del total: se usará la suma de '.$quienes.'.';
        } elseif (abs((float) bcsub($total, $totalExcel, 2)) > 0.05) { // 5 céntimos: decimales que Excel no muestra
            $avisos[] = 'El total de tu Excel ('.number_format((float) $totalExcel, 2).') no es la suma de '.$quienes.' ('.number_format((float) $total, 2).'): hay '.number_format(abs((float) bcsub($total, $totalExcel, 2)), 2).' de diferencia. Se guardará la suma.';
        }

        return $total;
    }

    /** Los datos de encima de los títulos: DESDE y HASTA tienen su valor debajo; los demás, a la derecha. @return array<string, string> */
    public static function arriba(Worksheet $h, int $titulos): array
    {
        $r = [];
        $columnas = min(40, Coordinate::columnIndexFromString($h->getHighestDataColumn()));
        for ($f = 1; $f < $titulos; $f++) {
            for ($c = 1; $c <= $columnas; $c++) {
                $t = rtrim(HorasTym::clave(ApusExcel::escrito($h, $c, $f)), ': ');
                $que = match (true) {
                    in_array($t, ['DESDE', 'HASTA', 'NOMINA', 'MES'], true) => $t, in_array($t, ['ANO', 'EJERCICIO'], true) => 'ANO', (bool) preg_match('/^N.{0,4} ?(DE )?QUINCENA$|^QUINCENA$/', $t) => 'QUINCENA', default => null,
                };
                if ($que === null || isset($r[$que])) {
                    continue;
                }
                $derecha = '';
                for ($d = $c + 1; $d <= min($columnas, $c + 4) && $derecha === ''; $d++) {
                    $derecha = ApusExcel::escrito($h, $d, $f);
                }
                $debajo = $f + 1 < $titulos ? ApusExcel::escrito($h, $c, $f + 1) : '';
                $r[$que] = in_array($que, ['DESDE', 'HASTA'], true) ? (self::fecha($debajo) ?? self::fecha($derecha) ?? '') : $derecha;
            }
        }

        return $r;
    }

    /** @return array{0: ?string, 1: ?string} la quincena; null si las fechas no son de una */
    private static function periodo(array $arriba, array &$errores, array &$avisos): array
    {
        [$desde, $hasta] = [$arriba['DESDE'] ?? '', $arriba['HASTA'] ?? ''];
        if ($desde === '' || $hasta === '') {
            $errores[] = 'Falta el periodo: escribe la fecha debajo de DESDE y de HASTA.';

            return [null, null];
        }
        $d = Carbon::parse($desde);
        if (! ($d->day === 1 && $hasta === $d->copy()->day(15)->toDateString()) && ! ($d->day === 16 && $hasta === $d->copy()->endOfMonth()->toDateString())) {
            $errores[] = "El periodo va del {$d->format('d/m/Y')} al ".Carbon::parse($hasta)->format('d/m/Y').' y no es una quincena: debe ser del 1 al 15 o del 16 a fin de mes.';

            return [null, null];
        }
        if ($desde > now('America/Lima')->toDateString()) {
            $errores[] = "Esa quincena todavía no empieza ({$d->format('d/m/Y')}).";
        }
        $n = $d->day === 1 ? 1 : 2;
        if (is_numeric($arriba['ANO'] ?? null) && (int) $arriba['ANO'] !== $d->year) {
            $avisos[] = "Arriba dice año {$arriba['ANO']}, pero el periodo es de {$d->year}. Vale el periodo.";
        }
        if (is_numeric($arriba['QUINCENA'] ?? null) && (int) $arriba['QUINCENA'] !== $n) {
            $avisos[] = "Arriba dice quincena {$arriba['QUINCENA']}, pero por sus fechas es la $n. Valen las fechas.";
        }

        return [$desde, $hasta];
    }

    /** @param  array<string, string>  $x */
    private static function fila(int $f, array $x, ?string $monto): array
    {
        [$errores, $avisos] = [[], []];
        $dni = self::dni($x['dni'], $errores, $avisos);
        self::revisarNombre($x['nombre'], $errores);
        $categoria = mb_substr(HorasTym::clave($x['categoria']), 0, 100);
        if ($categoria === '') {
            $errores[] = 'Falta la categoría.';
        } elseif (! in_array($categoria, self::CATEGORIAS, true)) {
            $avisos[] = "La categoría $categoria no es operario, oficial ni peón: saldrá aparte.";
        }
        $monto = self::monto($monto, 'el total gasto de planilla', $errores, $avisos);

        return ['fila' => $f, 'dni' => $dni, 'nombre' => mb_strtoupper($x['nombre']), 'ingreso' => self::ingreso($x['ingreso'], $avisos), 'categoria' => $categoria, 'monto' => $monto, 'errores' => $errores, 'avisos' => $avisos];
    }

    public static function dni(string $escrito, array &$errores, array &$avisos): string
    {
        $dni = mb_strtoupper(str_replace([' ', '.', '-'], '', $escrito));
        if (preg_match('/^\d{6,7}$/D', $dni)) { // Excel les quita el cero de adelante
            $dni = str_pad($dni, 8, '0', STR_PAD_LEFT);
            $avisos[] = "El DNI tenía menos de 8 dígitos: se completó como $dni.";
        } elseif (preg_match('/^[A-Z0-9]{9,12}$/D', $dni)) {
            $avisos[] = 'No es un DNI de 8 dígitos (¿carné de extranjería?): revísalo.';
        } elseif (! preg_match('/^\d{8}$/D', $dni)) {
            $errores[] = $dni === '' ? 'Falta el DNI.' : 'El DNI debe tener 8 dígitos.';
        }

        return $dni;
    }

    public static function revisarNombre(string $nombre, array &$errores): void
    {
        if ($nombre === '' || mb_strlen($nombre) > 200) {
            $errores[] = $nombre === '' ? 'Falta el nombre.' : 'El nombre es muy largo.';
        }
    }

    /** El monto, o null si no vale. */
    public static function monto(?string $monto, string $que, array &$errores, array &$avisos): ?string
    {
        if ($monto === null || bccomp($monto, '0', 6) < 0 || bccomp($monto, '9999999', 6) > 0) {
            $errores[] = $monto === null ? "Falta $que, o no es un número." : 'El monto no puede ser negativo ni tan grande.';
            $monto = null;
        } elseif (bccomp($monto, '0', 2) === 0) {
            $avisos[] = 'Su monto es 0.';
        }

        return $monto;
    }

    public static function ingreso(string $escrito, array &$avisos): ?string
    {
        $ingreso = self::fecha($escrito);
        if ($escrito !== '' && $ingreso === null) {
            $avisos[] = 'No se entendió su fecha de ingreso.';
        }

        return $ingreso;
    }

    /** Que tengan al menos una palabra en común. */
    public static function seParecen(string $a, string $b): bool
    {
        $palabras = fn (string $n) => preg_split('/[^A-Z0-9]+/', HorasTym::clave($n), -1, PREG_SPLIT_NO_EMPTY);

        return array_intersect($palabras($a), $palabras($b)) !== [];
    }

    public static function repetidos(array $filas): array
    {
        $visto = [];
        foreach ($filas as $i => $x) {
            if ($x['dni'] !== '' && isset($visto[$x['dni']])) {
                $filas[$i]['errores'][] = "El DNI está repetido: también está en la fila {$visto[$x['dni']]}.";
            }
            $visto[$x['dni']] ??= $x['fila'];
        }

        return $filas;
    }

    /** Contra «Trabajadores de obra» de ese proyecto. */
    private static function comparar(array $filas, Proyecto $proyecto, ?string $hasta): array
    {
        $gente = Trabajador::where('proyecto_id', $proyecto->id)->whereIn('dni', array_column($filas, 'dni'))->get(['dni', 'nombre_completo', 'cargo'])->keyBy('dni');
        foreach ($filas as $i => $x) {
            $t = $gente->get($x['dni']);
            $filas[$i]['registrado'] = $t !== null;
            if ($hasta && $x['ingreso'] && $x['ingreso'] > $hasta) {
                $filas[$i]['avisos'][] = 'Ingresó después de esta quincena.';
            }
            if (! $t) {
                continue;
            }
            if ($x['nombre'] !== '' && ! self::seParecen($x['nombre'], $t->nombre_completo)) {
                $filas[$i]['avisos'][] = "Con ese DNI está registrado otro nombre: {$t->nombre_completo}.";
            }
            $cargo = HorasTym::clave((string) $t->cargo);
            if ($cargo !== '' && $x['categoria'] !== '' && $cargo !== $x['categoria']) {
                $filas[$i]['avisos'][] = "En «Trabajadores de obra» está como $cargo.";
            }
        }

        return $filas;
    }

    private static function esTotal(Worksheet $h, int $f, int $hasta): bool
    {
        for ($c = 1; $c < $hasta; $c++) {
            if (str_starts_with(HorasTym::clave(ApusExcel::escrito($h, $c, $f)), 'TOTAL')) {
                return true;
            }
        }

        return false;
    }

    /** «S/ 1,106.89» → «1106.890000»; null si no es un número. */
    private static function numero(string $t): ?string
    {
        $t = str_replace([' ', ','], '', preg_replace('#^S/\.?\s*#u', '', $t));

        return is_numeric($t) ? number_format(round((float) $t, 2), 2, '.', '') : null;
    }

    private static function fecha(string $t): ?string
    {
        [$d, $m, $a] = CronogramaExcel::fechas($t)[0] ?? [null, null, null];

        return $a !== null && checkdate($m, $d, $a) ? sprintf('%04d-%02d-%02d', $a, $m, $d) : null;
    }
}
