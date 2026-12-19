<?php

namespace App\Services;

use App\Models\Almacen;
use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\MovimientoAlmacen;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Qué stock ve cada persona («2.3 Ver stock de materiales»; decisiones del
 * usuario del 2026-12-18). Tres vistas:
 * - «almacen»: el responsable del almacén, sus almacenes (no cerrados); es
 *   el único que actualiza la ubicación;
 * - «consulta» (solo ver): residente de obra y administrador de obra → los
 *   almacenes de su proyecto; administrador corporativo y gerente → todos;
 * - «area» («Stock de mi área»): el área usuaria, solo las filas de lo que
 *   pidió su área (área de proyecto: en los almacenes de su proyecto; área
 *   corporativa: en todos).
 *
 * El residente se reconoce por su área de proyecto «Residente de obra»
 * (todavía no hay un módulo Residente).
 */
class AlcanceStock
{
    public const VISTAS = ['almacen', 'consulta', 'area'];

    public const AREA_RESIDENTE = 'Residente de obra';

    /**
     * @param  Collection<int, Almacen>  $almacenes  por id
     * @param  array<int, array{0: array<int>, 1: ?array<int>}>  $filtros  [ids de almacén, ids de área o null = todas]
     */
    private function __construct(
        public readonly string $vista,
        public readonly Collection $almacenes,
        public readonly array $filtros,
        public readonly bool $puedeMover,
        public readonly ?Empleado $responsable = null,
        public readonly array $areas = [],
    ) {}

    /** El alcance de quien pide; null si esa vista no le corresponde. */
    public static function de(CuentaEmpleado|User $actor, string $vista): ?self
    {
        if ($actor instanceof User) {
            // Gerente (la ruta ya pidió almacenes.administrar): todo, solo ver.
            return $vista === 'consulta' ? self::todos($actor->empresa_id) : null;
        }

        return match ($vista) {
            'almacen' => self::almacenero($actor),
            'consulta' => self::consulta($actor),
            'area' => self::area($actor),
            default => null,
        };
    }

    /** ¿Ve algo en «consulta»? (para el menú). */
    public static function puedeConsultar(CuentaEmpleado $cuenta): bool
    {
        return self::consulta($cuenta) !== null;
    }

    private static function almacenero(CuentaEmpleado $cuenta): ?self
    {
        $empleados = AlmacenesACargo::empleados($cuenta);
        if ($empleados->isEmpty()) {
            return null;
        }
        $almacenes = AlmacenesACargo::almacenes($cuenta, $empleados);
        $responsable = $empleados->first(fn (Empleado $e) => $almacenes->contains('responsable_id', $e->id)) ?? $empleados->first();

        return new self('almacen', $almacenes, [[$almacenes->keys()->all(), null]], true, $responsable);
    }

    private static function consulta(CuentaEmpleado $cuenta): ?self
    {
        $empresaId = $cuenta->empresa_id;
        if (AprobacionPrecios::administradoresCorporativos($empresaId)->where('cuenta_empleado_id', $cuenta->id)->exists()) {
            return self::todos($empresaId);
        }
        // Residente o administrador de obra: los proyectos donde lo es.
        $proyectos = AprobacionOrdenes::administradoresDeObra($empresaId)->where('cuenta_empleado_id', $cuenta->id)->pluck('proyecto_id')
            ->merge($cuenta->empleadosActivos()->whereNotNull('proyecto_id')
                ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', self::AREA_RESIDENTE))
                ->pluck('proyecto_id'))
            ->unique()->values();
        if ($proyectos->isEmpty()) {
            return null;
        }
        $almacenes = self::almacenesDe($empresaId)->filter(fn (Almacen $a) => $a->tipo === 'proyecto' && $proyectos->contains($a->proyecto_id));

        return new self('consulta', $almacenes, [[$almacenes->keys()->all(), null]], false);
    }

    private static function area(CuentaEmpleado $cuenta): self
    {
        $todos = self::almacenesDe($cuenta->empresa_id);
        $filtros = [];
        $usados = collect();
        $areas = [];
        foreach ($cuenta->empleadosActivos()->with('area:id,nombre,tipo')->get() as $e) {
            if (! $e->area) {
                continue;
            }
            $suyos = $e->area->tipo === Area::TIPO_PROYECTO
                ? $todos->filter(fn (Almacen $a) => $a->tipo === 'proyecto' && $a->proyecto_id === $e->proyecto_id)
                : $todos;
            if ($suyos->isEmpty()) {
                continue;
            }
            $filtros[] = [$suyos->keys()->all(), [$e->area_id]];
            $usados = $usados->union($suyos);
            $areas[$e->area_id] = $e->area->nombre;
        }

        return new self('area', $usados, $filtros, false, null, $areas);
    }

    private static function todos(int $empresaId): self
    {
        $almacenes = self::almacenesDe($empresaId);

        return new self('consulta', $almacenes, [[$almacenes->keys()->all(), null]], false);
    }

    /** Todos los almacenes de la empresa (también los cerrados: pueden tener stock), por id. */
    private static function almacenesDe(int $empresaId): Collection
    {
        return Almacen::where('empresa_id', $empresaId)
            ->with(['proyecto:id,codigo,nombre', 'responsable:id,nombre_completo'])
            ->orderByRaw("CASE tipo WHEN 'proyecto' THEN 1 WHEN 'sede_central' THEN 2 ELSE 3 END")->orderBy('codigo')
            ->get()->keyBy('id');
    }

    /** Solo un almacén (si es uno de los visibles); si no, null. */
    public function soloAlmacen(int $almacenId): ?self
    {
        if (! $this->almacenes->has($almacenId)) {
            return null;
        }
        $filtros = collect($this->filtros)
            ->filter(fn ($f) => in_array($almacenId, $f[0], true))
            ->map(fn ($f) => [[$almacenId], $f[1]])->values()->all();

        // only() de una colección Eloquent no conserva las llaves: se vuelve a indexar por id.
        return new self($this->vista, $this->almacenes->only([$almacenId])->keyBy('id'), $filtros, $this->puedeMover, $this->responsable, $this->areas);
    }

    /** ¿Hay algo de stock en lo que ve? (para mostrar «Stock de mi área» en el menú). */
    public function tieneStock(): bool
    {
        foreach ($this->filtros as [$almacenes, $areas]) {
            if (MovimientoAlmacen::stockPorUbicacion($almacenes, $areas)->isNotEmpty()) {
                return true;
            }
        }

        return false;
    }

    /** ¿Esa área de ese almacén entra en lo que ve? */
    public function ve(int $almacenId, ?int $areaId): bool
    {
        foreach ($this->filtros as [$almacenes, $areas]) {
            if (in_array($almacenId, $almacenes, true) && ($areas === null || in_array($areaId, $areas, true))) {
                return true;
            }
        }

        return false;
    }
}
