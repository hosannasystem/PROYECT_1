<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AlcanceStock;
use App\Services\AprobacionPrecios;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Quién aprueba el rol de alimentación y quién elabora y aprueba la
 * valorización en cada obra (hojas del usuario): lo elige el gerente. Un adicional sin opción propia usa la de su proyecto
 * principal; si nadie eligió, el rol lo aprueba el administrador corporativo.
 */
class AlimentacionFlujo extends Model
{
    use PerteneceAEmpresa;

    public const ROL = ['A' => 'Recursos Humanos', 'B' => 'Residente de obra', 'C' => 'Administrador corporativo', 'D' => 'Gerente'];

    public const ROL_SIN_ELEGIR = 'C';

    /** Quién elabora y quién aprueba la valorización mensual (hoja del usuario). Sin elegir, no se valoriza. */
    public const VALORIZACION = ['A' => ['elabora' => ValorizacionProveedorFlujo::LOGISTICO, 'aprueba' => ValorizacionProveedorFlujo::ADMINISTRADOR], 'B' => ['elabora' => ValorizacionProveedorFlujo::ADMINISTRADOR, 'aprueba' => ValorizacionProveedorFlujo::GERENTE]];

    protected $table = 'alimentacion_flujos';

    protected $guarded = ['*'];

    public static function rolDe(Proyecto $p): string
    {
        return self::opcion($p, 'rol') ?? self::ROL_SIN_ELEGIR;
    }

    public static function valorizacionDe(Proyecto $p): ?string
    {
        return self::opcion($p, 'valorizacion');
    }

    /** La de la obra o, en un adicional, la de su principal. */
    private static function opcion(Proyecto $p, string $cual): ?string
    {
        $hay = self::whereIn('proyecto_id', array_filter([$p->id, $p->proyecto_padre_id]))->pluck($cual, 'proyecto_id');

        return $hay[$p->id] ?? $hay[$p->proyecto_padre_id] ?? null;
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
