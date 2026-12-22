<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un trabajador dentro de un tareo, con copia de sus datos (código, nombre,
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

    public function dias(): HasMany
    {
        return $this->hasMany(TareoDia::class);
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(TareoComentario::class);
    }

    /** Copia los datos actuales del trabajador. */
    public function copiarDe(Trabajador $t): void
    {
        $this->trabajador_id = $t->id;
        $this->codigo = $t->codigo;
        $this->nombre_completo = $t->nombre_completo;
        $this->dni = $t->dni;
        $this->cargo = $t->cargo;
        $this->categoria = $t->rrhh_categoria_id ? RrhhCategoria::whereKey($t->rrhh_categoria_id)->value('nombre') : null;
        $this->tipo_trabajador = $t->tipo_trabajador;
    }
}
