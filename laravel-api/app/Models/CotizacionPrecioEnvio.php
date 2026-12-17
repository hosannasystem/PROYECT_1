<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un envío de precio del proveedor (1 = primer envío; 2, 3... =
 * actualizaciones, con motivo). Nace «enviado» y queda «aprobado» o
 * «no_aceptado» según quién aprueba (copia de la configuración del gerente
 * al momento de enviar):
 * - gerente: decide el gerente;
 * - administrador: decide el administrador corporativo;
 * - ambos: primero el administrador corporativo y luego el gerente. Si el
 *   administrador no lo acepta, queda no aceptado sin pasar al gerente.
 */
class CotizacionPrecioEnvio extends Model
{
    protected $table = 'cotizacion_precio_envios';

    public const ENVIADO = 'enviado';

    public const APROBADO = 'aprobado';

    public const NO_ACEPTADO = 'no_aceptado';

    public const ESTADOS = [
        self::ENVIADO => 'Enviado',
        self::APROBADO => 'Aprobado',
        self::NO_ACEPTADO => 'No aceptado',
    ];

    public const MODO_GERENTE = 'gerente';

    public const MODO_ADMINISTRADOR = 'administrador';

    public const MODO_AMBOS = 'ambos';

    public const MODOS = [
        self::MODO_GERENTE => 'Solo el gerente',
        self::MODO_ADMINISTRADOR => 'Solo el administrador corporativo',
        self::MODO_AMBOS => 'El administrador corporativo y luego el gerente',
    ];

    protected $fillable = [];

    protected $attributes = ['estado' => self::ENVIADO];

    protected function casts(): array
    {
        return [
            'cotizacion_precio_id' => 'integer',
            'envio' => 'integer',
            'precio' => 'decimal:4',
            'incluye_igv' => 'boolean',
            'enviado_en' => 'datetime',
            'editado_en' => 'datetime',
            'admin_en' => 'datetime',
            'gerente_en' => 'datetime',
            'decidido_en' => 'datetime',
        ];
    }

    public function cotizacionPrecio(): BelongsTo
    {
        return $this->belongsTo(CotizacionPrecio::class);
    }

    /** ¿Es una actualización de precio (no el primer envío)? → «Modificado: SÍ». */
    public function esModificado(): bool
    {
        return $this->envio > 1;
    }

    /** ¿El proveedor aún puede corregirlo con «Editar»? Solo si nadie lo ha decidido todavía. */
    public function editable(): bool
    {
        return $this->estado === self::ENVIADO && $this->admin_estado === null && $this->gerente_estado === null;
    }

    /** Quién debe decidir ahora: «administrador», «gerente» o null (ya decidido). */
    public function pendienteDe(): ?string
    {
        if ($this->estado !== self::ENVIADO) {
            return null;
        }

        return match ($this->modo_aprobacion) {
            self::MODO_GERENTE => self::MODO_GERENTE,
            self::MODO_ADMINISTRADOR => self::MODO_ADMINISTRADOR,
            default => $this->admin_estado === null ? self::MODO_ADMINISTRADOR : self::MODO_GERENTE,
        };
    }

    /**
     * Registra la decisión de quien le toca y actualiza el estado. No guarda.
     *
     * @param  string  $quien  «administrador» (con $empleadoId) o «gerente» (con $userId)
     */
    public function decidir(string $quien, bool $aprueba, string $nombre, ?int $empleadoId = null, ?int $userId = null): void
    {
        if ($this->pendienteDe() !== $quien) {
            throw new \LogicException('Este precio no está pendiente de '.$quien.'.');
        }
        $decision = $aprueba ? self::APROBADO : self::NO_ACEPTADO;
        $ahora = now();
        if ($quien === self::MODO_ADMINISTRADOR) {
            $this->admin_estado = $decision;
            $this->admin_empleado_id = $empleadoId;
            $this->admin_nombre = $nombre;
            $this->admin_en = $ahora;
            // En «ambos», si el administrador aprueba, todavía falta el gerente.
            $final = $this->modo_aprobacion === self::MODO_ADMINISTRADOR || ! $aprueba;
        } else {
            $this->gerente_estado = $decision;
            $this->gerente_user_id = $userId;
            $this->gerente_nombre = $nombre;
            $this->gerente_en = $ahora;
            $final = true;
        }
        if ($final) {
            $this->estado = $decision;
            $this->decidido_en = $ahora;
        }
    }
}
