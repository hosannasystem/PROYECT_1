<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Lee la hoja «APU» del Excel de Control de proyecto: un bloque por partida
 * (número, nombre, metrado, unidad, precio, rendimiento MO/EQ y 5 secciones de
 * recursos), y lo compara con el presupuesto. Solo se toma la parte por unidad
 * (izquierda); la de la derecha (por el metrado total) la calcula el sistema.
 */
class ApusExcel
{
    private const FILAS_MAXIMO = 60000;

    private const SECCIONES = ['MANO DE OBRA' => 'mano_obra', 'INSUMO' => 'material', 'MATERIAL' => 'material', 'HERRAMIENTA' => 'herramienta', 'EQUIPO' => 'equipo', 'SUBCONTRATO' => 'subcontrato', 'SUB CONTRATO' => 'subcontrato'];

    /**
     * Cómo quedarían los APUs, sin guardar nada.
     *
     * @return array<string, mixed>
     */
    public static function revisar(string $ruta, Presupuesto $presupuesto, string $jornada): array
    {
        $bloques = self::leer($ruta);
        $partidas = $presupuesto->partidas()->get();
        $porItem = $partidas->keyBy('item');
        $sinCeros = $partidas->groupBy(fn ($p) => self::sinCeros($p->item));

        $apus = [];
        $sinPartida = [];
        $vistos = [];
        $precios = [];
        $nuevos = [];
        foreach ($bloques as $b) {
            $errores = $b['errores'];
            $avisos = [];
            /** @var ?PresupuestoPartida $partida */
            $partida = $porItem[$b['item']] ?? null;
            $parecidas = $sinCeros[self::sinCeros($b['item'])] ?? collect();
            if (! $partida && $parecidas->count() === 1) {
                $partida = $parecidas->first(); // 1.03 en una hoja y 01.03 en la otra
            }
            if ($b['item'] !== '' && isset($vistos[$partida?->item ?? $b['item']])) {
                $errores[] = "Fila {$b['fila']}: el número de partida {$b['item']} está repetido (también en la fila {$vistos[$partida?->item ?? $b['item']]}).";
            } elseif ($b['item'] !== '') {
                $vistos[$partida?->item ?? $b['item']] = $b['fila'];
            }
            // Sin precio es un detalle de otro de su sección; si no hay otro, le falta el precio.
            foreach ($b['recursos'] as $r) {
                if (($r['detalle'] ?? false) && $r['tipo'] !== 'material' && ! array_filter($b['recursos'], fn ($x) => $x['tipo'] === $r['tipo'] && ! $x['detalle'])) {
                    $errores[] = "Fila {$r['fila']}: «{$r['descripcion']}»: falta el precio.";
                }
            }
            if (! $errores && (! $partida || $partida->es_titulo || ! $b['recursos'])) {
                $sinPartida[] = ['fila' => $b['fila'], 'item' => $b['item'], 'nombre' => $b['nombre'],
                    'motivo' => ! $partida ? 'no está en el presupuesto' : ($partida->es_titulo ? 'en el presupuesto es un título' : 'no tiene recursos')];

                continue;
            }

            $calculado = null;
            if (! $errores) {
                $calculado = Apu::calcular($b['recursos'], $b['rendimiento_mo'], $b['rendimiento_eq'], $jornada);
                foreach ($calculado['recursos'] as $i => &$r) {
                    $suyo = $b['recursos'][$i];
                    if ($suyo['cantidad'] !== null && self::difieren($suyo['cantidad'], $r['cantidad'], 0.0006)) {
                        $avisos[] = "{$r['descripcion']}: tu Excel dice cantidad ".self::corto($suyo['cantidad']).' y con la cuadrilla y el rendimiento sale '.self::corto($r['cantidad']).'.';
                    }
                    if (Apu::esPorcentaje($r['unidad'])) {
                        if ($suyo['precio'] !== null && self::difieren($suyo['precio'], $r['precio'], 0.006)) {
                            $avisos[] = "{$r['descripcion']}: tu Excel usa ".self::corto($suyo['precio']).' y la mano de obra de la partida suma '.self::corto($r['precio']).'.';
                        }
                    } elseif ($r['detalle']) {
                        $avisos[] = "{$r['descripcion']}: no tiene precio, queda solo como detalle (no suma ni se multiplica por el metrado).";
                    } else {
                        $clave = self::comparable($r['descripcion']).'|'.self::unidad($r['unidad']);
                        $precios[$clave]['descripcion'] ??= $r['descripcion'];
                        $precios[$clave]['precios'][] = ['precio' => $r['precio'], 'item' => $partida->item];
                    }
                    unset($r['fila']);
                }
                unset($r);
                if ($b['metrado'] !== null && self::difieren($b['metrado'], $partida->metrado ?? '0', 0.0001)) {
                    $avisos[] = 'El metrado del APU es '.self::corto($b['metrado']).' y el del presupuesto '.self::corto($partida->metrado ?? '0').': vale el del presupuesto.';
                }
                if ($b['unidad'] !== '' && $partida->unidad && self::unidad($b['unidad']) !== self::unidad($partida->unidad)) {
                    $avisos[] = "La unidad del APU es {$b['unidad']} y la del presupuesto {$partida->unidad}: vale la del presupuesto.";
                }
                if ($b['nombre'] !== '' && self::nombreDistinto($b['nombre'], $partida->descripcion)) {
                    $avisos[] = "El nombre en el APU es «{$b['nombre']}»: revisa que el número de partida sea el correcto.";
                }
                if ($b['precio'] !== null && self::difieren($b['precio'], $calculado['precio'], 0.006)) {
                    $avisos[] = 'Tu Excel dice precio unitario '.self::corto($b['precio']).' y la suma de sus recursos es '.self::corto($calculado['precio']).'.';
                }
                $nuevos[$partida->id] = $calculado['precio'];
            }
            $apus[] = [
                'fila' => $b['fila'],
                'item' => $partida->item ?? $b['item'],
                'partida_id' => $partida?->id,
                'descripcion' => $partida->descripcion ?? $b['nombre'],
                'unidad' => $partida?->unidad,
                'metrado' => $partida?->metrado,
                'rendimiento_unidad' => $b['rendimiento_unidad'],
                'rendimiento_mo' => $b['rendimiento_mo'],
                'rendimiento_eq' => $b['rendimiento_eq'],
                'precio_actual' => $partida?->precio,
                'precio' => $calculado['precio'] ?? null,
                'parcial' => null,
                'recursos' => $calculado['recursos'] ?? array_map(fn ($r) => $r + ['parcial' => null], $b['recursos']),
                'errores' => $errores,
                'avisos' => $avisos,
            ];
        }

        // El presupuesto con esos precios. Los APUs que ya estaban y no vienen se recalculan si cambia la jornada.
        $quedan = Apu::whereIn('presupuesto_partida_id', $partidas->pluck('id'))->with('recursos')->get()->reject(fn (Apu $a) => isset($nuevos[$a->presupuesto_partida_id]));
        foreach ($quedan as $a) {
            $nuevos[$a->presupuesto_partida_id] = Apu::calcular($a->recursos->map->only(['tipo', 'descripcion', 'unidad', 'cuadrilla', 'cantidad', 'precio'])->all(), $a->rendimiento_mo, $a->rendimiento_eq, $jornada)['precio'];
        }
        $filas = Presupuesto::conParciales($partidas->map(fn ($p) => ['item' => $p->item, 'nivel' => $p->nivel, 'es_titulo' => $p->es_titulo, 'valoriza' => $p->valoriza, 'metrado' => $p->metrado, 'precio' => $nuevos[$p->id] ?? $p->precio])->all());
        $parciales = array_column($filas, 'parcial', 'item');
        foreach ($apus as &$a) {
            $a['parcial'] = $a['precio'] === null ? null : ($parciales[$a['item']] ?? null);
        }
        unset($a);

        $distintos = [];
        foreach ($precios as $p) {
            $grupos = [];
            foreach ($p['precios'] as $x) {
                $grupos[bcadd($x['precio'], '0.005', 2)][] = $x['item'];
            }
            if (count($grupos) > 1 && self::difieren((string) max(array_keys($grupos)), (string) min(array_keys($grupos)), 0.011)) {
                uasort($grupos, fn ($a, $b) => count($b) <=> count($a));
                $distintos[] = ['descripcion' => $p['descripcion'], 'precios' => array_map(fn ($precio, $items) => ['precio' => (string) $precio, 'partidas' => array_values(array_unique($items))], array_keys($grupos), $grupos)];
            }
        }

        return [
            'jornada' => $jornada,
            'apus' => $apus,
            'con_errores' => count(array_filter($apus, fn ($a) => $a['errores'])),
            'sin_partida' => $sinPartida,
            'sin_apu' => $partidas->filter(fn ($p) => ! $p->es_titulo && ! isset($nuevos[$p->id]) && ! in_array($p->id, array_column($apus, 'partida_id'), true))
                ->map(fn ($p) => ['item' => $p->item, 'descripcion' => $p->descripcion])->values()->all(),
            'se_conservan' => $quedan->count(),
            'precios_distintos' => $distintos,
            'total_actual' => $presupuesto->total,
            'total' => Presupuesto::sumar($filas),
        ];
    }

    // ───────────────────────── Leer la hoja ─────────────────────────

    /** @return array<int, array<string, mixed>> */
    private static function leer(string $ruta): array
    {
        $hoja = self::hoja($ruta);
        $ultima = $hoja->getHighestDataRow();
        if ($ultima > self::FILAS_MAXIMO) {
            throw ValidationException::withMessages(['archivo' => ['La hoja de APUs tiene más de '.self::FILAS_MAXIMO.' filas.']]);
        }
        $base = null; // columna de las etiquetas (B en el modelo)
        $bloques = [];
        $b = null;
        $tipo = null;
        $col = [];
        for ($f = 1; $f <= $ultima; $f++) {
            if ($base === null) {
                for ($c = 1; $c <= 10 && $base === null; $c++) {
                    if (self::esNumeroDePartida(self::texto($hoja, $c, $f))) {
                        $base = $c;
                    }
                }
                if ($base === null) {
                    continue;
                }
            }
            $texto = self::texto($hoja, $base, $f);
            $clave = self::comparable($texto);
            if (self::esNumeroDePartida($texto)) {
                if ($b) {
                    $bloques[] = $b;
                }
                $item = self::item($hoja, $base + 1, $f);
                $b = ['fila' => $f, 'item' => $item, 'nombre' => '', 'metrado' => null, 'unidad' => '', 'precio' => null,
                    'rendimiento_unidad' => null, 'rendimiento_mo' => null, 'rendimiento_eq' => null, 'recursos' => [],
                    'errores' => preg_match('/^\d+(\.\d+)*$/', $item) ? [] : ["Fila $f: falta el número de partida o no es válido (ejemplo 2.01.01)."]];
                $tipo = null;
                $col = [];

                continue;
            }
            if (! $b) {
                continue;
            }
            $error = function (string $m) use (&$b, $f) {
                $b['errores'][] = "Fila $f: $m";
            };
            $numero = function (int $c, string $que, bool $positivo = false) use ($hoja, $f, $error) {
                $v = self::numero($hoja, $c, $f);
                if ($v === false || ($positivo && $v !== null && bccomp($v, '0', 8) <= 0)) {
                    $error("$que no es un número válido.");

                    return null;
                }

                return $v;
            };

            // Datos de la partida.
            if (str_starts_with($clave, 'NOMBRE DE LA PARTIDA')) {
                $b['nombre'] = self::texto($hoja, $base + 1, $f);

                continue;
            }
            if (str_starts_with(self::comparable(self::texto($hoja, $base + 1, $f)), 'CANTIDAD DE METRADO')) {
                $b['metrado'] = $numero($base + 3, 'el metrado');

                continue;
            }
            if (str_starts_with($clave, 'PRECIO UNITARIO')) {
                $b['precio'] = $numero($base + 1, 'el precio unitario');

                continue;
            }
            if ($tipo === null && self::comparable(self::texto($hoja, $base + 1, $f)) === 'UNIDAD DE MEDIDA') {
                $b['unidad'] = self::texto($hoja, $base + 3, $f);

                continue;
            }
            if ($tipo === null && self::comparable(self::texto($hoja, $base + 1, $f - 1)) === 'MO') {
                $b['rendimiento_unidad'] = $texto === '' ? null : mb_substr($texto, 0, 30);
                foreach (['rendimiento_mo' => 1, 'rendimiento_eq' => 2] as $campo => $mas) {
                    $v = $numero($base + $mas, 'el rendimiento', true);
                    $b[$campo] = $v === null ? null : Apu::redondear($v, 4);
                }

                continue;
            }

            // Secciones: «1. MANO DE OBRA», «2. INSUMOS MATERIALES»…
            if (preg_match('/^\d\s*[.)-]?\s*([A-Z].*)$/', $clave, $m) && self::texto($hoja, $base + 1, $f) === '') {
                foreach (self::SECCIONES as $inicio => $t) {
                    if (str_starts_with($m[1], $inicio)) {
                        $tipo = $t;
                        $col = [];

                        continue 2;
                    }
                }
            }
            if ($tipo === null) {
                continue;
            }
            if (str_starts_with($clave, 'DESCRIPCION')) {
                $col = self::columnas($hoja, $base, $f);

                continue;
            }
            $unidad = self::texto($hoja, $col['unidad'] ?? $base + 1, $f);
            $lee = fn (string $c, string $que) => isset($col[$c]) ? $numero($col[$c], $que) : null;
            $antes = count($b['errores']);
            $r = ['fila' => $f, 'tipo' => $tipo, 'descripcion' => $texto, 'unidad' => $unidad,
                'cuadrilla' => $lee('cuadrilla', 'la cuadrilla'), 'cantidad' => $lee('cantidad', 'la cantidad'), 'precio' => $lee('precio', 'el precio')];
            if (count($b['errores']) > $antes) {
                continue;
            }
            $vacio = $unidad === '' && $r['cuadrilla'] === null && $r['cantidad'] === null && $r['precio'] === null;
            if ($vacio) {
                continue; // renglón en blanco o un comentario suelto
            }
            $r['cuadrilla'] = $r['cuadrilla'] === null ? null : Apu::redondear($r['cuadrilla'], 4);
            $rendimiento = $tipo === 'mano_obra' ? $b['rendimiento_mo'] : $b['rendimiento_eq'];
            $donde = $texto === '' ? 'el recurso' : "«{$texto}»";
            if ($texto === '') {
                $error('falta la descripción del recurso.');
            } elseif (mb_strlen($texto) > 300) {
                $error('la descripción del recurso tiene más de 300 caracteres.');
            }
            if ($unidad === '' || mb_strlen($unidad) > 20) {
                $error("$donde: ".($unidad === '' ? 'falta la unidad de medida.' : 'la unidad tiene más de 20 caracteres.'));
            }
            $r['detalle'] = isset($col['precio']) && $r['precio'] === null && ! Apu::esPorcentaje($unidad);
            if ($r['detalle']) {
                $r['cuadrilla'] = null;
                $r['precio'] = '0';
                $r['cantidad'] ??= '0';
            }
            if ($r['cantidad'] === null && ! Apu::porCuadrilla($r, $rendimiento)) {
                $error("$donde: falta la cantidad.");
            }
            if (Apu::esPorcentaje($unidad)) {
                if ($r['cantidad'] !== null && bccomp($r['cantidad'], '1', 8) > 0) {
                    $error("$donde: el porcentaje se escribe 3% o 0.03, no ".self::corto($r['cantidad']).'.');
                }
            } elseif ($r['precio'] === null) {
                $error("$donde: falta el precio.");
            }
            $b['recursos'][] = $r;
        }
        if ($b) {
            $bloques[] = $b;
        }
        if (! $bloques) {
            throw ValidationException::withMessages(['archivo' => ['No encontré ningún «NUMERO DE PARTIDA» en la hoja de APUs. Usa el mismo modelo de tu Excel.']]);
        }

        return $bloques;
    }

    private static function hoja(string $ruta): Worksheet
    {
        try {
            $lector = IOFactory::createReaderForFile($ruta);
            $lector->setReadDataOnly(true);
            $hojas = $lector->load($ruta)->getAllSheets();
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. ¿Es un Excel válido?']]);
        }
        foreach ($hojas as $h) {
            if (preg_match('/\bAPUS?\b/', self::comparable($h->getTitle()))) {
                return $h;
            }
        }
        foreach ($hojas as $h) {
            for ($f = 1; $f <= min(40, $h->getHighestDataRow()); $f++) {
                for ($c = 1; $c <= 10; $c++) {
                    if (self::esNumeroDePartida(self::texto($h, $c, $f))) {
                        return $h;
                    }
                }
            }
        }
        throw ValidationException::withMessages(['archivo' => ['No encontré la hoja «APU» en el Excel.']]);
    }

    /** Columnas de la izquierda (por unidad): la primera de cada título. */
    private static function columnas(Worksheet $hoja, int $base, int $fila): array
    {
        $col = [];
        for ($c = $base + 1; $c <= $base + 6; $c++) {
            $t = self::comparable(self::texto($hoja, $c, $fila));
            $que = match (true) {
                str_starts_with($t, 'U.M'), $t === 'UM', str_starts_with($t, 'UND'), str_starts_with($t, 'UNIDAD') => 'unidad',
                str_starts_with($t, 'CUADRILLA') => 'cuadrilla',
                $t === 'CANTIDAD', $t === 'CANT', $t === 'CANT.' => 'cantidad',
                str_starts_with($t, 'PRECIO') => 'precio',
                default => null,
            };
            if ($que === null || isset($col[$que])) {
                continue;
            }
            $col[$que] = $c;
        }

        return $col;
    }

    private static function esNumeroDePartida(string $texto): bool
    {
        return preg_match('/^(NUMERO|NRO\.?|N°|NO\.) DE PARTIDA/', self::comparable($texto)) === 1;
    }

    /** El valor de la celda; de una fórmula, el resultado que guardó Excel. */
    private static function valor(Worksheet $hoja, int $c, int $f): mixed
    {
        $coordenada = Coordinate::stringFromColumnIndex($c).$f;
        if (! $hoja->cellExists($coordenada)) {
            return null;
        }
        $celda = $hoja->getCell($coordenada);
        if (! $celda->isFormula()) {
            return $celda->getValue();
        }
        try {
            return $celda->getOldCalculatedValue() ?? $celda->getCalculatedValue();
        } catch (Throwable) {
            return null;
        }
    }

    /** El texto de la celda sin calcular fórmulas (vacío si no tienen su valor guardado): para buscar títulos sin demorar. */
    public static function escrito(Worksheet $hoja, int $c, int $f): string
    {
        $coordenada = Coordinate::stringFromColumnIndex($c).$f;
        if (! $hoja->cellExists($coordenada)) {
            return '';
        }
        $celda = $hoja->getCell($coordenada);
        $v = $celda->isFormula() ? $celda->getOldCalculatedValue() : $celda->getValue();

        return is_array($v) ? '' : trim(preg_replace('/\s+/u', ' ', (string) $v));
    }

    public static function texto(Worksheet $hoja, int $c, int $f): string
    {
        $v = self::valor($hoja, $c, $f);

        return is_array($v) ? '' : trim(preg_replace('/\s+/u', ' ', (string) $v));
    }

    private static function item(Worksheet $hoja, int $c, int $f): string
    {
        $v = self::valor($hoja, $c, $f);
        if (is_float($v)) {
            return rtrim(rtrim(number_format($v, 8, '.', ''), '0'), '.'); // 6.0099999999999998 es 6.01
        }

        return ltrim(preg_replace('/\s+/', '', (string) $v), "'`´");
    }

    /** Número no negativo como texto con 8 decimales; null si está vacío; false si no es válido. */
    public static function numero(Worksheet $hoja, int $c, int $f): string|null|false
    {
        $v = self::valor($hoja, $c, $f);
        if (is_string($v)) {
            $v = trim(str_replace([' ', "\u{A0}", 'S/.', 'S/', 'US$', '$'], '', $v));
            if ($v === '' || $v === '-') {
                return null;
            }
            $por = str_ends_with($v, '%');
            $v = rtrim($v, '%');
            if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) {
                $v = str_replace(',', '', $v);
            }
            if (! preg_match('/^\d+(\.\d+)?$/', $v)) {
                return false;
            }
            $v = (float) $v / ($por ? 100 : 1);
        }
        if ($v === null) {
            return null;
        }

        return is_numeric($v) && ! is_bool($v) && $v >= 0 && $v < 1e9 ? sprintf('%.8F', $v) : false;
    }

    // ───────────────────────── Comparar ─────────────────────────

    public static function comparable(string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii($texto))));
    }

    /** UND = UNIDAD; GLB = GBL = GLOBAL. */
    public static function unidad(string $u): string
    {
        $u = rtrim(self::comparable($u), '.');

        return ['UNIDAD' => 'UND', 'UNID' => 'UND', 'UN' => 'UND', 'U' => 'UND', 'GBL' => 'GLB', 'GLOBAL' => 'GLB', 'ML' => 'M', 'DIAS' => 'DIA'][$u] ?? $u;
    }

    private static function sinCeros(string $item): string
    {
        return implode('.', array_map(fn ($p) => ltrim($p, '0') ?: '0', explode('.', $item)));
    }

    private static function nombreDistinto(string $a, string $b): bool
    {
        similar_text(self::comparable($a), self::comparable($b), $porciento);

        return $porciento < 75;
    }

    private static function difieren(string $a, string $b, float $tolerancia): bool
    {
        return abs((float) $a - (float) $b) > $tolerancia;
    }

    private static function corto(string $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 4, '.', ','), '0'), '.');
    }
}
