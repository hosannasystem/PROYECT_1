<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Requerimiento de un área corporativa (proyecto_id null) o de proyecto.
 * Número: correlativo por área y año - código del área - año
 * (ej. 0001-0007-2026). Estados: pendiente (de aprobación) → aprobado →
 * en_proceso (Logística) → atendido; además rechazado y anulado.
 */
class Requerimiento extends Model
{
    use PerteneceAEmpresa;

    /** Zona horaria del negocio: la fecha del requerimiento es la de Perú (la app guarda en UTC). */
    public const ZONA = 'America/Lima';

    public const PENDIENTE = 'pendiente';

    public const APROBADO = 'aprobado';

    public const EN_PROCESO = 'en_proceso';

    public const ATENDIDO = 'atendido';

    public const RECHAZADO = 'rechazado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::PENDIENTE => 'Pendiente de aprobación',
        self::APROBADO => 'Aprobado',
        self::EN_PROCESO => 'En proceso',
        self::ATENDIDO => 'Atendido',
        self::RECHAZADO => 'Rechazado',
        self::ANULADO => 'Anulado',
    ];

    public const CLASE_MATERIAL = 'material';

    public const CLASE_SERVICIO = 'servicio';

    /** Todo lo fija el sistema al crear. */
    protected $fillable = [];

    protected $appends = ['numero'];

    protected function casts(): array
    {
        return [
            'area_id' => 'integer',
            'proyecto_id' => 'integer',
            'tipo_requerimiento_id' => 'integer',
            'empleado_id' => 'integer',
            'correlativo' => 'integer',
            'codigo_area' => 'integer',
            'anio' => 'integer',
            'nivel_actual' => 'integer',
            'fecha' => 'date:Y-m-d',
            'anulado_en' => 'datetime',
            'aprobado_en' => 'datetime',
            'en_proceso_en' => 'datetime',
            'atendido_en' => 'datetime',
            'en_proceso_por' => 'integer',
            'atendido_por' => 'integer',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function tipoRequerimiento(): BelongsTo
    {
        return $this->belongsTo(TipoRequerimiento::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /** Quién de Logística lo pasó a «En proceso». */
    public function gestorEnProceso(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'en_proceso_por');
    }

    /** Quién de Logística lo marcó «Atendido». */
    public function gestorAtendido(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'atendido_por');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RequerimientoItem::class)->orderBy('item');
    }

    public function aprobaciones(): HasMany
    {
        return $this->hasMany(RequerimientoAprobacion::class)->orderBy('nivel');
    }

    /** Cabecera + detalle + aprobaciones + datos de la empresa, como lo muestra el formato. */
    public function paraFormato(): array
    {
        $this->load([
            'tipoRequerimiento:id,nombre',
            'proyecto:id,codigo,nombre',
            'items.unidadMedida:id,nombre,abreviatura',
            'items.fase:id,nombre,codigo',
            'aprobaciones.area:id,nombre',
            'empresa:id,razon_social,ruc,direccion,correo,telefono',
            'gestorEnProceso:id,nombre_completo',
            'gestorAtendido:id,nombre_completo',
        ]);

        return $this->toArray() + ['estado_texto' => self::ESTADOS[$this->estado] ?? $this->estado];
    }

    public function esCorporativo(): bool
    {
        return $this->proyecto_id === null;
    }

    /** «0001-0007-2026»: correlativo - código del área - año. */
    public function getNumeroAttribute(): ?string
    {
        if ($this->correlativo === null) {
            return null;
        }

        return str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT)
            .'-'.Area::formatoCodigo((int) $this->codigo_area)
            .'-'.$this->anio;
    }

    /**
     * Siguiente correlativo del área en el año. Llamarlo dentro de una
     * transacción: bloquea la fila del área para que dos requerimientos
     * creados a la vez no tomen el mismo número.
     */
    public static function siguienteCorrelativo(int $areaId, int $anio): int
    {
        $area = Area::whereKey($areaId)->lockForUpdate()->firstOrFail();

        return ((int) static::where('empresa_id', $area->empresa_id)->where('area_id', $areaId)
            ->where('anio', $anio)->max('correlativo')) + 1;
    }

    /** material | servicio según la clase del tipo; null = tipo restringido (aún no habilitado). */
    public static function claseDeTipo(TipoRequerimiento $tipo): ?string
    {
        return in_array($tipo->clase, [self::CLASE_MATERIAL, self::CLASE_SERVICIO], true) ? $tipo->clase : null;
    }
}
