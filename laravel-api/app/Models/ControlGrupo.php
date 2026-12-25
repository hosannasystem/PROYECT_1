<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grupo de actividades de control de un proyecto (1 OBRAS PRELIMINARES). */
class ControlGrupo extends Model
{
    use PerteneceAEmpresa;

    protected $fillable = ['orden', 'nombre'];

    public function actividades(): HasMany
    {
        return $this->hasMany(ControlActividad::class)->orderBy('orden')->orderBy('id');
    }
}
