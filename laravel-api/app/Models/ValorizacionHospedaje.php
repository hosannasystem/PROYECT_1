<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** La valorización del hospedaje de una obra, a un hotel, de una noche a otra. Reglas: ValorizacionesHospedaje. */
class ValorizacionHospedaje extends Model
{
    use PerteneceAEmpresa;

    public const ESTADOS = ['enviada' => 'Por aprobar', 'devuelta' => 'Devuelta', 'aprobada' => 'Aprobada', 'observada' => 'Observada por el proveedor', 'anulada' => 'Anulada'];

    /** Las que se corrigen y se envían otra vez. */
    public const POR_CORREGIR = ['devuelta', 'observada'];

    public const ABIERTAS = ['enviada', 'devuelta', 'observada'];

    protected $table = 'valorizaciones_hospedaje';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'hoja' => 'array', 'historia' => 'array', 'total' => 'decimal:2', 'version' => 'integer', 'numero' => 'integer',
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

    /** Las noches que paga. */
    public function noches(): HasMany
    {
        return $this->hasMany(PedidoHospedajeNoche::class);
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

    /** «HOSPEDAJE 01», donde las demás órdenes dicen el número de requerimiento. */
    public function nombreCorto(): string
    {
        return 'HOSPEDAJE '.$this->numero_texto;
    }

    public function getNumeroTextoAttribute(): string
    {
        return str_pad((string) $this->numero, 2, '0', STR_PAD_LEFT);
    }

    /** El mes en que termina, como en el modelo. */
    public function getMesTextoAttribute(): string
    {
        return PedidoAlimentacion::MESES[$this->hasta->month].' '.$this->hasta->year;
    }
}
