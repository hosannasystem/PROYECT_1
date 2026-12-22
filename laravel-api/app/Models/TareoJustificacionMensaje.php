<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un mensaje de la conversación de una falta (del trabajador o de RRHH). */
class TareoJustificacionMensaje extends Model
{
    protected $table = 'tareo_justificacion_mensajes';

    protected $fillable = [];
}
