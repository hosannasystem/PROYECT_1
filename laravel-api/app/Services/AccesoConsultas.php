<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Quién ve las «Consultas de equipos» (solo ver):
 * - Los mismos que ven las actas (AccesoActas): todos los reportes.
 * - El Residente de obra: solo el resumen de horómetro de su proyecto.
 */
class AccesoConsultas
{
    public const DEL_RESIDENTE = ['horometro'];

    /** @return Collection<int, Proyecto> por código */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        $todos = AccesoActas::proyectos($actor);

        return $actor instanceof User ? $todos
            : $todos->merge(AccesoEquipos::proyectosDeAreas($actor, [AccesoTareo::AREA_RESIDENTE]))->unique('id')->sortBy('codigo')->values();
    }

    /** @return array<int, list<string>> reportes que ve en cada proyecto, por id */
    public static function reportes(CuentaEmpleado|User $actor): array
    {
        $todos = AccesoActas::proyectos($actor)->pluck('id')->flip();

        return self::proyectos($actor)->mapWithKeys(fn (Proyecto $p) => [
            $p->id => $todos->has($p->id) ? [...array_keys(ConsultasEquipos::REPORTES), 'horometro'] : self::DEL_RESIDENTE,
        ])->all();
    }
}
