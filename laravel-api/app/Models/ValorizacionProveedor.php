<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Valorización de los equipos alquilados a un proveedor, en un periodo. Reglas en ValorizacionesProveedor; cálculo en HojaValorizacionProveedor. */
class ValorizacionProveedor extends Model
{
    use PerteneceAEmpresa;

    public const ESTADOS = ['borrador' => 'Borrador', 'enviada' => 'Por aprobar', 'devuelta' => 'Devuelta', 'aprobada' => 'Aprobada', 'anulada' => 'Anulada'];

    /** Las que ya no se mueven: el contrato puede empezar otra. */
    public const TERMINADAS = ['aprobada', 'anulada'];

    protected $table = 'valorizaciones_proveedor';

    protected $fillable = ['numero', 'fecha', 'desde', 'hasta', 'adelanto', 'amortizacion', 'anterior_adelanto', 'anterior_amortizacion'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'desde' => 'date:Y-m-d', 'hasta' => 'date:Y-m-d', 'numero' => 'integer', 'paso' => 'integer', 'version' => 'integer', 'hoja' => 'array', 'aprobada_en' => 'datetime', 'correo_enviado_en' => 'datetime', 'proveedor_respondio_en' => 'datetime',
            'adelanto' => 'float', 'amortizacion' => 'float', 'anterior_adelanto' => 'float', 'anterior_amortizacion' => 'float'];
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(ContratoAlquiler::class, 'contrato_alquiler_id');
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ValorizacionProveedorItem::class);
    }

    public function pasos(): HasMany
    {
        return $this->hasMany(ValorizacionProveedorPaso::class)->orderBy('id');
    }

    /** Órdenes de servicio que se generaron con ella (a lo más una vigente). */
    public function ordenes(): HasMany
    {
        return $this->hasMany(Orden::class);
    }

    /** «VALORIZACIÓN 01», donde las demás órdenes dicen el número de requerimiento. */
    public function nombreCorto(): string
    {
        return 'VALORIZACIÓN '.str_pad((string) $this->numero, 2, '0', STR_PAD_LEFT);
    }

    /** ¿Todavía la puede cambiar quien elabora? */
    public function abierta(): bool
    {
        return in_array($this->estado, ['borrador', 'devuelta'], true);
    }

    /** ¿El proveedor la observó y todavía no se puede corregir, porque hay otra después? */
    public function observada(): bool
    {
        return $this->estado === 'aprobada' && $this->proveedor_respuesta === 'observada' && $this->correo_enviado_en !== null;
    }

    /** A quién le toca aprobar ahora (papel de ValorizacionProveedorFlujo). */
    public function leToca(): ?string
    {
        return $this->estado === 'enviada' ? ValorizacionProveedorFlujo::OPCIONES[$this->opcion]['aprueban'][$this->paso] ?? null : null;
    }
}
