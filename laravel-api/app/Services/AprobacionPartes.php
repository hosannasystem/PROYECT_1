<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\EquipoAsignacion;
use App\Models\EquipoFlujo;
use App\Models\EquipoParada;
use App\Models\EquipoParte;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Partes diarios vistos por el personal de la obra. Quién los ve, los acepta,
 * los aprueba o los devuelve vale igual para las hojas de parada (lo demás de
 * ellas, en ParadasEquipos).
 *
 * - Los ven: el personal de equipos, Producción, Residente y Control de
 *   proyecto (el corporativo, los de todos los proyectos).
 * - Controlador de equipos: llena el parte cuando el operador no puede (sin
 *   internet); el operador después lo acepta desde su celular.
 *   Si el operador ya no está activo o no tiene cuenta, lo acepta el jefe de
 *   equipos o su asistente.
 * - Aprueban, en orden, los de la opción A, B o C del gerente (EquipoFlujo).
 *   Con la primera aprobación el operador ya no puede corregirlo.
 * - Quien le toca aprobar puede devolverlo con un motivo: el operador lo
 *   corrige y las aprobaciones empiezan de nuevo.
 */
class AprobacionPartes
{
    /** Días hacia atrás que el controlador puede llenar (el operador, solo ayer). */
    public const DIAS_CONTROLADOR = 7;

    private const MAX_LISTA = 1000;

    // ── Quién ──

    /** @return Collection<int, Proyecto> */
    public static function proyectos(CuentaEmpleado $cuenta): Collection
    {
        return AccesoEquipos::proyectos($cuenta)->concat(AccesoEquipos::proyectosDeAreas($cuenta, [AccesoTareo::AREA_PRODUCCION, AccesoTareo::AREA_RESIDENTE]))
            ->concat(ActividadesControl::proyectosQueEdita($cuenta))->unique('id')->sortBy('codigo')->values();
    }

    public static function llena(CuentaEmpleado $cuenta, Proyecto $p): bool
    {
        return AccesoEquipos::proyectos($cuenta, [Area::MODULO_CONTROLADOR])->contains('id', $p->id);
    }

    /** @return list<string> con qué cargos puede aprobar en ese proyecto */
    private static function roles(CuentaEmpleado $cuenta, Proyecto $p): array
    {
        return array_values(array_filter(array_keys(EquipoFlujo::APRUEBAN), fn ($rol) => EquipoFlujo::aprobadores($rol, $p)->where('cuenta_empleado_id', $cuenta->id)->exists()));
    }

    /** ¿Le toca a él aprobar ese parte ahora? */
    public static function leToca(CuentaEmpleado $cuenta, EquipoParte|EquipoParada $p): bool
    {
        $rol = $p->esperaA();

        return $rol !== null && EquipoFlujo::aprobadores($rol, $p->proyecto)->where('cuenta_empleado_id', $cuenta->id)->exists();
    }

    /** ¿Puede aceptar por el operador? Solo jefe o asistente, y solo si el operador no puede entrar. */
    public static function aceptaPor(CuentaEmpleado $cuenta, EquipoParte|EquipoParada $p): bool
    {
        if ($p->situacion() !== 'por_aceptar' || ! OperadoresEquipos::confirma($cuenta, $p->proyecto)) {
            return false;
        }
        $t = $p->asignacion->trabajador;

        return ! $t->activo || CuentaTrabajador::where('empresa_id', $p->empresa_id)->where('numero_documento', $t->dni)->doesntExist();
    }

    // ── Ver ──

    public static function opciones(CuentaEmpleado $cuenta): array
    {
        $llena = AccesoEquipos::proyectos($cuenta, [Area::MODULO_CONTROLADOR])->pluck('id');

        return [
            'hoy' => ActividadesControl::hoy(),
            'dias_controlador' => self::DIAS_CONTROLADOR,
            'proyectos' => self::proyectos($cuenta)->map(fn (Proyecto $p) => [
                'id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'llena' => $llena->contains($p->id),
                'aprueban' => array_map(fn ($r) => EquipoFlujo::APRUEBAN[$r], EquipoFlujo::pasos($p)),
            ]),
        ];
    }

    /**
     * Los que le toca aprobar, el más antiguo primero.
     *
     * @param  class-string<EquipoParte|EquipoParada>  $clase
     */
    public static function porAprobar(CuentaEmpleado $cuenta, string $clase = EquipoParte::class): Collection
    {
        $r = collect();
        foreach (self::proyectos($cuenta) as $p) {
            if (! $roles = self::roles($cuenta, $p)) {
                continue;
            }
            $pasos = EquipoFlujo::pasos($p);
            $r = $r->concat($clase::where('proyecto_id', $p->id)->whereNotNull('realizado_en')->whereNull('aprobado_en')->get()
                ->each->setRelation('proyecto', $p)->filter(fn ($x) => in_array($x->esperaA($pasos), $roles, true)));
        }

        return $r->sortBy([['fecha', 'asc'], ['numero', 'asc']])->values();
    }

    /**
     * Partes del proyecto entre dos fechas, lo último primero. De las paradas, también las que siguen abiertas.
     *
     * @param  class-string<EquipoParte|EquipoParada>  $clase
     */
    public static function lista(Proyecto $p, mixed $desde, mixed $hasta, string $clase = EquipoParte::class): array
    {
        [$desde, $hasta] = [MasterEquipos::fecha($desde), MasterEquipos::fecha($hasta)];
        if ($desde === null || $hasta === null || $desde > $hasta) {
            throw ValidationException::withMessages(['desde' => 'Elige desde y hasta qué fecha.']);
        }
        $pasos = EquipoFlujo::pasos($p);
        $paradas = $clase === EquipoParada::class;
        $partes = $clase::where('proyecto_id', $p->id)->where(fn ($q) => $q->whereBetween('fecha', [$desde, $hasta])->when($paradas, fn ($w) => $w->orWhereNull('fin')))
            ->when($paradas, fn ($q) => $q->with('items'))->orderByDesc('fecha')->orderByDesc('numero')->limit(self::MAX_LISTA + 1)->get();
        if ($partes->count() > self::MAX_LISTA) {
            throw ValidationException::withMessages(['desde' => 'Son más de '.self::MAX_LISTA.': elige menos días.']);
        }

        return $partes->map(fn ($x) => $x->setRelation('proyecto', $p)->resumen($pasos))->all();
    }

    /** Equipos con operador asignado ese día que todavía no tienen parte. */
    public static function porLlenar(Proyecto $p, mixed $fecha): array
    {
        $fecha = PartesEquipos::fechaPermitida($fecha, self::DIAS_CONTROLADOR);
        $hechos = EquipoParte::where('proyecto_id', $p->id)->where('fecha', $fecha)->get()->map(fn ($x) => "$x->equipo_id $x->turno");

        return EquipoAsignacion::where('proyecto_id', $p->id)->vigentesEn($fecha)->with('equipo.dato')->orderBy('equipo_id')->orderBy('turno')->orderByDesc('id')->get()
            ->reject(fn ($a) => $hechos->contains("$a->equipo_id $a->turno"))
            ->map(fn ($a) => [
                'asignacion_id' => $a->id, 'fecha' => $fecha, 'turno' => EquipoAsignacion::TURNOS[$a->turno], 'tipo' => $a->equipo->tipo,
                'equipo' => PartesEquipos::nombreEquipo($a->equipo), 'codigo' => $a->equipo->codigo, 'operador' => $a->nombre_completo,
            ])->values()->all();
    }

    /** La hoja, con lo que esta persona puede hacer. */
    public static function hoja(CuentaEmpleado $cuenta, EquipoParte $p): array
    {
        $p = $p->fresh();
        $llena = $p->realizado_en === null && self::llena($cuenta, $p->proyecto);

        return $p->hoja() + [
            'opciones' => $llena ? PartesEquipos::opciones($p) : null,
            'puede' => [
                'llenar' => $llena,
                'borrar' => $llena && $p->digitado_nombre !== null && ! $p->aprobaciones()->exists(),
                'aceptar_por' => self::aceptaPor($cuenta, $p),
                'aprobar' => self::leToca($cuenta, $p),
            ],
        ];
    }

    // ── Aprobar y devolver ──

    public static function aprobar(CuentaEmpleado $cuenta, EquipoParte|EquipoParada $parte, mixed $version): EquipoParte|EquipoParada
    {
        return self::decidir($cuenta, $parte, $version, function (EquipoParte|EquipoParada $p, string $rol) use ($cuenta) {
            $p->aprobaciones()->create(['rol' => $rol, 'decision' => 'aprobado', 'nombre' => $cuenta->nombreCompleto(), 'cuenta_empleado_id' => $cuenta->id]);
            $p->opcion ??= EquipoFlujo::opcionDe($p->proyecto);
            $p->paso++;
            if ($p->paso >= count(EquipoFlujo::OPCIONES[$p->opcion])) {
                $p->aprobado_en = now();
            }
        });
    }

    public static function devolver(CuentaEmpleado $cuenta, EquipoParte|EquipoParada $parte, mixed $version, mixed $motivo): EquipoParte|EquipoParada
    {
        $motivo = MasterEquipos::texto($motivo);
        if ($motivo === null || mb_strlen($motivo) > 500) {
            throw ValidationException::withMessages(['motivo' => $motivo === null ? 'Escribe qué debe corregir.' : 'Máximo 500 letras.']);
        }

        return self::decidir($cuenta, $parte, $version, function (EquipoParte|EquipoParada $p, string $rol) use ($cuenta, $motivo) {
            $p->aprobaciones()->where('decision', 'aprobado')->update(['anulada' => true]);
            $p->aprobaciones()->create(['rol' => $rol, 'decision' => 'observado', 'nombre' => $cuenta->nombreCompleto(), 'cuenta_empleado_id' => $cuenta->id, 'motivo' => $motivo]);
            $p->forceFill([
                'observado' => true, 'paso' => 0, 'opcion' => null, 'realizado_en' => null, 'realizado_nombre' => null, 'realizado_cargo' => null,
                'digitado_en' => null, 'digitado_nombre' => null, 'aceptado_nombre' => null,
            ]);
        });
    }

    private static function decidir(CuentaEmpleado $cuenta, EquipoParte|EquipoParada $parte, mixed $version, callable $hacer): EquipoParte|EquipoParada
    {
        return DB::transaction(function () use ($cuenta, $parte, $version, $hacer) {
            $p = $parte::whereKey($parte->id)->lockForUpdate()->firstOrFail();
            if ($p->realizado_en === null || $p->aprobado_en !== null) {
                throw ValidationException::withMessages([$p::LLAVE => $p->aprobado_en ? $p::ESTE.' ya está aprobad'.$p::O.'.' : 'El operador todavía no terminó '.mb_strtolower($p::ESTE).'.']);
            }
            // Debe decidir sobre lo que vio: pudo cambiar mientras lo leía.
            $p->exigirVersion($version ?? 0);
            if ($p->esperaA() === null) {
                throw ValidationException::withMessages([$p::LLAVE => 'El gerente todavía no eligió quién aprueba los partes y las paradas de este proyecto («Aprobación de equipos»).']);
            }
            abort_unless(self::leToca($cuenta, $p), 403, 'Ahora le toca aprobar a: '.EquipoFlujo::APRUEBAN[$p->esperaA()].'.');
            $hacer($p, $p->esperaA());
            $p->version++;
            $p->save();

            return $p;
        });
    }
}
