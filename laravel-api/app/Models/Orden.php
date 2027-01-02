<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Orden de compra o de servicio. La elabora el logístico con los productos
 * que un proveedor ya atendió (OK) en un requerimiento, o con la valorización
 * de equipos, de alimentación o de hospedaje que el proveedor aprobó
 * (OrdenDesdeValorizacion, OrdenDesdeAlimentacion y OrdenDesdeHospedaje).
 *
 * Número = correlativo por tipo de orden y año, de 5 cifras (00001-2026).
 * Estados: borrador → por_aprobar → aprobada → enviada (al proveedor).
 * Si se rechaza vuelve al logístico (rechazada), que la corrige y la manda
 * otra vez a aprobar (nueva ronda). También se puede anular.
 *
 * Quién aprueba (copia de la configuración del gerente al mandarla):
 * - gerente: decide el gerente;
 * - administrador: decide el administrador (de obra del proyecto, o
 *   corporativo si la orden es corporativa);
 * - ambos: primero el administrador y luego el gerente. Si el
 *   administrador la rechaza, no pasa al gerente.
 */
class Orden extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'ordenes';

    public const BORRADOR = 'borrador';

    public const POR_APROBAR = 'por_aprobar';

    public const RECHAZADA = 'rechazada';

    public const APROBADA = 'aprobada';

    public const ENVIADA = 'enviada';

    public const ANULADA = 'anulada';

    public const ESTADOS = [
        self::BORRADOR => 'Borrador',
        self::POR_APROBAR => 'Por aprobar',
        self::RECHAZADA => 'Rechazada',
        self::APROBADA => 'Aprobada',
        self::ENVIADA => 'Enviada',
        self::ANULADA => 'Anulada',
    ];

    public const MODO_GERENTE = 'gerente';

    public const MODO_ADMINISTRADOR = 'administrador';

    public const MODO_AMBOS = 'ambos';

    public const MODOS = [
        self::MODO_GERENTE => 'Solo el gerente',
        self::MODO_ADMINISTRADOR => 'Solo el administrador',
        self::MODO_AMBOS => 'El administrador y luego el gerente',
    ];

    public const ALIMENTACION = 'ALIMENTACIÓN DEL PERSONAL';

    public const HOSPEDAJE = 'HOSPEDAJE DEL PERSONAL';

    /** IGV del Perú. */
    public const IGV = 0.18;

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $attributes = [
        'estado' => self::BORRADOR,
        'incluye_igv' => true,
        'ronda' => 0,
        'terminos' => '[]',
    ];

    protected $appends = ['numero'];

    protected function casts(): array
    {
        return [
            'tipo_orden_id' => 'integer',
            'correlativo' => 'integer',
            'anio' => 'integer',
            'fecha' => 'date:Y-m-d',
            'requerimiento_id' => 'integer',
            'requerimiento_envio_id' => 'integer',
            'valorizacion_proveedor_id' => 'integer',
            'valorizacion_alimentacion_id' => 'integer',
            'valorizacion_hospedaje_id' => 'integer',
            'ajustes' => 'array',
            'igv_pct' => 'float',
            'envio_almacen_id' => 'integer',
            'proveedor_id' => 'integer',
            'proyecto_id' => 'integer',
            'moneda_id' => 'integer',
            'condicion_pago_id' => 'integer',
            'incluye_igv' => 'boolean',
            'subtotal' => 'decimal:2',
            'igv' => 'decimal:2',
            'total' => 'decimal:2',
            'terminos' => 'array',
            'empleado_id' => 'integer',
            'ronda' => 'integer',
            'enviada_aprobacion_en' => 'datetime',
            'aprobada_en' => 'datetime',
            'rechazada_en' => 'datetime',
            'enviada_proveedor_en' => 'datetime',
            'correo_enviado_en' => 'datetime',
            'whatsapp_en' => 'datetime',
            'vista_proveedor_en' => 'datetime',
            'anulada_en' => 'datetime',
        ];
    }

    public function tipoOrden(): BelongsTo
    {
        return $this->belongsTo(TipoOrden::class);
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function envio(): BelongsTo
    {
        return $this->belongsTo(RequerimientoEnvio::class, 'requerimiento_envio_id');
    }

    /** La valorización de equipos de la que salió, si no sale de un requerimiento. */
    public function valorizacion(): BelongsTo
    {
        return $this->belongsTo(ValorizacionProveedor::class, 'valorizacion_proveedor_id');
    }

    /** La valorización de alimentación de la que salió. */
    public function valorizacionAlimentacion(): BelongsTo
    {
        return $this->belongsTo(ValorizacionAlimentacion::class);
    }

    /** La valorización de hospedaje de la que salió. */
    public function valorizacionHospedaje(): BelongsTo
    {
        return $this->belongsTo(ValorizacionHospedaje::class);
    }

    /** Con una valorización los montos son fijos: los aprobó el proveedor. */
    public function deValorizacion(): bool
    {
        return $this->valorizacion_proveedor_id !== null || $this->valorizacion_alimentacion_id !== null || $this->valorizacion_hospedaje_id !== null;
    }

    /**
     * De qué es la orden, para reconocer el pago: «SERVICIO DE ALQUILER DE
     * TRACTOR D8T» o «COMPRA DE YESO, ESMALTE VERDE». Con más de $max
     * productos dice cuántos faltan; con null van todos. La orden de una
     * valorización de equipos lleva el código delante: aquí se quita. La de
     * alimentación o de hospedaje dice solo eso (igual en PagosTesoreria::buscarPagados).
     */
    public function glosa(?int $max = 2): ?string
    {
        if ($this->valorizacion_alimentacion_id || $this->valorizacion_hospedaje_id) {
            return mb_strtoupper((string) $this->tipoOrden?->nombre).' DE '.($this->valorizacion_hospedaje_id ? self::HOSPEDAJE : self::ALIMENTACION);
        }
        $que = $this->items->map(fn (OrdenItem $i) => trim($this->valorizacion_proveedor_id ? preg_replace('/^\S+ — /u', '', $i->descripcion) : $i->descripcion))->filter()->unique()->values();
        if ($que->isEmpty()) {
            return null;
        }
        $faltan = $max === null ? 0 : max(0, $que->count() - $max);
        $texto = $que->take($max ?? $que->count())->join(', ').($faltan ? " Y $faltan MÁS" : '');
        $tipo = mb_strtoupper((string) $this->tipoOrden?->nombre);

        return $tipo === '' || str_starts_with(mb_strtoupper($texto), $tipo) ? $texto : "$tipo DE $texto";
    }

    /** De dónde sale: el número de su requerimiento, «VALORIZACIÓN 01», «ALIMENTACIÓN 01» u «HOSPEDAJE 01». */
    public function origen(): ?string
    {
        return $this->deValorizacion() ? ($this->valorizacion ?? $this->valorizacionAlimentacion ?? $this->valorizacionHospedaje)->nombreCorto() : $this->requerimiento?->numero;
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function moneda(): BelongsTo
    {
        return $this->belongsTo(Moneda::class);
    }

    public function condicionPago(): BelongsTo
    {
        return $this->belongsTo(CondicionPago::class);
    }

    /** Logístico que la elaboró. */
    public function logistico(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /** Comprobantes del proveedor (Bloque E3). */
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrdenItem::class)->orderBy('item');
    }

    /** Todas las decisiones (historial de todas las rondas). */
    public function aprobaciones(): HasMany
    {
        return $this->hasMany(OrdenAprobacion::class)->orderBy('ronda')->orderBy('decidido_en');
    }

    /** La guía recibida con la que se hizo (solo si el requerimiento genera la orden «después de recibir»). */
    public function envioAlmacen(): BelongsTo
    {
        return $this->belongsTo(EnvioAlmacen::class);
    }

    /** Envíos de sus productos al almacén (Bloque F). */
    public function enviosAlmacen(): HasMany
    {
        return $this->hasMany(EnvioAlmacen::class)->orderBy('id');
    }

    public function esCorporativa(): bool
    {
        return $this->proyecto_id === null;
    }

    /** «00001-2026». */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null : self::formatoNumero($this->correlativo, $this->anio);
    }

    /** «OC 00001-2026». */
    public function numeroConTipo(): string
    {
        return trim($this->tipoOrden?->abreviatura.' '.$this->numero);
    }

    public static function formatoNumero(int $correlativo, int $anio): string
    {
        return str_pad((string) $correlativo, 5, '0', STR_PAD_LEFT).'-'.$anio;
    }

    /**
     * Siguiente correlativo del tipo de orden en el año. Llamar dentro de
     * una transacción (bloquea la empresa).
     */
    public static function siguienteCorrelativo(int $empresaId, int $tipoOrdenId, int $anio): int
    {
        Empresa::whereKey($empresaId)->lockForUpdate()->firstOrFail();

        return ((int) static::where('empresa_id', $empresaId)->where('tipo_orden_id', $tipoOrdenId)
            ->where('anio', $anio)->max('correlativo')) + 1;
    }

    /**
     * Totales a partir de las líneas [cantidad, precio]. Con IGV incluido
     * (como el modelo del usuario): total = suma, subtotal = total / 1.18,
     * IGV = total − subtotal. Sin IGV: subtotal = suma, IGV = 18 %.
     *
     * @param  array<int, array{0: float|string, 1: float|string}>  $lineas
     * @return array{lineas: array<int, float>, subtotal: float, igv: float, total: float}
     */
    public static function calcularTotales(array $lineas, bool $incluyeIgv): array
    {
        $totales = [];
        foreach ($lineas as $k => [$cantidad, $precio]) {
            $totales[$k] = round((float) $cantidad * (float) $precio, 2);
        }
        $suma = round(array_sum($totales), 2);
        if ($incluyeIgv) {
            $total = $suma;
            $subtotal = round($total / (1 + self::IGV), 2);
        } else {
            $subtotal = $suma;
            $total = round($subtotal + round($subtotal * self::IGV, 2), 2);
        }

        return ['lineas' => $totales, 'subtotal' => $subtotal, 'igv' => round($total - $subtotal, 2), 'total' => $total];
    }

    /** Recalcula total de cada producto y de la orden, y guarda todo. */
    public function recalcularTotales(): void
    {
        $items = $this->items()->get();
        $calc = self::calcularTotales($items->map(fn ($i) => [$i->cantidad, $i->precio])->all(), $this->incluye_igv);
        foreach ($items->values() as $k => $item) {
            $item->total = $calc['lineas'][$k];
            $item->save();
        }
        $this->forceFill(['subtotal' => $calc['subtotal'], 'igv' => $calc['igv'], 'total' => $calc['total']])->save();
    }

    /** ¿El logístico aún la puede cambiar? (borrador o rechazada). */
    public function editable(): bool
    {
        return in_array($this->estado, [self::BORRADOR, self::RECHAZADA], true);
    }

    /** Manda la orden a aprobar con el modo de la empresa (nueva ronda). No guarda. */
    public function mandarAAprobar(string $modo): void
    {
        if (! $this->editable()) {
            throw new LogicException('Solo se manda a aprobar una orden en borrador o rechazada.');
        }
        if (! array_key_exists($modo, self::MODOS)) {
            throw new LogicException('Modo de aprobación no válido.');
        }
        $this->estado = self::POR_APROBAR;
        $this->modo_aprobacion = $modo;
        $this->ronda = $this->ronda + 1;
        $this->enviada_aprobacion_en = now();
        $this->aprobada_en = null;
    }

    /** Quién debe decidir ahora: «administrador», «gerente» o null. */
    public function pendienteDe(): ?string
    {
        if ($this->estado !== self::POR_APROBAR) {
            return null;
        }

        return match ($this->modo_aprobacion) {
            self::MODO_GERENTE => self::MODO_GERENTE,
            self::MODO_ADMINISTRADOR => self::MODO_ADMINISTRADOR,
            default => $this->aprobaciones()->where('ronda', $this->ronda)->where('quien', self::MODO_ADMINISTRADOR)->exists()
                ? self::MODO_GERENTE : self::MODO_ADMINISTRADOR,
        };
    }

    /**
     * Registra la decisión de quien le toca y actualiza el estado. Guarda.
     * Llamar dentro de una transacción con la orden bloqueada.
     *
     * @param  string  $quien  «administrador» (con $empleadoId) o «gerente» (con $userId)
     */
    public function decidir(string $quien, bool $aprueba, string $nombre, string $cargo, ?string $motivo = null,
        ?int $empleadoId = null, ?int $userId = null): OrdenAprobacion
    {
        if ($this->pendienteDe() !== $quien) {
            throw new LogicException('Esta orden no está pendiente de '.$quien.'.');
        }
        if (! $aprueba && blank($motivo)) {
            throw new LogicException('Para rechazar hace falta un motivo.');
        }
        $ahora = now();
        $decision = new OrdenAprobacion;
        $decision->forceFill([
            'orden_id' => $this->id,
            'ronda' => $this->ronda,
            'quien' => $quien,
            'decision' => $aprueba ? OrdenAprobacion::APROBADO : OrdenAprobacion::RECHAZADO,
            'motivo' => $aprueba ? null : $motivo,
            'empleado_id' => $quien === self::MODO_ADMINISTRADOR ? $empleadoId : null,
            'user_id' => $quien === self::MODO_GERENTE ? $userId : null,
            'nombre' => $nombre,
            'cargo' => $cargo,
            'decidido_en' => $ahora,
        ])->save();

        if (! $aprueba) {
            $this->forceFill(['estado' => self::RECHAZADA, 'rechazada_en' => $ahora, 'motivo_rechazo' => $motivo]);
        } elseif ($quien === self::MODO_GERENTE || $this->modo_aprobacion === self::MODO_ADMINISTRADOR) {
            $this->forceFill(['estado' => self::APROBADA, 'aprobada_en' => $ahora]);
        }
        $this->save();

        return $decision;
    }

    /** Firmas «Aprobado por» de la ronda vigente (solo aprobaciones). */
    public function firmas(): array
    {
        if ($this->ronda < 1) {
            return [];
        }

        return $this->aprobaciones()->where('ronda', $this->ronda)->where('decision', OrdenAprobacion::APROBADO)
            ->get()->map(fn ($a) => [
                'quien' => $a->quien, 'nombre' => $a->nombre, 'cargo' => $a->cargo,
                'fecha' => $a->decidido_en?->setTimezone(Requerimiento::ZONA)->format('d/m/Y'),
                'hora' => $a->decidido_en?->setTimezone(Requerimiento::ZONA)->format('h:i a'),
            ])->values()->all();
    }

    /** Marca la orden enviada al proveedor. No guarda. */
    public function marcarEnviada(): void
    {
        if ($this->estado !== self::APROBADA) {
            throw new LogicException('Solo se envía al proveedor una orden aprobada.');
        }
        $this->estado = self::ENVIADA;
        $this->enviada_proveedor_en = now();
    }

    /** Anula la orden y libera sus productos (pueden ir en otra orden). Guarda. */
    public function anular(string $motivo): void
    {
        if ($this->estado === self::ANULADA) {
            throw new LogicException('La orden ya está anulada.');
        }
        $this->forceFill(['estado' => self::ANULADA, 'anulada_en' => now(), 'motivo_anulacion' => $motivo])->save();
        $this->items()->update(['vigente' => false]);
    }
}
