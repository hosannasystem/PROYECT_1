<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Comprobante de un proveedor para una orden enviada (Bloque E3): factura,
 * boleta…, con su detracción y su guía (opcionales). Los archivos PDF/XML
 * no se guardan: viajan por correo al enviarlo.
 *
 * Estados: borrador (el proveedor lo edita o lo borra) → enviado (ya no se
 * edita) → anulado (con motivo; el proveedor registra otro).
 */
class Comprobante extends Model
{
    use PerteneceAEmpresa;

    public const BORRADOR = 'borrador';

    public const ENVIADO = 'enviado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::BORRADOR => 'Borrador',
        self::ENVIADO => 'Enviado',
        self::ANULADO => 'Anulado',
    ];

    /** Lo que decide el administrador antes de programar su pago (RevisionComprobantes). */
    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    protected $table = 'comprobantes';

    /** Lo demás (empresa, número, orden, proveedor, estado, envío) lo fija el sistema. */
    protected $fillable = [
        'tipo_comprobante_id', 'serie', 'numero', 'fecha_emision', 'fecha_vencimiento', 'monto',
        'detraccion_tasa', 'detraccion', 'corriente', 'detraccion_cuenta',
        'guia_serie', 'guia_numero', 'guia_fecha', 'informe_numero', 'informe_fecha',
    ];

    protected $attributes = ['estado' => self::BORRADOR];

    protected function casts(): array
    {
        return [
            'correlativo' => 'integer',
            'anio' => 'integer',
            'fecha_emision' => 'date:Y-m-d',
            'fecha_vencimiento' => 'date:Y-m-d',
            'guia_fecha' => 'date:Y-m-d',
            'informe_fecha' => 'date:Y-m-d',
            'monto' => 'decimal:2',
            'detraccion_tasa' => 'decimal:2',
            'detraccion' => 'decimal:2',
            'corriente' => 'decimal:2',
            'archivos' => 'array',
            'correo_destinos' => 'array',
            'enviado_en' => 'datetime',
            'correo_enviado_en' => 'datetime',
            'anulado_en' => 'datetime',
            'revisado_en' => 'datetime',
        ];
    }

    /** La glosa que escribió Logística o, si no escribió ninguna, la de la orden. */
    public function textoGlosa(?int $max = 2): ?string
    {
        return $this->glosa ?? $this->orden?->glosa($max);
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** Cuándo se pagará, si Logística ya lo programó. */
    public function programacion(): HasOne
    {
        return $this->hasOne(ProgramacionPago::class);
    }

    /** Lo que Tesorería pagó de él (sin lo anulado). */
    public function pagos(): HasMany
    {
        return $this->hasMany(PagoProveedor::class)->whereNull('anulado_en')->orderBy('id');
    }

    public function pagoVigente(string $tipo): ?PagoProveedor
    {
        return $this->pagos->firstWhere('tipo', $tipo);
    }

    public function tipoComprobante(): BelongsTo
    {
        return $this->belongsTo(TipoComprobante::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    /** «00001-2026»: número interno del registro. */
    public function getNumeroRegistroAttribute(): ?string
    {
        return $this->correlativo === null ? null : str_pad((string) $this->correlativo, 5, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    /** «E001-0056»: serie y número del comprobante. */
    public function getSerieNumeroAttribute(): string
    {
        return $this->serie.'-'.$this->numero;
    }

    public function editable(): bool
    {
        return $this->estado === self::BORRADOR;
    }

    /** Siguiente correlativo de la empresa en el año. Llamar dentro de una transacción (bloquea la empresa). */
    public static function siguienteCorrelativo(int $empresaId, int $anio): int
    {
        Empresa::whereKey($empresaId)->lockForUpdate()->firstOrFail();

        return ((int) static::where('empresa_id', $empresaId)->where('anio', $anio)->max('correlativo')) + 1;
    }

    /** Monto ya facturado de la orden: comprobantes no anulados (sin contar uno, al editarlo). */
    public static function montoUsado(int $ordenId, ?int $exceptoId = null): float
    {
        return round((float) static::where('orden_id', $ordenId)->where('estado', '<>', self::ANULADO)
            ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))->sum('monto'), 2);
    }

    /** Lo que falta facturar de la orden. */
    public static function pendienteDe(Orden $orden, ?int $exceptoId = null): float
    {
        return max(0.0, round((float) $orden->total - static::montoUsado($orden->id, $exceptoId), 2));
    }

    /**
     * Marca el comprobante enviado, con los nombres de los archivos que se
     * mandaron. No guarda.
     *
     * @param  array<string, string>  $archivos  clave (factura_pdf, factura_xml, guia_pdf, guia_xml, informe_pdf) → nombre
     */
    public function marcarEnviado(array $archivos): void
    {
        if ($this->estado !== self::BORRADOR) {
            throw new LogicException('Solo se envía un comprobante en borrador.');
        }
        $this->estado = self::ENVIADO;
        $this->enviado_en = now();
        $this->archivos = $archivos;
    }

    /** Anula un comprobante enviado (el proveedor registra otro). Guarda. */
    public function anular(string $motivo): void
    {
        if ($this->estado !== self::ENVIADO) {
            throw new LogicException('Solo se anula un comprobante enviado.');
        }
        $this->forceFill(['estado' => self::ANULADO, 'anulado_en' => now(), 'motivo_anulacion' => $motivo])->save();
    }
}
