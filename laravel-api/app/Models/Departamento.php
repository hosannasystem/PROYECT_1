<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ubigeo INEI: departamento (código de 2 dígitos). Solo lectura. */
class Departamento extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'nombre'];

    public function provincias(): HasMany
    {
        return $this->hasMany(Provincia::class);
    }
}
