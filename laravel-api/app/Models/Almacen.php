<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Almacén de una empresa: de proyecto (obra), de sede central o de
 * tránsito. Solo el de proyecto tiene `proyecto_id`. No se elimina:
 * se cierra. Puede tener UN responsable (`responsable_id`, un empleado).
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

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /** Empleado a cargo del almacén. */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'responsable_id');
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
