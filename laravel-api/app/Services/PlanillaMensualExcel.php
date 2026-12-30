<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\PlanillaMensual;
use App\Models\Proyecto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lee la planilla mensual del régimen general: arriba AÑO, MES y NOMINA; abajo
 * DNI, APELLIDOS Y NOMBRES, CARGO (puede faltar), F.INGRESO y SUELDO MENSUAL;
 * al final, el total. El monto es todo el costo para la empresa y el total que
 * vale es la suma de las filas. No guarda nada.
 */
class PlanillaMensualExcel
{
    public const DATOS = ['dni', 'nombre', 'cargo', 'ingreso', 'monto'];

    private const TITULOS = ['dni' => PlanillaExcel::TITULOS['dni'], 'nombre' => PlanillaExcel::TITULOS['nombre'], 'ingreso' => PlanillaExcel::TITULOS['ingreso'], 'cargo' => '/^(CARGO|PUESTO|CATEGORIA)/', 'monto' => '/^(SUELDO|COSTO|GASTO|TOTAL)/'];

    private const OBLIGATORIAS = ['dni' => 'DNI', 'nombre' => 'APELLIDOS Y NOMBRES', 'cargo' => 'CARGO', 'monto' => 'SUELDO MENSUAL'];

    private const MESES = ['ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SETIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];

    /** @return array<string, mixed> lo mismo que PlanillaExcel::revisar(); desde y hasta son el mes, y cada fila lleva `cargo` en vez de `categoria` */
    public static function revisar(string $ruta, Proyecto $proyecto): array
    {
        [$h, $titulos, $col] = PlanillaExcel::buscarHoja($ruta, self::TITULOS, self::OBLIGATORIAS);
        [$errores, $avisos] = [[], []];
        $arriba = PlanillaExcel::arriba($h, $titulos);
        $nomina = mb_strtoupper(mb_substr($arriba['NOMINA'] ?? '', 0, 100));
        // La quincenal también tiene DNI, nombres y un total: que no entre por aquí.
        if (str_contains(HorasTym::clave($nomina), 'CONSTRUCCION') || isset($arriba['DESDE'])) {
            throw ValidationException::withMessages(['archivo' => ['Ese Excel es de construcción civil: súbelo en la pestaña «Construcción civil».']]);
        }
        $desde = self::mes($arriba, $errores);
        $hasta = $desde ? Carbon::parse($desde)->endOfMonth()->toDateString() : null;
        [$leidas, $totalExcel] = PlanillaExcel::filas($h, $titulos, $col);
        $filas = array_map(fn ($x) => self::fila(...$x), $leidas);
        $filas = self::comparar(PlanillaExcel::repetidos($filas), $proyecto, $desde, $hasta);
        $total = PlanillaExcel::total($filas, $totalExcel, 'las personas', $errores, $avisos);
        $previa = $desde ? PlanillaMensual::where('proyecto_id', $proyecto->id)->whereDate('mes', $desde)->first() : null;

        return ['hoja' => $h->getTitle(), 'desde' => $desde, 'hasta' => $hasta, 'nomina' => $nomina === '' ? null : $nomina,
            'filas' => $filas, 'total' => $total, 'total_excel' => $totalExcel, 'errores' => $errores, 'avisos' => $avisos,
            'reemplaza' => $previa ? ['total' => $previa->total, 'subido_nombre' => $previa->subido_nombre, 'subido_en' => $previa->created_at->toIso8601String()] : null,
            'con_errores' => $errores !== [] || array_filter(array_column($filas, 'errores')) !== []];
    }

    private static function mes(array $arriba, array &$errores): ?string
    {
        $anio = $arriba['ANO'] ?? '';
        $texto = str_replace('SEPTIEMBRE', 'SETIEMBRE', HorasTym::clave($arriba['MES'] ?? ''));
        $mes = ctype_digit($texto) ? (int) $texto : (int) array_search($texto, self::MESES, true) + (in_array($texto, self::MESES, true) ? 1 : 0);
        if (! preg_match('/^20\d\d$/D', $anio) || $mes < 1 || $mes > 12) {
            $errores[] = $anio === '' || $texto === '' ? 'Falta el mes: escribe el año al lado de AÑO y el mes al lado de MES.' : "No se entendió el mes: «{$arriba['MES']}» de «{$anio}». Escribe, por ejemplo, 2026 y DICIEMBRE.";

            return null;
        }
        $desde = sprintf('%s-%02d-01', $anio, $mes);
        if ($desde > now('America/Lima')->toDateString()) {
            $errores[] = 'Ese mes todavía no empieza ('.mb_strtolower(self::MESES[$mes - 1])." de $anio).";
        }

        return $desde;
    }

    /** @param  array<string, string>  $x */
    private static function fila(int $f, array $x, ?string $monto): array
    {
        [$errores, $avisos] = [[], []];
        $dni = PlanillaExcel::dni($x['dni'], $errores, $avisos);
        PlanillaExcel::revisarNombre($x['nombre'], $errores);
        $monto = PlanillaExcel::monto($monto, 'el sueldo mensual', $errores, $avisos);
        $cargo = mb_strtoupper(mb_substr($x['cargo'], 0, 100));
        if ($cargo === '') {
            $avisos[] = 'No tiene cargo.';
        }

        return ['fila' => $f, 'dni' => $dni, 'nombre' => mb_strtoupper($x['nombre']), 'cargo' => $cargo === '' ? null : $cargo, 'ingreso' => PlanillaExcel::ingreso($x['ingreso'], $avisos), 'monto' => $monto, 'errores' => $errores, 'avisos' => $avisos];
    }

    /** Contra «Empleados y Proyectos» (los de esa obra o los corporativos) y contra la planilla de construcción civil del mismo mes. */
    private static function comparar(array $filas, Proyecto $proyecto, ?string $desde, ?string $hasta): array
    {
        $dnis = array_column($filas, 'dni');
        $gente = Empleado::where('empresa_id', $proyecto->empresa_id)->whereIn('dni', $dnis)->where(fn ($q) => $q->whereNull('proyecto_id')->orWhere('proyecto_id', $proyecto->id)->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $proyecto->id)->select('id')))
            ->orderBy('activo')->get(['dni', 'nombre_completo'])->keyBy('dni');
        $obreros = $desde ? DB::table('planilla_trabajadores as t')->join('planillas as p', 'p.id', '=', 't.planilla_id')->where('p.empresa_id', $proyecto->empresa_id)->whereBetween('p.desde', [$desde, $hasta])->whereIn('t.dni', $dnis)->pluck('t.dni')->flip() : collect();
        foreach ($filas as $i => $x) {
            $e = $gente->get($x['dni']);
            $filas[$i]['registrado'] = $e !== null;
            if ($hasta && $x['ingreso'] && $x['ingreso'] > $hasta) {
                $filas[$i]['avisos'][] = 'Ingresó después de este mes.';
            }
            if ($obreros->has($x['dni'])) {
                $filas[$i]['avisos'][] = 'También está en una planilla de construcción civil de este mes: su costo se contaría dos veces.';
            }
            if ($e && $x['nombre'] !== '' && ! PlanillaExcel::seParecen($x['nombre'], $e->nombre_completo)) {
                $filas[$i]['avisos'][] = "Con ese DNI está registrado otro nombre: {$e->nombre_completo}.";
            }
        }

        return $filas;
    }
}
