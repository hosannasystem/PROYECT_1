<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Comentario de Producción o del Residente sobre un trabajador del tareo. */
class TareoComentario extends Model
{
    protected $table = 'tareo_comentarios';

    protected $fillable = [];

    public const TIPOS = ['produccion' => 'Producción', 'residente' => 'Residente de obra'];
}
