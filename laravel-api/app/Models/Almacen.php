<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Almacén de una empresa: de proyecto (obra), de sede central o de
 * tránsito. Solo el de proyecto tiene `proyecto_id`. No se elimina:
 * se cierra. Puede tener UN responsable (`responsable_id`, un empleado);
 * el historial de responsables lo lleva ResponsableAlmacen al guardar.
 */
class Almacen extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'almacenes';

    /** Tipos de almacén: clave guardada => texto que se muestra. */
    public const TIPOS = [
        'proyecto' => 'Almacén de proyecto',
        'sede_central' => 'Almacén sede central',
        'transito' => 'Almacén de tránsito',
    ];

    /** Estados del almacén: clave guardada => texto que se muestra. */
    public const ESTADOS = [
        'activo' => 'Activo',
        'suspendido' => 'Suspendido',
        'cerrado' => 'Cerrado',
    ];

    public const ESTADO_INICIAL = 'activo';

    /** empresa_id, tipo, proyecto_id y responsable_id no van aquí: los fija el sistema tras validarlos. */
    protected $fillable = [
        'nombre',
        'codigo',
        'direccion',
        'distrito_id',
        'referencia',
        'codigo_establecimiento',
        'tipo_establecimiento',
        'actividad_economica',
        'estado',
    ];

    protected $appends = ['estado_texto'];

    protected $attributes = ['estado' => self::ESTADO_INICIAL];

    /**
     * Motivo de salida del responsable actual (RENUNCIA…), para el
     * historial: se pone antes de guardar un cambio de responsable o el
     * cierre. No es una columna.
     */
    public ?string $motivoResponsable = null;

    protected static function booted(): void
    {
        static::saved(fn (Almacen $a) => ResponsableAlmacen::alGuardar($a));
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /** Empleado a cargo del almacén. */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'responsable_id');
    }

    /** Historial de responsables, del más antiguo al último. */
    public function responsables(): HasMany
    {
        return $this->hasMany(ResponsableAlmacen::class)->orderBy('fecha_inicio')->orderBy('id');
    }

    /** Por qué un empleado no puede ser responsable de un almacén de este tipo y proyecto (o null si puede). */
    public static function motivoResponsableInvalido(?Empleado $e, string $tipo, ?int $proyectoId): ?string
    {
        return match (true) {
            ! $e => 'El responsable elegido no existe.',
            ! $e->activo => "{$e->nombre_completo} está inactivo: elige a otra persona.",
            $e->user_id !== null => 'El gerente no puede ser responsable de un almacén.',
            ! $e->area?->usaModulo('almacen') => "El área de {$e->nombre_completo} no tiene el módulo Almacén (márcalo en «Áreas»).",
            $tipo === 'proyecto' && $e->proyecto_id !== $proyectoId => "{$e->nombre_completo} no es personal del proyecto de este almacén.",
            $tipo !== 'proyecto' && $e->proyecto_id !== null => "{$e->nombre_completo} no es personal corporativo.",
            default => null,
        };
    }

    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function getEstadoTextoAttribute(): ?string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }
}
