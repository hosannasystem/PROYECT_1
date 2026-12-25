<?php

namespace App\Models;

/** Decisión de quien aprueba una hoja de parada (igual que en el parte diario). */
class EquipoParadaAprobacion extends EquipoParteAprobacion
{
    protected $table = 'equipo_parada_aprobaciones';
}
