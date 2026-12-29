<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lo que le toca a una partida de un ítem que se pide para varias.
 * `necesita` es lo que pidió la partida y `cantidad` le suma su parte del
 * redondeo: las cantidades de un ítem suman siempre la del ítem.
 */
class RequerimientoItemReparto extends Model
{
    public $timestamps = false;

    protected $table = 'requerimiento_item_repartos';

    protected $fillable = ['presupuesto_partida_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'compra_clave', 'equivale', 'excede', 'fuera_presupuesto', 'recurso_clave', 'recurso', 'centro_costo', 'necesita', 'cantidad'];

    protected function casts(): array
    {
        return ['presupuesto_partida_id' => 'integer', 'equivale' => 'decimal:6', 'excede' => 'decimal:4', 'fuera_presupuesto' => 'boolean', 'necesita' => 'decimal:3', 'cantidad' => 'decimal:3'];
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(PresupuestoPartida::class, 'presupuesto_partida_id');
    }

    /**
     * A qué se carga cada ítem: una fila por ítem o, si está repartido, una por
     * partida. Lo que no estaba en el presupuesto va a donde decidió el
     * administrador corporativo (FueraPresupuesto). `antes` es lo que suman las partes anteriores (ver `parte`).
     */
    public static function cargas(): Builder
    {
        $columnas = ['presupuesto_partida_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'compra_clave', 'equivale', 'recurso_clave', 'recurso', 'cantidad'];

        return DB::table('requerimiento_items as x')->leftJoin('fuera_presupuesto_decisiones as d', fn ($j) => $j->on('d.requerimiento_item_id', '=', 'x.id')->where('d.vigente', true))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('requerimiento_item_repartos as y')->whereColumn('y.requerimiento_item_id', 'x.id'))
            ->select(['x.id as requerimiento_item_id', DB::raw('NULL::bigint AS reparto_id'), DB::raw('COALESCE(x.presupuesto_gasto_id, d.presupuesto_gasto_id) AS presupuesto_gasto_id'), 'x.sin_presupuesto_id', 'd.id as decision_id',
                DB::raw('COALESCE(x.presupuesto_partida_id, d.presupuesto_partida_id) AS presupuesto_partida_id'), ...array_map(fn ($c) => "x.$c", array_slice($columnas, 1)), 'x.cantidad as necesita', DB::raw('0::numeric AS antes')])
            ->unionAll(DB::table('requerimiento_item_repartos as p')
                ->select(['p.requerimiento_item_id', 'p.id as reparto_id', DB::raw('NULL::bigint AS presupuesto_gasto_id'), DB::raw('NULL::bigint AS sin_presupuesto_id'), DB::raw('NULL::bigint AS decision_id'), ...array_map(fn ($c) => "p.$c", $columnas), 'p.necesita',
                    DB::raw('(SELECT COALESCE(SUM(z.cantidad), 0) FROM requerimiento_item_repartos z WHERE z.requerimiento_item_id = p.requerimiento_item_id AND z.id < p.id) AS antes')]));
    }

    /**
     * La parte de $valor (del ítem completo) que le toca a esa carga. Se resta
     * de lo acumulado, para que las partes sumen exactamente $valor.
     *
     * @param  object  $l  con reparto_id, cantidad, antes e item_cantidad
     */
    public static function parte(object $l, string $valor, int $decimales): string
    {
        if ($l->reparto_id === null) {
            return $valor;
        }
        $hasta = fn (string $c) => Apu::redondear(bcdiv(bcmul($valor, $c, 10), $l->item_cantidad, 10), $decimales);

        return bcsub($hasta(bcadd($l->antes, $l->cantidad, 3)), $hasta($l->antes), $decimales);
    }
}
