<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Proyecto de una empresa, o adicional de un proyecto (si tiene
 * `proyecto_padre_id`). Solo dos niveles: proyecto → adicionales.
 * No se elimina.
 */
class Proyecto extends Model
{
    use PerteneceAEmpresa;

    /** Modalidades de contrato: clave guardada => texto que se muestra. */
    public const MODALIDADES = [
        'tym' => 'TYM (Tiempo y Materiales)',
        'precios_unitarios' => 'Precios unitarios',
        'suma_alzada' => 'Suma alzada',
        'epc_llave_mano' => 'EPC o llave a mano',
        'otros' => 'Otros',
    ];

    /** Estados del proyecto o adicional: clave guardada => texto que se muestra. */
    public const ESTADOS = [
        'en_ejecucion' => 'En ejecución',
        'paralizado' => 'Paralizado',
        'terminado' => 'Terminado',
    ];

    public const ESTADO_INICIAL = 'en_ejecucion';

    /** empresa_id y proyecto_padre_id no van aquí: los fija el sistema, nunca el formulario. */
    protected $fillable = [
        'nombre',
        'codigo',
        'numero_contrato',
        'modalidad',
        'modalidad_otro',
        'estado',
        'direccion',
        'distrito_id',
        'tipo_establecimiento',
        'actividad_economica',
        'fecha_inicio',
        'fecha_fin',
    ];

    protected $appends = ['modalidad_texto', 'estado_texto'];

    protected $attributes = ['estado' => self::ESTADO_INICIAL];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
        ];
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'proyecto_padre_id');
    }

    public function adicionales(): HasMany
    {
        return $this->hasMany(self::class, 'proyecto_padre_id');
    }

    /** Personal del proyecto (o del adicional). */
    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class);
    }

    /** Almacenes de obra del proyecto (puede tener varios). */
    public function almacenes(): HasMany
    {
        return $this->hasMany(Almacen::class);
    }

    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function esAdicional(): bool
    {
        return $this->proyecto_padre_id !== null;
    }

    public function getEstadoTextoAttribute(): ?string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** "Otros" muestra lo que se escribió; el resto, su nombre de la lista. */
    public function getModalidadTextoAttribute(): ?string
    {
        if ($this->modalidad === 'otros' && $this->modalidad_otro) {
            return "Otros: {$this->modalidad_otro}";
        }

        return self::MODALIDADES[$this->modalidad] ?? $this->modalidad;
    }
}
