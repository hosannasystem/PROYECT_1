<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Empleado de una empresa: corporativo (oficina central, sin
 * proyecto_id) o de un proyecto/adicional. Su código es su DNI.
 * No se borra: si sale, queda Inactivo (con o sin fecha de salida) y
 * guarda la historia; si vuelve, se le crea un registro nuevo.
 *
 * Para entrar al sistema usa una CuentaEmpleado (`cuenta_empleado_id`):
 * una por persona, compartida por sus registros de distintos lugares.
 */
class Empleado extends Model
{
    use PerteneceAEmpresa;

    /** empresa_id, proyecto_id, user_id y cuenta_empleado_id los fija el sistema, nunca el formulario. */
    protected $fillable = [
        'area_id',
        'dni',
        'nombre_completo',
        'profesion',
        'fecha_ingreso',
        'fecha_salida',
        'activo',
        'email',
        'digitador',
    ];

    protected $appends = ['codigo'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'digitador' => 'boolean',
            'fecha_ingreso' => 'date:Y-m-d',
            'fecha_salida' => 'date:Y-m-d',
        ];
    }

    protected static function booted(): void
    {
        // Si se corrige el DNI, su kardex de EPP, sus acciones y su marca lo siguen.
        static::updated(function (Empleado $e) {
            if ($e->wasChanged('dni')) {
                EppKardex::alCambiarDni($e->empresa_id, $e->getPrevious()['dni'] ?? null, $e->dni);
                AccionTrabajador::alCambiarDni($e->empresa_id, $e->getPrevious()['dni'] ?? null, $e->dni);
                TrabajadorRecomendacion::alCambiarDni($e->empresa_id, $e->getPrevious()['dni'] ?? null, $e->dni);
            }
        });
    }

    /** La obra que el administrador corporativo eligió para este pedido (no se guarda). */
    public ?int $paraProyectoId = null;

    /** El gerente que pide: no es un empleado, es un usuario (ver MisRequerimientosController). No se guarda. */
    public bool $gerente = false;

    /** La obra para la que pide: la elegida o la suya. Null: la oficina central. */
    public function obraDelPedido(): ?int
    {
        return $this->paraProyectoId ?? $this->proyecto_id;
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

    /** Cuenta para entrar al sistema (null = sin acceso). */
    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaEmpleado::class, 'cuenta_empleado_id');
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
