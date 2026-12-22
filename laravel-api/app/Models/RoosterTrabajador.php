<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un trabajador dentro de un rooster, con copia de sus datos (código,
 * nombre, DNI, cargo, tipo). Mientras el rooster no está cerrado la copia se
 * actualiza; al cerrar queda fija.
 */
class RoosterTrabajador extends Model
{
    protected $table = 'rooster_trabajadores';

    protected $fillable = [];

    public function rooster(): BelongsTo
    {
        return $this->belongsTo(Rooster::class);
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function dias(): HasMany
    {
        return $this->hasMany(RoosterDia::class);
    }

    public function copiarDe(Trabajador $t): void
    {
        $this->trabajador_id = $t->id;
        $this->codigo = $t->codigo;
        $this->nombre_completo = $t->nombre_completo;
        $this->dni = $t->dni;
        $this->cargo = $t->cargo;
        $this->tipo_trabajador = $t->tipo_trabajador;
    }
}
