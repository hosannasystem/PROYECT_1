<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\PresupuestoCentro;
use App\Models\Requerimiento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lo que se compra para una obra sin estar en su presupuesto: el
 * administrador corporativo decide si sale de la utilidad, del saldo de una
 * partida o de un gasto general. Mientras no decida, su orden no se aprueba.
 * Entra lo pedido a un centro de costo adicional y lo que otras áreas de la
 * obra pidieron sin decir a qué se carga.
 */
class FueraPresupuesto
{
    public const DESTINOS = ['utilidad', 'partida', 'gasto'];

    /** Las órdenes que ya se mandaron a aprobar: antes, el logístico todavía puede cambiarlas. */
    public const ORDENES = [Orden::POR_APROBAR, Orden::APROBADA, Orden::ENVIADA];

    /** Productos de órdenes (oi, o) sin cargo ni decisión, de obras con el presupuesto conforme. */
    private static function sinDecidir(): Builder
    {
        return DB::table('orden_items as oi')->join('ordenes as o', 'o.id', '=', 'oi.orden_id')
            ->join('requerimiento_items as i', 'i.id', '=', 'oi.requerimiento_item_id')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->where('oi.vigente', true)->whereNotIn('r.estado', PedidoPorPartida::NO_CUENTAN)
            ->whereNull('i.presupuesto_partida_id')->whereNull('i.presupuesto_gasto_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('requerimiento_item_repartos as y')->whereColumn('y.requerimiento_item_id', 'i.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fuera_presupuesto_decisiones as d')->whereColumn('d.requerimiento_item_id', 'i.id')->where('d.vigente', true))
            ->where(fn ($q) => $q->whereNotNull('i.sin_presupuesto_id')
                ->orWhereExists(fn ($w) => $w->selectRaw('1')->from('presupuestos as p')->whereColumn('p.proyecto_id', 'r.proyecto_id')->whereNotNull('p.base_fijada_en')));
    }

    /** Lo que detiene la aprobación de esa orden. @return list<string> descripciones */
    public static function detienen(Orden $orden): array
    {
        return self::sinDecidir()->where('o.id', $orden->id)->orderBy('oi.item')->pluck('oi.descripcion')->all();
    }

    public static function pendientes(int $empresaId): int
    {
        return self::sinDecidir()->where('o.empresa_id', $empresaId)->whereIn('o.estado', self::ORDENES)->distinct()->count('i.id');
    }

    /** Las compras de todas las obras, primero las que detienen una orden y luego las más nuevas. */
    public static function lista(int $empresaId): Collection
    {
        return self::presupuestos($empresaId)->flatMap(function (Presupuesto $p) {
            $obra = ['presupuesto_id' => $p->id, 'moneda' => $p->moneda, 'proyecto' => $p->proyecto->codigo, 'proyecto_nombre' => $p->proyecto->nombre];

            return ControlGasto::de($p->proyecto)->fuera()->map(fn (array $f) => $f + $obra);
        })->sortBy([['detenida', 'desc'], ['fecha', 'desc'], ['id', 'asc']])->values();
    }

    /** De dónde puede salir: lo que queda en la utilidad, en cada partida y en cada gasto general. */
    public static function destinos(int $empresaId, int $presupuestoId): array
    {
        $p = self::presupuestos($empresaId)->firstWhere('id', $presupuestoId);
        abort_unless($p, 404, 'Ese presupuesto no existe o todavía no está conforme.');

        return ControlGasto::de($p->proyecto)->destinos() + ['centros' => CentrosAdicionales::cuadro($p)->where('es_titulo', false)->map(fn ($c) => Arr::only($c, ['id', 'item', 'descripcion', 'activo']))->values()];
    }

    /**
     * @param  list<int>  $ids  de requerimiento_items, todos de la misma obra
     * @param  int|false|null  $centro  adicional; null = ninguno (queda el que eligió el área) y false = cada compra conserva el suyo
     */
    public static function decidir(Empleado $quien, int $presupuestoId, array $ids, string $destino, ?int $idDestino, ?string $nota, int|false|null $centro = false): void
    {
        $nota = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $nota))) ?: null;
        if ($destino === 'partida' && $nota === null) {
            throw ValidationException::withMessages(['nota' => ['Escribe por qué le sobra a esa partida.']]);
        }
        DB::transaction(function () use ($quien, $presupuestoId, $ids, $destino, $idDestino, $nota, $centro) {
            // Una decisión a la vez por presupuesto: así dos no usan el mismo saldo.
            Presupuesto::where('empresa_id', $quien->empresa_id)->whereKey($presupuestoId)->lockForUpdate()->first();
            $p = self::presupuestos($quien->empresa_id)->firstWhere('id', $presupuestoId);
            abort_unless($p, 404, 'Ese presupuesto no existe o todavía no está conforme.');
            $control = ControlGasto::de($p->proyecto);
            $items = $control->fuera()->whereIn('id', $ids);
            if ($items->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['items' => ['Alguna de esas compras cambió o ya no está fuera del presupuesto: vuelve a cargar la página.']]);
            }
            // Uno desactivado solo vale si la compra ya lo tenía.
            if ($centro && ! PresupuestoCentro::where('presupuesto_id', $presupuestoId)->where('es_titulo', false)->whereKey($centro)->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $items->pluck('centro_id')->filter()))->exists()) {
                throw ValidationException::withMessages(['centro_id' => ['Ese centro de costo ya no se puede elegir: elige otro.']]);
            }
            $destinos = $control->destinos();
            $fila = $destino === 'utilidad' ? null : collect($destinos[$destino === 'partida' ? 'partidas' : 'gastos'])->firstWhere('id', $idDestino);
            if ($destino !== 'utilidad' && ! $fila) {
                throw ValidationException::withMessages(['destino_id' => [$destino === 'partida' ? 'Elige la partida.' : 'Elige el gasto general.']]);
            }
            // Lo que ya salía de ahí no se cuenta dos veces.
            $ya = $items->filter(fn ($f) => $f['decision'] && $f['decision']['destino'] === $destino && $f['decision']['destino_id'] === $idDestino);
            $saldo = bcadd($fila['saldo'] ?? $destinos['utilidad']['queda'], self::suma($ya), 2);
            if ($destino === 'partida') {
                if ($items->contains('monto', null)) {
                    throw ValidationException::withMessages(['items' => ['Falta el tipo de cambio de una de esas órdenes: sin él no se sabe si alcanza el saldo.']]);
                }
                if (bccomp(self::suma($items), $saldo, 2) > 0) {
                    throw ValidationException::withMessages(['destino_id' => ["A la partida {$fila['item']} solo le quedan {$saldo} y esto cuesta ".self::suma($items).'.']]);
                }
            }
            DB::table('fuera_presupuesto_decisiones')->whereIn('requerimiento_item_id', $ids)->where('vigente', true)->update(['vigente' => false]);
            DB::table('fuera_presupuesto_decisiones')->insert($items->map(fn ($f) => [
                'requerimiento_item_id' => $f['id'], 'presupuesto_id' => $presupuestoId, 'destino' => $destino,
                'presupuesto_partida_id' => $destino === 'partida' ? $idDestino : null, 'presupuesto_gasto_id' => $destino === 'gasto' ? $idDestino : null,
                'presupuesto_centro_id' => $centro === false ? $f['centro_id'] : $centro,
                'nota' => $nota, 'monto' => $f['monto'], 'saldo_antes' => $saldo,
                'decidido_por' => $quien->id, 'decidido_nombre' => mb_strtoupper($quien->nombre_completo), 'created_at' => now(),
            ])->values()->all());
        });
    }

    private static function suma(Collection $filas): string
    {
        return $filas->reduce(fn ($s, $f) => bcadd($s, $f['monto'] ?? '0', 2), '0.00');
    }

    private static function presupuestos(int $empresaId): Collection
    {
        return Presupuesto::where('empresa_id', $empresaId)->whereNotNull('base_fijada_en')->with('proyecto')->orderBy('id')->get();
    }
}
