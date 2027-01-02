<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Los platos que se piden a un proveedor para el personal de una obra, día por día. Las reglas: PedidosAlimentacion. */
class PedidoAlimentacion extends Model
{
    use PerteneceAEmpresa;

    /** comida => cómo se lee en el pedido */
    public const COMIDAS = ['desayuno' => 'DESAYUNO', 'almuerzo' => 'ALMUERZO', 'cena' => 'CENA'];

    public const MESES = [1 => 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SETIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];

    protected $table = 'pedidos_alimentacion';

    protected $guarded = ['*'];

    protected $attributes = ['rol_estado' => 'por_llenar'];

    protected function casts(): array
    {
        return ['anio' => 'integer', 'correlativo' => 'integer', 'desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'anulado_en' => 'datetime', 'rol_platos' => 'array', 'rol_enviado_en' => 'datetime', 'rol_revisado_en' => 'datetime'];
    }

    public function dias(): HasMany
    {
        return $this->hasMany(PedidoAlimentacionDia::class)->orderBy('fecha');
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

    /** «A-0001-2026», por obra y año. La A es de alimentación. */
    public function getNumeroAttribute(): string
    {
        return 'A-'.str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    /** La semana del mes en que empieza: del 1 al 7 es la 1, del 8 al 14 la 2… */
    public function getSemanaAttribute(): int
    {
        return intdiv($this->desde->day - 1, 7) + 1;
    }

    public function getMesAttribute(): string
    {
        return self::MESES[$this->desde->month];
    }
}
