<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** La valorización mensual de la comida de una obra, a un proveedor. Reglas: ValorizacionesAlimentacion. */
class ValorizacionAlimentacion extends Model
{
    use PerteneceAEmpresa;

    public const ESTADOS = ['enviada' => 'Por aprobar', 'devuelta' => 'Devuelta', 'aprobada' => 'Aprobada', 'observada' => 'Observada por el proveedor', 'anulada' => 'Anulada'];

    /** Las que se corrigen y se envían otra vez. */
    public const POR_CORREGIR = ['devuelta', 'observada'];

    public const ABIERTAS = ['enviada', 'devuelta', 'observada'];

    protected $table = 'valorizaciones_alimentacion';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['mes' => 'date:Y-m-d', 'desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'hoja' => 'array', 'historia' => 'array', 'total' => 'decimal:2', 'version' => 'integer', 'numero' => 'integer',
            'enviada_en' => 'datetime', 'aprobada_en' => 'datetime', 'proveedor_aprobo_en' => 'datetime'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** Las comidas que paga. */
    public function dias(): HasMany
    {
        return $this->hasMany(PedidoAlimentacionDia::class);
    }

    /** Órdenes de servicio que se generaron con ella (a lo más una vigente). */
    public function ordenes(): HasMany
    {
        return $this->hasMany(Orden::class);
    }

    public function ordenVigente(): ?Orden
    {
        return $this->ordenes()->where('estado', '<>', Orden::ANULADA)->with('tipoOrden')->first();
    }

    /** «ALIMENTACIÓN 01», donde las demás órdenes dicen el número de requerimiento. */
    public function nombreCorto(): string
    {
        return 'ALIMENTACIÓN '.$this->numero_texto;
    }

    public function getNumeroTextoAttribute(): string
    {
        return str_pad((string) $this->numero, 2, '0', STR_PAD_LEFT);
    }

    public function getMesTextoAttribute(): string
    {
        return PedidoAlimentacion::MESES[$this->mes->month].' '.$this->mes->year;
    }
}
