<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AlcanceStock;
use App\Services\AprobacionPrecios;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Quién aprueba el rol de alimentación de cada obra (hoja del usuario): lo
 * elige el gerente. Un adicional sin opción propia usa la de su proyecto
 * principal; si nadie eligió, aprueba el administrador corporativo.
 */
class AlimentacionFlujo extends Model
{
    use PerteneceAEmpresa;

    public const ROL = ['A' => 'Recursos Humanos', 'B' => 'Residente de obra', 'C' => 'Administrador corporativo', 'D' => 'Gerente'];

    public const ROL_SIN_ELEGIR = 'C';

    protected $table = 'alimentacion_flujos';

    protected $guarded = ['*'];

    public static function rolDe(Proyecto $p): string
    {
        $hay = self::whereIn('proyecto_id', array_filter([$p->id, $p->proyecto_padre_id]))->pluck('rol', 'proyecto_id');

        return $hay[$p->id] ?? $hay[$p->proyecto_padre_id] ?? self::ROL_SIN_ELEGIR;
    }

    /** Las personas que hoy aprueban el rol en esa obra, con acceso al sistema. @return Collection<int, array{actor: string, nombre: string}> */
    public static function apruebanRol(Proyecto $p): Collection
    {
        $opcion = self::rolDe($p);
        if ($opcion === 'D') {
            return User::role(User::ROL_GERENTE)->where('empresa_id', $p->empresa_id)->where('activo', true)->orderBy('name')->get()->map(fn (User $u) => ['actor' => self::clave($u), 'nombre' => $u->name])->toBase();
        }
        $obras = array_filter([$p->id, $p->proyecto_padre_id]);
        $de = match ($opcion) {
            // Recursos Humanos de la obra o corporativo.
            'A' => Empleado::where(fn ($q) => $q->whereNull('proyecto_id')->orWhereIn('proyecto_id', $obras))->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO)),
            'B' => Empleado::whereIn('proyecto_id', $obras)->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', AlcanceStock::AREA_RESIDENTE)),
            'C' => AprobacionPrecios::administradoresCorporativos($p->empresa_id),
        };

        return $de->where('empresa_id', $p->empresa_id)->where('activo', true)->where('digitador', false)->whereNotNull('cuenta_empleado_id')->orderBy('nombre_completo')->get()
            ->map(fn (Empleado $e) => ['actor' => "empleado:{$e->cuenta_empleado_id}", 'nombre' => $e->nombre_completo])->toBase()->unique('actor')->values();
    }

    /** Cómo se reconoce a quien entró dentro de apruebanRol. */
    public static function clave(User|CuentaEmpleado $u): string
    {
        return ($u instanceof User ? 'staff:' : 'empleado:').$u->id;
    }
}
