<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una persona dentro de un tareo: un trabajador de obra (trabajador_id) o un
 * empleado del staff (empleado_id), con copia de sus datos (código, nombre,
 * DNI, cargo, categoría, tipo). Mientras el tareo está abierto la copia se
 * actualiza; al cerrar queda fija.
 */
class TareoTrabajador extends Model
{
    protected $table = 'tareo_trabajadores';

    protected $fillable = [];

    public function tareo(): BelongsTo
    {
        return $this->belongsTo(Tareo::class);
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function dias(): HasMany
    {
        return $this->hasMany(TareoDia::class);
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(TareoComentario::class);
    }

    /**
     * Las filas de quien entró, en los tareos de su empresa: por su DNI (y,
     * el empleado, también por sus registros).
     */
    public static function deCuenta(CuentaTrabajador|CuentaEmpleado $cuenta): Builder
    {
        $empleados = $cuenta instanceof CuentaEmpleado ? $cuenta->empleados()->get(['id', 'dni']) : collect();
        $dnis = $cuenta instanceof CuentaEmpleado ? $empleados->pluck('dni')->filter()->unique()->values()->all() : [$cuenta->numero_documento];

        return self::whereHas('tareo', fn ($q) => $q->where('empresa_id', $cuenta->empresa_id))
            ->where(fn ($q) => $q->whereIn('dni', $dnis)->orWhereHas('trabajador', fn ($w) => $w->whereIn('dni', $dnis))
                ->orWhereIn('empleado_id', $empleados->pluck('id')));
    }

    /** Copia los datos actuales del trabajador. */
    public function copiarDe(Trabajador $t): void
    {
        $this->trabajador_id = $t->id;
        $this->empleado_id = null;
        $this->codigo = $t->codigo;
        $this->nombre_completo = $t->nombre_completo;
        $this->dni = $t->dni;
        $this->cargo = $t->cargo;
        $this->categoria = $t->rrhh_categoria_id ? RrhhCategoria::whereKey($t->rrhh_categoria_id)->value('nombre') : null;
        $this->tipo_trabajador = $t->tipo_trabajador;
    }

    /** Copia los datos actuales de un empleado del staff: su código es el DNI y su cargo, el área. */
    public function copiarDeEmpleado(Empleado $e): void
    {
        $this->trabajador_id = null;
        $this->empleado_id = $e->id;
        $this->codigo = $e->dni;
        $this->nombre_completo = mb_strtoupper($e->nombre_completo);
        $this->dni = $e->dni;
        $this->cargo = $e->area ? mb_strtoupper($e->area->nombre) : null;
        $this->categoria = null;
        $this->tipo_trabajador = 'empleado';
    }
}
