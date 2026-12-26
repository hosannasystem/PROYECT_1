<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** «1. Crear datos de equipos»: descripción, modelo y condición, por proyecto. */
class EquipoDato extends Model
{
    use PerteneceAEmpresa;

    /** Condición => [texto, código], como en la hoja. */
    public const CONDICIONES = [
        'alquilado' => ['ALQUILADO', 'AL'],
        'propio' => ['PROPIO', 'PRO'],
    ];

    protected $fillable = ['orden', 'descripcion', 'modelo', 'condicion', 'activo'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'activo' => 'boolean'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function equipos(): HasMany
    {
        return $this->hasMany(Equipo::class);
    }
}
