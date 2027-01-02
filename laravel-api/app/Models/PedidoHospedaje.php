<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Las habitaciones que se piden a un hotel para el personal de una obra, de la primera a la última noche. Las reglas: PedidosHospedaje. */
class PedidoHospedaje extends Model
{
    use PerteneceAEmpresa;

    /** tipo => [cómo se lee, cuántas personas entran] */
    public const TIPOS = ['simple' => ['SIMPLE', 1], 'matrimonial' => ['MATRIMONIAL', 2], 'doble' => ['DOBLE', 2]];

    protected $table = 'pedidos_hospedaje';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['anio' => 'integer', 'correlativo' => 'integer', 'desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'anulado_en' => 'datetime', 'cuadro_en' => 'datetime'];
    }

    public function habitaciones(): HasMany
    {
        return $this->hasMany(PedidoHospedajeHabitacion::class);
    }

    public function personas(): HasMany
    {
        return $this->hasMany(PedidoHospedajePersona::class)->orderBy('nombre');
    }

    /** Las habitaciones del hotel, con su número. Las reglas: CuadroHabitaciones. */
    public function cuartos(): HasMany
    {
        return $this->hasMany(PedidoHospedajeCuarto::class);
    }

    /** La conformidad dada, por noche y tipo. Las reglas: ConformidadHospedaje. */
    public function nochesConformes(): HasMany
    {
        return $this->hasMany(PedidoHospedajeNoche::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function fase(): BelongsTo
    {
        return $this->belongsTo(FaseProyecto::class, 'fase_proyecto_id');
    }

    /** «H-0001-2026», por obra y año. La H es de hospedaje. */
    public function getNumeroAttribute(): string
    {
        return 'H-'.str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    /** La semana del mes en que empieza: del 1 al 7 es la 1, del 8 al 14 la 2… */
    public function getSemanaAttribute(): int
    {
        return intdiv($this->desde->day - 1, 7) + 1;
    }

    public function getMesAttribute(): string
    {
        return PedidoAlimentacion::MESES[$this->desde->month];
    }

    /** Cuenta también la última noche. */
    public function getNochesAttribute(): int
    {
        return (int) $this->desde->diffInDays($this->hasta) + 1;
    }
}
