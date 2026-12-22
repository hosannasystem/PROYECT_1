<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Proyecto;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Quién ve y quién edita los «Trabajadores de obra» y sus fichas:
 * - Recursos Humanos de obra: ve y edita los de su proyecto.
 * - Recursos Humanos corporativo: ve y edita todos.
 * - Administrador de obra: solo ve los de su proyecto.
 * - Administrador corporativo: solo ve todos.
 * - Gerente: solo ve todos.
 * La REMUNERACIÓN la ven solo Recursos Humanos corporativo (la edita) y el
 * gerente. Siempre por la lista del proyecto principal (los adicionales
 * usan la de su padre).
 */
class AccesoTrabajadores
{
    /**
     * @param  Collection<int, Proyecto>  $ver  proyectos principales que ve, por código
     * @param  array<int, true>  $editar  ids de los que edita
     */
    private function __construct(
        public readonly Collection $ver,
        public readonly array $editar,
        public readonly bool $veRemuneracion,
        public readonly bool $editaRemuneracion,
    ) {}

    public static function de(CuentaEmpleado|User $actor): self
    {
        $principales = Proyecto::where('empresa_id', $actor->empresa_id)->whereNull('proyecto_padre_id');
        if ($actor instanceof User) {
            return new self($principales->orderBy('codigo')->get(), [], true, false);
        }

        $rrhh = Trabajador::proyectosDe($actor);
        $editar = $rrhh->pluck('id')->mapWithKeys(fn ($id) => [$id => true])->all();
        $corporativoRrhh = self::esRrhhCorporativo($actor);

        $esAdminCorp = AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->exists();
        if ($esAdminCorp) {
            $ver = (clone $principales)->orderBy('codigo')->get();
        } else {
            $deObra = AprobacionOrdenes::administradoresDeObra($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->pluck('proyecto_id');
            $padres = Proyecto::whereIn('id', $deObra)->pluck('proyecto_padre_id')->filter();
            $ids = $deObra->merge($padres)->merge($rrhh->pluck('id'))->unique();
            $ver = (clone $principales)->whereIn('id', $ids)->orderBy('codigo')->get();
        }

        return new self($ver, $editar, $corporativoRrhh, $corporativoRrhh);
    }

    /** ¿Tiene un lugar de Recursos Humanos corporativo (sin proyecto)? */
    public static function esRrhhCorporativo(CuentaEmpleado $cuenta): bool
    {
        return $cuenta->empleadosActivos()->whereNull('proyecto_id')
            ->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->exists();
    }

    /** ¿Ve algo? (para mostrarle el menú «Trabajadores de obra»). */
    public static function veAlgo(CuentaEmpleado $cuenta): bool
    {
        return self::de($cuenta)->ver->isNotEmpty();
    }

    /**
     * El proyecto (principal) de la lista de un proyecto, revisando que el
     * actor pueda verla o, con $editar, cambiarla.
     */
    public static function lista(CuentaEmpleado|User $actor, int $proyectoId, bool $editar = false): Proyecto
    {
        $p = Proyecto::where('empresa_id', $actor->empresa_id)->find($proyectoId);
        if (! $p) {
            throw ValidationException::withMessages(['proyecto_id' => ['Elige el proyecto.']]);
        }
        $lista = Trabajador::proyectoDeLista($p);
        $acceso = self::de($actor);
        if ($editar) {
            abort_if($actor instanceof User, 403, 'El gerente solo puede ver los trabajadores: los registra Recursos Humanos.');
            abort_unless($acceso->puedeEditar($lista), 403, 'Solo Recursos Humanos de ese proyecto (o el corporativo) maneja sus trabajadores.');
        } else {
            abort_unless($acceso->puedeVer($lista), 403, 'No tienes acceso a los trabajadores de ese proyecto.');
        }

        return $lista;
    }

    public function puedeVer(Proyecto $lista): bool
    {
        return $this->ver->contains('id', $lista->id);
    }

    public function puedeEditar(Proyecto $lista): bool
    {
        return isset($this->editar[$lista->id]);
    }

    public function editaAlguno(): bool
    {
        return $this->editar !== [];
    }
}
