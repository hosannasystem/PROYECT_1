<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Una fila de los gastos generales del presupuesto. Las que tienen otras
 * debajo (G1 → G1.2 → G1.2.1) son títulos y suman las de abajo. En el contrato
 * TYM la incidencia son los días y la duración, los meses.
 * Todo cambio pasa por cambiar(): con los gastos fijados pide motivo y queda
 * en el historial.
 */
class PresupuestoGasto extends Model
{
    /** Lo que se escribe de cada fila, y su parcial. */
    public const DATOS = ['descripcion', 'unidad', 'incidencia', 'cantidad', 'duracion', 'precio', 'parcial'];

    /** Todo lo fijan reemplazar() y guardarFila(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'nivel' => 'integer', 'es_titulo' => 'boolean', 'incidencia' => 'decimal:4', 'cantidad' => 'decimal:4',
            'duracion' => 'decimal:4', 'precio' => 'decimal:4', 'parcial' => 'decimal:2', 'base' => 'array', 'se_compra' => 'boolean'];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    /** incidencia × cantidad × duración × precio, a 2 decimales. Lo vacío no multiplica (pasa en TYM); sin precio es 0. */
    public static function parcial(?string $incidencia, ?string $cantidad, ?string $duracion, ?string $precio): string
    {
        return Apu::redondear(bcmul(bcmul($incidencia ?? '1', $cantidad ?? '1', 8), bcmul($duracion ?? '1', $precio ?? '0', 8), 16), 2);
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

    /**
     * Hace un cambio en los gastos generales. Si ya están fijados pide motivo
     * y anota en el historial, fila por fila, cómo estaba y cómo quedó.
     *
     * @param  callable(Presupuesto): void  $hacer  puede cambiar filas, utilidad_porcentaje y otros_costos (sin guardar el presupuesto)
     */
    private static function cambiar(Empleado $quien, Presupuesto $presupuesto, ?string $motivo, ?string $documento, callable $hacer): Presupuesto
    {
        return DB::transaction(function () use ($quien, $presupuesto, $motivo, $documento, $hacer) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            $fijados = (bool) $p->gastos_fijados_en;
            if ($fijados) {
                [$motivo, $documento] = Presupuesto::validarMotivo($motivo, $documento);
            }
            [$antes, $totalAntes] = $fijados ? [self::foto($p), $p->resumen()['total']] : [[], null];
            $hacer($p);
            $p->gastos_nombre = $quien->nombre_completo;
            $p->gastos_en = now();
            $p->save();
            $p = $p->fresh();
            if (! $fijados) {
                return $p;
            }

            // El parcial sale de los demás números, y un título cambia solo por sus filas: no son cambios propios.
            $propio = fn (?array $x) => $x === null ? null : array_diff_key($x, ['parcial' => 1, 'es_titulo' => 1]);
            $cambios = [];
            foreach (self::foto($p) as $id => $f) {
                $previo = $antes[$id] ?? null;
                if ($propio($previo) === $propio($f)) {
                    continue;
                }
                $cambios[] = [
                    'presupuesto_id' => $p->id, 'presupuesto_gasto_id' => $id ?: null, 'tipo' => $id === 0 ? 'resumen' : ($previo === null ? 'nuevo' : 'gasto'),
                    'antes' => $previo === null ? null : json_encode($previo, JSON_UNESCAPED_UNICODE), 'despues' => json_encode($f, JSON_UNESCAPED_UNICODE),
                    'motivo' => $motivo, 'documento' => $documento, 'total_antes' => $totalAntes, 'total_despues' => $p->resumen()['total'],
                    'cambiado_por' => $quien->id, 'cambiado_nombre' => $quien->nombre_completo, 'created_at' => $p->gastos_en,
                ];
            }
            if (! $cambios) {
                throw ValidationException::withMessages(['cambio' => 'No cambiaste nada: no hay qué guardar.']);
            }
            PresupuestoGastoCambio::insert($cambios);

            return $p;
        });
    }

    /** Cómo está cada fila (id => datos). La 0 es la utilidad y otros costos. */
    private static function foto(Presupuesto $p): array
    {
        $campos = ['item', 'es_titulo', ...self::DATOS, ...($p->esTym() ? ['centro_costo'] : [])];

        return [0 => $p->only(['utilidad_porcentaje', 'otros_costos'])] + $p->gastos()->get()->mapWithKeys(fn (self $g) => [$g->id => $g->only($campos)])->all();
    }

    /** Vuelve a calcular títulos, parciales y total con las filas que hay, en el orden dado (o el que tenían). */
    private static function recalcular(Presupuesto $p, ?array $orden = null): void
    {
        $gastos = $p->gastos()->get();
        if ($orden !== null) {
            $lugar = array_flip($orden);
            $gastos = $gastos->sortBy(fn (self $g) => $lugar[$g->id])->values();
        }
        [$filas, $total] = self::calcular($gastos->map(fn (self $g) => $g->only(['item', ...self::DATOS]))->all());
        self::revisarTotal($total);
        foreach ($gastos as $i => $g) {
            $g->forceFill(['orden' => $i + 1] + $filas[$i])->save();
        }
        $p->gastos_total = $gastos->isEmpty() ? null : $total;
    }

    private static function revisarTotal(string $total): void
    {
        if (bccomp($total, '999999999999', 2) > 0) {
            throw ValidationException::withMessages(['precio' => 'El total de gastos generales es demasiado grande: revisa los números.']);
        }
    }

    /** Los gastos con pedidos no se pueden quitar ni volver título. Llamarlo después del cambio, antes de borrar nada. */
    private static function exigirSinPedidos(Collection $gastos, string $que): void
    {
        $con = RequerimientoItem::whereIn('presupuesto_gasto_id', $gastos->pluck('id'))->distinct()->pluck('presupuesto_gasto_id')
            ->merge(DB::table('fuera_presupuesto_decisiones')->whereIn('presupuesto_gasto_id', $gastos->pluck('id'))->pluck('presupuesto_gasto_id'));
        if ($con->isNotEmpty()) {
            $items = $gastos->whereIn('id', $con)->pluck('item')->take(5)->implode(', ');
            throw ValidationException::withMessages(['base' => "{$items} ya tiene requerimientos: {$que}."]);
        }
    }

    /**
     * Deja los gastos generales con estas filas ya revisadas: las del mismo
     * ítem se conservan (con sus pedidos), las que no vienen se quitan. Solo
     * si no están fijados.
     */
    public static function reemplazar(Empleado $quien, Presupuesto $presupuesto, array $filas, array $resumen): Presupuesto
    {
        [$filas, $total] = self::calcular($filas);
        self::revisarTotal($total);

        return self::cambiar($quien, $presupuesto, null, null, function (Presupuesto $p) use ($filas, $total, $resumen) {
            $habia = $p->gastos()->get()->toBase()->keyBy('item');
            $sobran = $habia->except(array_column($filas, 'item'));
            self::exigirSinPedidos($sobran->values(), 'no se puede quitar, y no está en este Excel');
            $sobran->each->delete();
            foreach ($filas as $i => $f) {
                ($habia[$f['item']] ?? new self)->forceFill(['presupuesto_id' => $p->id, 'orden' => $i + 1] + array_intersect_key($f, array_flip(['item', 'nivel', 'es_titulo', ...self::DATOS])) + ['centro_costo' => $f['centro_costo'] ?? null])->save();
            }
            self::exigirSinPedidos($p->gastos()->where('es_titulo', true)->get(), 'no puede pasar a ser un grupo');
            $p->gastos_total = $total;
            $p->utilidad_porcentaje = $resumen['utilidad_porcentaje'];
            $p->otros_costos = $resumen['otros_costos'];
        });
    }

    /** @param  array{utilidad_porcentaje: mixed, otros_costos: mixed}  $resumen  ya validado */
    public static function guardarResumen(Empleado $quien, Presupuesto $presupuesto, array $resumen, ?string $motivo, ?string $documento): Presupuesto
    {
        return self::cambiar($quien, $presupuesto, $motivo, $documento, function (Presupuesto $p) use ($resumen) {
            $p->utilidad_porcentaje = $resumen['utilidad_porcentaje'];
            $p->otros_costos = $resumen['otros_costos'];
        });
    }

    /**
     * Modifica un gasto (su ítem no cambia) o, con $gasto = null, agrega uno
     * nuevo en su lugar dentro del grupo.
     *
     * @param  array<string, mixed>  $datos  ya validados
     */
    public static function guardarFila(Empleado $quien, Presupuesto $presupuesto, ?self $gasto, array $datos, ?string $motivo, ?string $documento): Presupuesto
    {
        return self::cambiar($quien, $presupuesto, $motivo, $documento, function (Presupuesto $p) use ($gasto, $datos) {
            $filas = $p->gastos()->get();
            $g = $gasto ? $filas->firstWhere('id', $gasto->id) ?? abort(404) : new self;
            if ($g->es_titulo) {
                $datos = ['descripcion' => $datos['descripcion']];
            } elseif ($p->esTym()) {
                if ($datos['precio'] !== null && $datos['cantidad'] === null) {
                    throw ValidationException::withMessages(['cantidad' => 'Escribe la cantidad.']);
                }
            } elseif ($datos['precio'] !== null && in_array(null, [$datos['incidencia'], $datos['cantidad'], $datos['duracion']], true)) {
                throw ValidationException::withMessages(['cantidad' => 'Escribe la incidencia, la cantidad y la duración.']);
            }
            if ($gasto) {
                unset($datos['item']);
                $g->forceFill($datos)->save();
                self::recalcular($p);

                return;
            }

            $item = $datos['item'];
            if ($filas->contains('item', $item)) {
                throw ValidationException::withMessages(['item' => "El ítem {$item} ya existe."]);
            }
            $padre = self::padre($item);
            if ($padre !== null) {
                $grupo = $filas->firstWhere('item', $padre) ?? throw ValidationException::withMessages(['item' => "Primero agrega su grupo, {$padre}."]);
                if (! $grupo->es_titulo && $grupo->precio !== null) {
                    throw ValidationException::withMessages(['item' => "{$padre} ya es un gasto con precio: no puede tener otros debajo."]);
                }
            }
            $g->forceFill($datos + ['presupuesto_id' => $p->id, 'orden' => $filas->count() + 1, 'nivel' => 1])->save();
            $orden = $filas->pluck('id')->all();
            $siguiente = $filas->search(fn (self $x) => self::comparar($x->item, $item) > 0);
            array_splice($orden, $siguiente === false ? count($orden) : $siguiente, 0, [$g->id]);
            self::recalcular($p, $orden);
            self::exigirSinPedidos($p->gastos()->where('es_titulo', true)->get(), 'no puede tener otros gastos debajo');
        });
    }

    /**
     * Marca si un gasto (o todos los de un grupo) pasa por requerimientos.
     * Los que no, como los sueldos, se ven aparte en el control del gasto. No
     * cambia el presupuesto: no pide motivo.
     */
    public static function marcarCompra(Presupuesto $presupuesto, self $gasto, bool $seCompra): Presupuesto
    {
        return DB::transaction(function () use ($presupuesto, $gasto, $seCompra) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            $suyos = $p->gastos()->where('es_titulo', false)->get()->filter(fn (self $g) => $g->id === $gasto->id || str_starts_with($g->item, $gasto->item.'.'))->values();
            if (! $seCompra) {
                self::exigirSinPedidos($suyos, 'no se puede marcar como «No se compra»');
            }
            self::whereIn('id', $suyos->pluck('id'))->update(['se_compra' => $seCompra]);

            return $p;
        });
    }

    /** Quita un gasto (un grupo, con todo lo de abajo). Solo si no están fijados. */
    public static function eliminar(Empleado $quien, Presupuesto $presupuesto, self $gasto): Presupuesto
    {
        return self::cambiar($quien, $presupuesto, null, null, function (Presupuesto $p) use ($gasto) {
            $quitar = $p->gastos()->get()->filter(fn (self $g) => $g->id === $gasto->id || str_starts_with($g->item, $gasto->item.'.'))->values();
            self::exigirSinPedidos($quitar, 'no se puede eliminar');
            $quitar->each->delete();
            self::recalcular($p);
        });
    }

    /** Desde aquí cada cambio pide motivo y queda en el historial. */
    public static function fijar(Empleado $quien, Presupuesto $presupuesto): Presupuesto
    {
        return DB::transaction(function () use ($quien, $presupuesto) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            $error = match (true) {
                (bool) $p->gastos_fijados_en => 'Los gastos generales ya estaban conformes.',
                ! $p->gastos()->exists() => 'Primero sube los gastos generales.',
                $p->utilidad_porcentaje === null => 'Primero escribe el porcentaje de utilidad en el resumen.',
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(['base' => $error]);
            }
            foreach ($p->gastos()->get() as $g) {
                $g->forceFill(['base' => $g->only(self::DATOS)])->save();
            }
            $p->gastos_base = $p->only(['gastos_total', 'utilidad_porcentaje', 'otros_costos']);
            $p->gastos_fijados_en = now();
            $p->gastos_fijados_nombre = $quien->nombre_completo;
            $p->save();

            return $p->fresh();
        });
    }

    /** Vuelve a abrirlos, mientras no haya cambios registrados ni pedidos. */
    public static function abrir(Presupuesto $presupuesto): Presupuesto
    {
        return DB::transaction(function () use ($presupuesto) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            if ($p->cambiosGastos()->exists()) {
                throw ValidationException::withMessages(['base' => 'Los gastos generales ya tienen cambios registrados: no se les puede quitar la conformidad.']);
            }
            Presupuesto::exigirSinUso(collect(), $p->gastos()->lockForUpdate()->pluck('id'));
            self::where('presupuesto_id', $p->id)->update(['base' => null]);
            $p->gastos_fijados_en = $p->gastos_fijados_nombre = $p->gastos_base = null;
            $p->save();

            return $p->fresh();
        });
    }

    /** Orden por letra y luego por números en cada nivel (G1.2 antes que G1.10). */
    public static function comparar(string $a, string $b): int
    {
        return strcmp(preg_replace('/\d.*$/', '', $a), preg_replace('/\d.*$/', '', $b))
            ?: Presupuesto::compararItems(preg_replace('/^[A-Z]+/', '', $a), preg_replace('/^[A-Z]+/', '', $b));
    }
}
