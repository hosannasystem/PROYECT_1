<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Empleado de una empresa: corporativo (oficina central, sin
 * proyecto_id) o de un proyecto/adicional. Su código es su DNI.
 * No se borra: si sale, queda Inactivo (con o sin fecha de salida) y
 * guarda la historia; si vuelve, se le crea un registro nuevo.
 *
 * También es el actor "empleado" (guard `sanctum_empleado`) para cuando
 * los empleados entren al sistema — por ahora ese ingreso está apagado.
 */
class Empleado extends Authenticatable
{
    use HasApiTokens, Notifiable, PerteneceAEmpresa;

    /** empresa_id, proyecto_id y user_id los fija el sistema, nunca el formulario. */
    protected $fillable = [
        'area_id',
        'dni',
        'nombre_completo',
        'profesion',
        'fecha_ingreso',
        'fecha_salida',
        'activo',
        'email',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = ['codigo'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
            'fecha_ingreso' => 'date:Y-m-d',
            'fecha_salida' => 'date:Y-m-d',
        ];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function esCorporativo(): bool
    {
        return $this->proyecto_id === null;
    }

    /** El código del empleado es su DNI (decisión del negocio). */
    public function getCodigoAttribute(): ?string
    {
        return $this->dni;
    }
}
