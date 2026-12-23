<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kardex de EPP: quién lo llena, quién lo ve y de qué personas.
 * - LLENA: el responsable del almacén de la obra (no cerrado).
 * - VE todo el proyecto: ese almacenero, el Residente y Recursos Humanos de
 *   la obra; todos los proyectos: Recursos Humanos corporativo, el
 *   administrador corporativo y el gerente.
 * - Producción ve solo a los de construcción civil (operarios, oficiales y
 *   peones), igual que en el tareo.
 * - El administrador de obra, las demás áreas y el trabajador no lo ven.
 * Siempre por el proyecto principal (los adicionales usan el de su padre).
 */
class AccesoKardexEpp
{
    /**
     * Obras (principales) cuyo kardex llena, con el registro de empleado que firma.
     *
     * @return Collection<int, Empleado> por id del proyecto principal
     */
    public static function llena(CuentaEmpleado|User $actor): Collection
    {
        if ($actor instanceof User) {
            return collect();
        }
        $yo = AlmacenesACargo::empleados($actor);
        $almacenes = AlmacenesACargo::almacenes($actor, $yo)->where('tipo', 'proyecto')->whereNotNull('proyecto_id');
        $padres = Proyecto::whereIn('id', $almacenes->pluck('proyecto_id'))->pluck('proyecto_padre_id', 'id');
        $r = collect();
        foreach ($almacenes as $a) {
            $principal = $padres[$a->proyecto_id] ?? $a->proyecto_id;
            if (! $r->has($principal)) {
                $r->put($principal, $yo[$a->responsable_id]);
            }
        }

        return $r;
    }

    /**
     * @param  bool  $conProduccion  contar también los que ve solo por ser de Producción
     * @return Collection<int, Proyecto> proyectos principales que ve, por código
     */
    public static function proyectos(CuentaEmpleado|User $actor, bool $conProduccion = true): Collection
    {
        $principales = Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id')->orderBy('codigo');
        if ($actor instanceof User || AccesoTareo::llenaCorporativo($actor) || AccesoTrabajadores::esRrhhCorporativo($actor)) {
            return $principales->get();
        }
        $areas = $conProduccion ? [AccesoTareo::AREA_RESIDENTE, AccesoTareo::AREA_PRODUCCION] : [AccesoTareo::AREA_RESIDENTE];
        $ids = $actor->empleadosActivos()->whereNotNull('proyecto_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->whereIn('nombre', $areas))->pluck('proyecto_id');
        $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();

        return $principales->whereIn('id', $ids->merge($padres)->merge(Trabajador::proyectosDe($actor)->pluck('id'))->merge(self::llena($actor)->keys())->unique())->get();
    }

    /** ¿Ve alguna obra que no llena él mismo? (para el menú «Ver kardex de EPP»). */
    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::proyectos($cuenta)->except(self::llena($cuenta)->keys()->all())->isNotEmpty();
    }

    /**
     * Las personas de esa obra cuyo kardex puede ver el actor.
     *
     * @return Collection<string, array<string, mixed>> por DNI (vacío = no ve ese proyecto)
     */
    public static function personas(CuentaEmpleado|User $actor, Proyecto $obra): Collection
    {
        if (! self::proyectos($actor)->contains('id', $obra->id)) {
            return collect();
        }
        $todos = self::personasDe($obra);

        return self::veTodos($actor, $obra) ? $todos
            : $todos->filter(fn ($p) => in_array($p['regimen'], AccesoTareo::REGIMENES_PRODUCCION, true));
    }

    /** ¿Ve a todas las personas de esa obra? Producción no: solo construcción civil. */
    private static function veTodos(CuentaEmpleado|User $actor, Proyecto $obra): bool
    {
        return self::proyectos($actor, false)->contains('id', $obra->id);
    }

    /**
     * Trabajadores de la lista de la obra y su staff (con el de sus
     * adicionales), una vez por DNI: primero el registro activo y, si hay
     * empate, el de trabajador. Los inactivos salen marcados: su kardex se
     * conserva. Sin DNI no hay kardex (ver sinDni).
     *
     * @return Collection<string, array<string, mixed>> por DNI, activos primero y por nombre
     */
    public static function personasDe(Proyecto $obra): Collection
    {
        $proyectos = Proyecto::where('id', $obra->id)->orWhere('proyecto_padre_id', $obra->id)->pluck('id');
        $trabajadores = Trabajador::where('proyecto_id', $obra->id)->whereNotNull('dni')->orderBy('id')->get()->toBase()->map(fn (Trabajador $t) => [
            'tipo' => 'trabajador', 'dni' => $t->dni, 'codigo' => $t->codigo, 'nombre_completo' => $t->nombre_completo,
            'cargo' => $t->cargo, 'regimen' => $t->regimen, 'activo' => $t->activo,
        ]);
        $staff = Empleado::whereIn('proyecto_id', $proyectos)->whereNotNull('dni')->with('area')
            ->orderByRaw('proyecto_id = ? desc', [$obra->id])->orderBy('id')->get()->toBase()->map(fn (Empleado $e) => [
                'tipo' => 'staff', 'dni' => $e->dni, 'codigo' => $e->dni, 'nombre_completo' => mb_strtoupper($e->nombre_completo),
                'cargo' => $e->area ? mb_strtoupper($e->area->nombre) : null, 'regimen' => 'regimen_comun', 'activo' => $e->activo,
            ]);

        // sortBy es estable: dentro de cada grupo queda primero el trabajador.
        return $trabajadores->concat($staff)->sortBy(fn ($p) => $p['activo'] ? 0 : 1)->unique('dni')
            ->sortBy([['activo', 'desc'], ['nombre_completo', 'asc']])->keyBy('dni');
    }

    /** Trabajadores activos (de los que ve el actor) sin DNI: no pueden tener kardex hasta que Recursos Humanos lo complete. */
    public static function sinDni(CuentaEmpleado|User $actor, Proyecto $obra): int
    {
        return Trabajador::where('proyecto_id', $obra->id)->where('activo', true)->whereNull('dni')
            ->when(! self::veTodos($actor, $obra), fn ($q) => $q->whereIn('regimen', AccesoTareo::REGIMENES_PRODUCCION))->count();
    }

    /** ¿Coincide con lo que se busca en ese campo (nombre_completo o dni)? Partes de palabras, sin importar tildes ni orden. */
    public static function coincide(array $persona, string $texto, string $campo): bool
    {
        $plano = fn (string $s) => mb_strtoupper(Str::ascii($s));
        foreach (preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) as $parte) {
            if (! str_contains($plano($persona[$campo]), $plano($parte))) {
                return false;
            }
        }

        return true;
    }
}
