<?php

namespace App\Services;

use App\Models\InventarioAlmacenItem;
use App\Models\MovimientoAlmacen;
use App\Models\UnidadMedida;
use Illuminate\Support\Str;

/**
 * Reglas de cada fila del inventario inicial (hoja «2.3 Importar materiales
 * desde Excel para inventario inicial»; decisiones del usuario del
 * 2026-12-18):
 * - obligatorios: descripción, cantidad (> 0, hasta 3 decimales), unidad,
 *   estado (NUEVO, USADO, SEMINUEVO), condición (OPERATIVO, INOPERATIVO,
 *   MALOGRADO) y código de inventario;
 * - la unidad, por su nombre o abreviatura de «Unidades de medida», sin
 *   importar tildes ni mayúsculas, también en plural (CAJAS → CAJA);
 * - el código de inventario se escribe libremente, pero no se repite en el
 *   archivo ni en el almacén;
 * - motivo, guía, referencia y ubicación: texto libre, opcionales.
 * Todo se guarda en MAYÚSCULAS.
 */
class ReglasInventario
{
    public const LARGOS = ['descripcion' => 300, 'codigo_inventario' => 50, 'motivo' => 200, 'guia' => 200, 'referencia' => 200, 'ubicacion' => 50];

    /**
     * Revisa las filas tal como vienen del Excel (textos). Devuelve las filas
     * listas para guardar y los errores por fila: [i => [campo => mensaje]].
     * Campos: descripcion, cantidad, unidad, estado, condicion, codigo,
     * motivo, guia, referencia, ubicacion.
     *
     * @param  array<int, array<string, ?string>>  $crudas
     * @return array{0: array<int, array>, 1: array<int, array<string, string>>}
     */
    public static function revisar(int $empresaId, int $almacenId, array $crudas): array
    {
        $unidades = [];
        foreach (UnidadMedida::where('empresa_id', $empresaId)->get() as $u) {
            $unidades[self::comparable($u->abreviatura)] ??= $u;
            $unidades[self::comparable($u->nombre)] = $u;
        }
        $estados = array_flip(array_map([self::class, 'compacto'], InventarioAlmacenItem::ESTADOS_MATERIAL));
        $condiciones = array_flip(array_map([self::class, 'compacto'], InventarioAlmacenItem::CONDICIONES));

        $filas = [];
        $errores = [];
        $codigos = [];
        foreach (array_values($crudas) as $i => $c) {
            $texto = fn (string $k) => self::texto($c[$k] ?? null);
            $e = [];
            $f = [
                'descripcion' => $texto('descripcion'),
                'cantidad' => null,
                'unidad_medida_id' => null,
                'estado_material' => null,
                'condicion' => null,
                'codigo_inventario' => $texto('codigo'),
                'motivo' => $texto('motivo'),
                'guia' => $texto('guia'),
                'referencia' => $texto('referencia'),
                'ubicacion' => MovimientoAlmacen::normalizarUbicacion($c['ubicacion'] ?? null),
            ];

            if ($f['descripcion'] === null) {
                $e['descripcion'] = 'Escribe la descripción.';
            }
            $cant = str_replace(' ', '', (string) ($c['cantidad'] ?? ''));
            if (! str_contains($cant, '.') && substr_count($cant, ',') === 1) {
                $cant = str_replace(',', '.', $cant); // «1,5» → 1.5
            }
            if ($cant === '') {
                $e['cantidad'] = 'Escribe la cantidad.';
            } elseif (! is_numeric($cant) || (float) $cant <= 0) {
                $e['cantidad'] = 'La cantidad debe ser un número mayor que 0.';
            } elseif (round((float) $cant, 3) != (float) $cant) {
                $e['cantidad'] = 'La cantidad puede tener hasta 3 decimales.';
            } elseif ((float) $cant >= 1e11) {
                $e['cantidad'] = 'La cantidad es demasiado grande.';
            } else {
                $f['cantidad'] = round((float) $cant, 3);
            }

            $unidad = $texto('unidad');
            if ($unidad === null) {
                $e['unidad'] = 'Escribe la unidad de medida.';
            } elseif (! ($u = self::unidad($unidades, $unidad))) {
                $e['unidad'] = "La unidad «{$unidad}» no está en «Unidades de medida».";
            } else {
                $f['unidad_medida_id'] = $u->id;
            }

            $estado = $texto('estado');
            if ($estado === null) {
                $e['estado'] = 'Escribe el estado: NUEVO, USADO o SEMINUEVO.';
            } elseif (! ($f['estado_material'] = $estados[self::compacto($estado)] ?? null)) {
                $e['estado'] = "El estado «{$estado}» no vale: NUEVO, USADO o SEMINUEVO.";
            }

            $condicion = $texto('condicion');
            if ($condicion === null) {
                $e['condicion'] = 'Escribe la condición: OPERATIVO, INOPERATIVO o MALOGRADO.';
            } elseif (! ($f['condicion'] = $condiciones[self::compacto($condicion)] ?? null)) {
                $e['condicion'] = "La condición «{$condicion}» no vale: OPERATIVO, INOPERATIVO o MALOGRADO.";
            }

            if ($f['codigo_inventario'] === null) {
                $e['codigo'] = 'Escribe el código de inventario.';
            } elseif (isset($codigos[$f['codigo_inventario']])) {
                $e['codigo'] = 'El código '.$f['codigo_inventario'].' se repite en el archivo (fila del ítem '.($codigos[$f['codigo_inventario']] + 1).').';
            } else {
                $codigos[$f['codigo_inventario']] = $i;
            }

            foreach (self::LARGOS as $campo => $max) {
                $clave = $campo === 'codigo_inventario' ? 'codigo' : $campo;
                if ($f[$campo] !== null && mb_strlen($f[$campo]) > $max && ! isset($e[$clave])) {
                    $e[$clave] = "Puede tener hasta $max letras.";
                }
            }

            $filas[$i] = $f;
            if ($e) {
                $errores[$i] = $e;
            }
        }

        // Códigos que ya están en el almacén (en una subida vigente).
        foreach (self::codigosUsados($almacenId, array_keys($codigos)) as $usado) {
            $errores[$codigos[$usado]]['codigo'] ??= "El código $usado ya está en el almacén (de una subida anterior).";
        }
        ksort($errores);

        return [$filas, $errores];
    }

    /**
     * De estos códigos, los que ya están en el almacén (filas vigentes).
     *
     * @param  array<int, string>  $codigos
     * @return array<int, string>
     */
    public static function codigosUsados(int $almacenId, array $codigos): array
    {
        $codigos = array_values(array_filter($codigos, fn ($c) => $c !== null && $c !== ''));
        if ($codigos === []) {
            return [];
        }

        return InventarioAlmacenItem::where('almacen_id', $almacenId)->where('vigente', true)
            ->whereIn('codigo_inventario', $codigos)->orderBy('codigo_inventario')->pluck('codigo_inventario')->all();
    }

    /** La unidad por nombre o abreviatura; también en plural («CAJAS» → CAJA, «UNIDADES» → UNIDAD). */
    private static function unidad(array $unidades, string $texto): ?UnidadMedida
    {
        $t = self::comparable($texto);
        foreach ([$t, preg_replace('/ES$/', '', $t), preg_replace('/S$/', '', $t)] as $prueba) {
            if ($prueba !== '' && isset($unidades[$prueba])) {
                return $unidades[$prueba];
            }
        }

        return null;
    }

    /** Texto en MAYÚSCULAS con un solo espacio; vacío → null. */
    private static function texto(?string $v): ?string
    {
        $t = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $v)));

        return $t === '' ? null : $t;
    }

    /** Para comparar: sin tildes, en mayúsculas y con un solo espacio. */
    public static function comparable(?string $texto): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii((string) $texto))));
    }

    /** Como comparable() y además sin espacios, guiones ni puntos: «SEMI-NUEVO» = «SEMINUEVO». */
    private static function compacto(?string $texto): string
    {
        return preg_replace('/[\s\-\.]/', '', self::comparable($texto));
    }
}
