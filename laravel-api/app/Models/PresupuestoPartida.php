<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Una fila del presupuesto (formato S10): ítem por niveles (01.01.01),
 * descripción, centro de costo, unidad, metrado, precio y parcial. Las
 * filas con otras debajo son TÍTULOS (sin unidad, metrado ni precio; su
 * parcial suma las de abajo). En el contrato TYM el metrado sale de cantidad ×
 * horas × meses. Se guarda siempre con Presupuesto::guardar.
 */
class PresupuestoPartida extends Model
{
    protected $table = 'presupuesto_partidas';

    /** Todo lo fija Presupuesto::guardar. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'nivel' => 'integer',
            'es_titulo' => 'boolean',
            'metrado' => 'decimal:4',
            'cantidad' => 'decimal:4',
            'horas' => 'decimal:4',
            'meses' => 'decimal:4',
            'precio' => 'decimal:4',
            'parcial' => 'decimal:2',
            'valoriza' => 'boolean',
            'se_compra' => 'boolean',
            'base_metrado' => 'decimal:4',
            'base_precio' => 'decimal:4',
            'base_cantidad' => 'decimal:4',
            'base_horas' => 'decimal:4',
            'base_meses' => 'decimal:4',
            'base_parcial' => 'decimal:2',
        ];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    /** Su análisis de precio unitario: si lo tiene, de ahí sale el precio. */
    public function apu(): HasOne
    {
        return $this->hasOne(Apu::class);
    }

    /**
     * Solo en TYM: marca si la partida (o todas las de un título) pasa por
     * requerimientos. Igual que PresupuestoGasto::marcarCompra, no cambia el
     * presupuesto: no pide motivo.
     */
    public static function marcarCompra(Presupuesto $presupuesto, self $partida, bool $seCompra): Presupuesto
    {
        return DB::transaction(function () use ($presupuesto, $partida, $seCompra) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            if (! $p->esTym()) {
                throw ValidationException::withMessages(['base' => 'Esto es solo para un presupuesto TYM: en los demás, lo que se compra sale de los APUs.']);
            }
            $suyas = $p->partidas()->where('es_titulo', false)->get()->filter(fn (self $x) => $x->id === $partida->id || str_starts_with($x->item, $partida->item.'.'))->values();
            if (! $seCompra) {
                Presupuesto::exigirSinPedidos($suyas, 'no se puede marcar como «No se compra»');
            }
            self::whereIn('id', $suyas->pluck('id'))->update(['se_compra' => $seCompra]);

            return $p;
        });
    }
}
