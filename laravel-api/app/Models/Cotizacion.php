<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lista de materiales que el logístico manda a cotizar a uno o varios
 * proveedores, en una moneda (solo para esta lista). Número = correlativo
 * por empresa y año (0001-2026). Estados: borrador (guardada, aún no
 * enviada) → enviada; además anulada.
 */
class Cotizacion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'cotizaciones';

    public const BORRADOR = 'borrador';

    public const ENVIADA = 'enviada';

    public const ANULADA = 'anulada';

    public const ESTADOS = [
        self::BORRADOR => 'Borrador',
        self::ENVIADA => 'Enviada',
        self::ANULADA => 'Anulada',
    ];

    /** IGV del Perú. */
    public const IGV = 0.18;

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $appends = ['numero'];

    protected function casts(): array
    {
        return [
            'moneda_id' => 'integer',
            'empleado_id' => 'integer',
            'correlativo' => 'integer',
            'anio' => 'integer',
            'fecha' => 'date:Y-m-d',
            'enviada_en' => 'datetime',
            'anulada_en' => 'datetime',
        ];
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    /** Logístico que la creó. */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CotizacionItem::class)->orderBy('item');
    }

    public function cotizacionProveedores(): HasMany
    {
        return $this->hasMany(CotizacionProveedor::class)->orderBy('id');
    }

    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'cotizacion_proveedores')
            ->withPivot(['id', 'enviado_en'])->withTimestamps();
    }

    /** «0001-2026». */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null : self::formatoNumero($this->correlativo, $this->anio);
    }

    public static function formatoNumero(int $correlativo, int $anio): string
    {
        return str_pad((string) $correlativo, 4, '0', STR_PAD_LEFT).'-'.$anio;
    }

    /** Siguiente correlativo del año. Llamar dentro de una transacción (bloquea la empresa). */
    public static function siguienteCorrelativo(int $empresaId, int $anio): int
    {
        Empresa::whereKey($empresaId)->lockForUpdate()->firstOrFail();

        return ((int) static::where('empresa_id', $empresaId)->where('anio', $anio)->max('correlativo')) + 1;
    }

    public function esBorrador(): bool
    {
        return $this->estado === self::BORRADOR;
    }

    /** Precio sin IGV y con IGV a partir del precio que digitó el proveedor. */
    public static function preciosIgv(float $precio, bool $incluyeIgv): array
    {
        $sin = $incluyeIgv ? $precio / (1 + self::IGV) : $precio;
        $con = $incluyeIgv ? $precio : $precio * (1 + self::IGV);

        return ['sin_igv' => round($sin, 4), 'con_igv' => round($con, 4)];
    }
}
