<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Quién elabora y quién aprueba la valorización de hospedaje en cada obra: lo
 * elige el gerente, con las mismas opciones que en alimentación. Un adicional
 * sin opción propia usa la de su proyecto principal; sin elegir, no se valoriza.
 */
class HospedajeFlujo extends Model
{
    use PerteneceAEmpresa;

    public const VALORIZACION = AlimentacionFlujo::VALORIZACION;

    protected $table = 'hospedaje_flujos';

    protected $guarded = ['*'];

    public static function valorizacionDe(Proyecto $p): ?string
    {
        $hay = self::whereIn('proyecto_id', array_filter([$p->id, $p->proyecto_padre_id]))->pluck('valorizacion', 'proyecto_id');

        return $hay[$p->id] ?? $hay[$p->proyecto_padre_id] ?? null;
    }
}
