<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Ítems con que empieza un acta nueva de un proyecto, para equipo pesado o liviano. */
class EquipoActaModelo extends Model
{
    use PerteneceAEmpresa;

    /** Con qué empieza una empresa que todavía no preparó ninguna lista (hoja del usuario). */
    public const INICIAL = [
        'datos' => [['descripcion' => 'TIPO DE EQUIPO'], ['descripcion' => 'MARCA'], ['descripcion' => 'MODELO'], ['descripcion' => 'CÓDIGO'], ['descripcion' => 'PROVEEDOR']],
        'documentos' => [['descripcion' => 'PÓLIZA'], ['descripcion' => 'SOAT']],
        'seguridad' => [['descripcion' => 'FAROS NEBLINEROS'], ['descripcion' => 'FAROS PIRATAS']],
        'inspeccion' => [
            ['titulo' => true, 'descripcion' => 'MOTOR'], ['titulo' => false, 'descripcion' => 'FUNCIONAMIENTO DE MOTOR'],
            ['titulo' => true, 'descripcion' => 'TRANSMISIÓN'], ['titulo' => false, 'descripcion' => 'SONIDO DE TRANSMISIÓN'],
        ],
        'botiquin' => [
            ['titulo' => true, 'descripcion' => 'KIT ANTIDERRAME'], ['titulo' => false, 'descripcion' => 'TRAPO INDUSTRIAL', 'unidad' => 'UNIDAD', 'cantidad' => 1],
            ['titulo' => true, 'descripcion' => 'BOTIQUÍN'], ['titulo' => false, 'descripcion' => 'ALCOHOL', 'unidad' => 'UNIDAD', 'cantidad' => 2],
        ],
    ];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['contenido' => 'array', 'version' => 'integer'];
    }
}
