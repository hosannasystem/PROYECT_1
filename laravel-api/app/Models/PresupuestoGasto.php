<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Una fila de los gastos generales del presupuesto. Las que tienen otras
 * debajo (G1 → G1.2 → G1.2.1) son títulos y suman las de abajo. Se guardan
 * todas juntas con reemplazar().
 */
class PresupuestoGasto extends Model
{
    /** Todo lo fija reemplazar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'nivel' => 'integer', 'es_titulo' => 'boolean', 'incidencia' => 'decimal:4', 'cantidad' => 'decimal:4',
            'duracion' => 'decimal:4', 'precio' => 'decimal:4', 'parcial' => 'decimal:2'];
    }

    /** incidencia × cantidad × duración × precio, a 2 decimales. */
    public static function parcial(?string $incidencia, ?string $cantidad, ?string $duracion, ?string $precio): string
    {
        return Apu::redondear(bcmul(bcmul($incidencia ?? '0', $cantidad ?? '0', 8), bcmul($duracion ?? '0', $precio ?? '0', 8), 16), 2);
    }

    /**
     * Pone nivel, es_titulo y parcial (los títulos suman sus filas de abajo).
     * El total es la suma de las filas que no son título.
     *
     * @param  array<int, array<string, mixed>>  $filas  con item y sus números
     * @return array{0: array<int, array<string, mixed>>, 1: string}
     */
    public static function calcular(array $filas): array
    {
        $titulos = [];
        foreach ($filas as $f) {
            for ($p = self::padre($f['item']); $p !== null; $p = self::padre($p)) {
                $titulos[$p] = '0.00';
            }
        }
        $total = '0.00';
        foreach ($filas as &$f) {
            $f['nivel'] = substr_count($f['item'], '.') + 1;
            $f['es_titulo'] = isset($titulos[$f['item']]);
            if ($f['es_titulo']) {
                continue;
            }
            $f['parcial'] = self::parcial($f['incidencia'], $f['cantidad'], $f['duracion'], $f['precio']);
            $total = bcadd($total, $f['parcial'], 2);
            for ($p = self::padre($f['item']); $p !== null; $p = self::padre($p)) {
                $titulos[$p] = bcadd($titulos[$p], $f['parcial'], 2);
            }
        }
        unset($f);
        foreach ($filas as &$f) {
            if ($f['es_titulo']) {
                $f = ['parcial' => $titulos[$f['item']], 'unidad' => null, 'incidencia' => null, 'cantidad' => null, 'duracion' => null, 'precio' => null] + $f;
            }
        }

        return [$filas, $total];
    }

    public static function padre(string $item): ?string
    {
        $i = strrpos($item, '.');

        return $i === false ? null : substr($item, 0, $i);
    }

    /** Deja los gastos generales con estas filas ya revisadas (las de antes se quitan). */
    public static function reemplazar(Empleado $quien, Presupuesto $presupuesto, array $filas, array $resumen): Presupuesto
    {
        [$filas, $total] = self::calcular($filas);

        return DB::transaction(function () use ($quien, $presupuesto, $filas, $total, $resumen) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            self::where('presupuesto_id', $p->id)->delete();
            $ahora = now();
            self::insert(array_map(fn ($f, $i) => ['presupuesto_id' => $p->id, 'orden' => $i + 1, 'created_at' => $ahora, 'updated_at' => $ahora]
                + array_intersect_key($f, array_flip(['item', 'nivel', 'es_titulo', 'descripcion', 'unidad', 'incidencia', 'cantidad', 'duracion', 'precio', 'parcial'])), $filas, array_keys($filas)));
            $p->gastos_total = $total;

            return self::guardarResumen($quien, $p, $resumen);
        });
    }

    /** @param  array{utilidad_porcentaje: mixed, otros_costos: mixed}  $resumen  ya validado */
    public static function guardarResumen(Empleado $quien, Presupuesto $p, array $resumen): Presupuesto
    {
        $p->utilidad_porcentaje = $resumen['utilidad_porcentaje'];
        $p->otros_costos = $resumen['otros_costos'] ?? 0;
        $p->gastos_nombre = $quien->nombre_completo;
        $p->gastos_en = now();
        $p->save();

        return $p->fresh();
    }
}
