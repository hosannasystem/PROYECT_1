<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Centro de costo adicional de una obra, o un grupo de ellos (es_titulo). Ver App\Services\CentrosAdicionales. */
class PresupuestoCentro extends Model
{
    protected $table = 'presupuesto_centros';

    /** Todo lo fija CentrosAdicionales::guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['presupuesto_id' => 'integer', 'es_titulo' => 'boolean', 'activo' => 'boolean', 'destino_partida_id' => 'integer', 'destino_gasto_id' => 'integer', 'destino_en' => 'datetime'];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class);
    }

    public function partidaDestino(): BelongsTo
    {
        return $this->belongsTo(PresupuestoPartida::class, 'destino_partida_id');
    }

    public function gastoDestino(): BelongsTo
    {
        return $this->belongsTo(PresupuestoGasto::class, 'destino_gasto_id');
    }

    /** De dónde sale el dinero de lo que se le pida; null si se decide en cada compra (o si ya no existe lo elegido). */
    public function decision(): ?array
    {
        $fila = match ($this->destino) {
            'partida' => $this->partidaDestino, 'gasto' => $this->gastoDestino, default => null,
        };
        if ($this->destino === null || ($this->destino !== 'utilidad' && ! $fila)) {
            return null;
        }

        return ['destino' => $this->destino, 'destino_id' => $fila?->id, 'nota' => $this->destino_nota, 'nombre' => $this->destino_nombre, 'en' => $this->destino_en->toIso8601String(),
            'texto' => match ($this->destino) {
                'partida' => "Partida {$fila->item} {$fila->descripcion}", 'gasto' => "Gasto general {$fila->item} {$fila->descripcion}", default => 'Utilidad',
            }];
    }

    /** Las que lo pueden usar; sin ninguna, todas las de la obra. */
    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'presupuesto_centro_areas');
    }
}
