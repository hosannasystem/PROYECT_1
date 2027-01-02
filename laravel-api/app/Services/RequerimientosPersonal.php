<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\FaseProyecto;
use App\Models\FichaTrabajador;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\RequerimientoPersonal;
use App\Models\RequerimientoPersonalItem;
use App\Models\RrhhCargo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Requerimientos de personal.
 * - Piden: el Residente y el Administrador de obra (solo para su obra), y el
 *   administrador corporativo y el gerente (para la oficina central o una obra).
 * - Aprueba el gerente general (o quien lo reemplaza); lo que pide el propio
 *   gerente queda aprobado al enviarlo.
 * - Ven: quien pide desde una obra, los de esa obra; el corporativo y el
 *   gerente, todos.
 *
 * El actor es una CuentaEmpleado (empleado) o un User (gerente).
 */
class RequerimientosPersonal
{
    public const MAXIMO_ITEMS = 50;

    /**
     * Desde dónde puede pedir: [{empleado_id (0 = gerente), nombre, area, proyecto, elige}].
     * elige = escoge corporativo o una obra; si no, es para su obra.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function lugares(CuentaEmpleado|User $actor): Collection
    {
        if ($actor instanceof User) {
            return $actor->esGerente() && $actor->empresa_id !== null
                ? collect([['empleado_id' => 0, 'nombre' => $actor->name, 'area' => Area::GERENTE_GENERAL, 'proyecto' => null, 'elige' => true]])
                : collect();
        }
        $corporativos = AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->pluck('id');

        return $actor->empleadosActivos()->with(['area:id,nombre,tipo', 'proyecto:id,codigo,nombre'])->orderBy('proyecto_id')->orderBy('id')->get()
            ->filter(fn (Empleado $e) => $corporativos->contains($e->id)
                || ($e->proyecto_id && $e->area?->tipo === Area::TIPO_PROYECTO && in_array($e->area->nombre, PedidoPorGasto::AREAS_OBRA, true)))
            ->map(fn (Empleado $e) => [
                'empleado_id' => $e->id, 'nombre' => $e->nombre_completo, 'area' => $e->area->nombre,
                'proyecto' => $e->proyecto?->only(['id', 'codigo', 'nombre']), 'elige' => $corporativos->contains($e->id),
            ])->values();
    }

    /** ¿Aprueba hoy? El gerente, o el empleado que lo reemplaza: [quien reemplaza|null] o null. */
    public static function aprueba(CuentaEmpleado|User $actor): ?array
    {
        $gerencia = Area::where('empresa_id', $actor->empresa_id)->where('del_sistema', true)->where('nombre', Area::GERENTE_GENERAL)->value('id');
        $permiso = $gerencia ? app(AprobacionRequerimientos::class)->permisos($actor)->first(fn ($p) => $p[0] === $gerencia && $p[1] === null) : null;

        return $permiso ? [$permiso[2]] : null;
    }

    public static function entra(CuentaEmpleado|User $actor): bool
    {
        return self::lugares($actor)->isNotEmpty() || self::aprueba($actor) !== null;
    }

    /** Los que puede ver. */
    public static function visibles(CuentaEmpleado|User $actor): Builder
    {
        $q = RequerimientoPersonal::where('empresa_id', $actor->empresa_id);
        $lugares = self::lugares($actor);
        if ($lugares->contains('elige', true) || self::aprueba($actor)) {
            return $q;
        }

        return $q->whereIn('proyecto_id', $lugares->pluck('proyecto.id')->filter());
    }

    public static function pendientes(CuentaEmpleado|User $actor): int
    {
        return self::aprueba($actor) ? RequerimientoPersonal::where('empresa_id', $actor->empresa_id)->where('estado', RequerimientoPersonal::PENDIENTE)->count() : 0;
    }

    /** @param  array<string, mixed>  $d  {empleado_id, proyecto_id (null = corporativo), items} */
    public static function crear(CuentaEmpleado|User $actor, array $d): RequerimientoPersonal
    {
        $lugar = self::lugares($actor)->firstWhere('empleado_id', (int) $d['empleado_id']);
        if (! $lugar) {
            throw ValidationException::withMessages(['empleado_id' => ['Desde ese lugar no se pide personal.']]);
        }
        $obra = isset($d['proyecto_id']) ? (int) $d['proyecto_id'] : null;
        if (! $lugar['elige']) {
            if ($obra !== null && $obra !== $lugar['proyecto']['id']) {
                throw ValidationException::withMessages(['proyecto_id' => ['Solo puedes pedir personal para tu obra.']]);
            }
            $obra = $lugar['proyecto']['id'];
        }
        if ($obra !== null && ! Proyecto::where('empresa_id', $actor->empresa_id)->where('estado', '<>', 'terminado')->whereKey($obra)->exists()) {
            throw ValidationException::withMessages(['proyecto_id' => ['Esa obra no existe o ya terminó.']]);
        }
        $items = self::limpiar($actor->empresa_id, $d['items'], $obra === null);

        return DB::transaction(function () use ($actor, $lugar, $obra, $items) {
            Empresa::whereKey($actor->empresa_id)->lockForUpdate()->first(); // un número por vez
            $hoy = now(Requerimiento::ZONA);
            $gerente = $actor instanceof User;
            $r = new RequerimientoPersonal;
            $r->forceFill([
                'empresa_id' => $actor->empresa_id,
                'proyecto_id' => $obra,
                'anio' => $hoy->year,
                'correlativo' => (int) RequerimientoPersonal::where('empresa_id', $actor->empresa_id)->where('anio', $hoy->year)->max('correlativo') + 1,
                'fecha' => $hoy->toDateString(),
                'empleado_id' => $gerente ? null : $lugar['empleado_id'],
                'user_id' => $gerente ? $actor->id : null,
                'solicitante_nombre' => mb_strtoupper($lugar['nombre']),
                'area_nombre' => $lugar['area'],
                'estado' => RequerimientoPersonal::PENDIENTE,
            ])->save();
            $r->items()->createMany($items);

            return $gerente ? self::decidir($r, $actor, true) : $r;
        });
    }

    /** Aprueba o rechaza (con motivo) uno pendiente. */
    public static function decidir(RequerimientoPersonal $r, CuentaEmpleado|User $actor, bool $aprobar, ?string $motivo = null): RequerimientoPersonal
    {
        $como = self::aprueba($actor);
        abort_unless($como && $r->empresa_id === $actor->empresa_id, 403, 'Los requerimientos de personal los aprueba el gerente general.');
        $motivo = $aprobar ? null : self::motivo($motivo, 'Escribe por qué lo rechazas.');

        return DB::transaction(function () use ($r, $actor, $aprobar, $motivo, $como) {
            $r = RequerimientoPersonal::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($r->estado !== RequerimientoPersonal::PENDIENTE) {
                throw new HttpException(409, 'Este requerimiento ya no está pendiente (ahora: '.mb_strtolower($r->estado_texto).').');
            }
            $r->forceFill([
                'estado' => $aprobar ? RequerimientoPersonal::APROBADO : RequerimientoPersonal::RECHAZADO,
                'decidido_empleado_id' => $como[0]?->id,
                'decidido_user_id' => $actor instanceof User ? $actor->id : null,
                'decidido_nombre' => mb_strtoupper($como[0]?->nombre_completo ?? $actor->name),
                'decidido_cargo' => $como[0] ? $como[0]->area?->nombre : Area::GERENTE_GENERAL,
                'en_reemplazo' => $como[0] !== null,
                'decidido_en' => now(),
                'motivo' => $motivo,
            ])->save();

            return $r;
        });
    }

    /** ¿Lo puede anular? Quien lo pidió, mientras esté pendiente; el gerente, también el suyo ya aprobado. */
    public static function puedeAnular(RequerimientoPersonal $r, CuentaEmpleado|User $actor): bool
    {
        if ($actor instanceof User) {
            return $r->user_id === $actor->id && in_array($r->estado, [RequerimientoPersonal::PENDIENTE, RequerimientoPersonal::APROBADO], true);
        }

        return $r->empleado_id !== null && $r->estado === RequerimientoPersonal::PENDIENTE && $actor->empleados()->whereKey($r->empleado_id)->exists();
    }

    public static function anular(RequerimientoPersonal $r, CuentaEmpleado|User $actor, ?string $motivo): RequerimientoPersonal
    {
        $motivo = self::motivo($motivo, 'Escribe por qué lo anulas.');

        return DB::transaction(function () use ($r, $actor, $motivo) {
            $r = RequerimientoPersonal::whereKey($r->id)->lockForUpdate()->firstOrFail();
            abort_unless(self::puedeAnular($r, $actor), 409, 'Lo anula quien lo pidió, y solo mientras esté pendiente de aprobación.');
            $r->forceFill(['estado' => RequerimientoPersonal::ANULADO, 'motivo' => $motivo, 'anulado_en' => now()])->save();

            return $r;
        });
    }

    /**
     * Revisa cada puesto y lo deja listo para guardar. En una obra el cargo es
     * de la lista de Recursos Humanos; en la oficina central, si no está en la
     * lista, se escribe (contador, asistente…).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function limpiar(int $empresaId, array $items, bool $corporativo): array
    {
        $fases = FaseProyecto::where('empresa_id', $empresaId)->where('activo', true)->pluck('id')->flip();
        $hoy = CarbonImmutable::now(Requerimiento::ZONA)->startOfDay();
        $texto = fn ($v) => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : '')));
        $entero = fn ($v, int $max) => is_numeric($v) && (int) $v == $v && $v >= 1 && $v <= $max ? (int) $v : null;
        $err = [];
        $limpios = [];
        foreach (array_values($items) as $i => $x) {
            $x = is_array($x) ? $x : [];
            $mal = function (string $campo, string $mensaje) use (&$err, $i) {
                $err["items.$i.$campo"] = [$mensaje];
            };
            $cargo = $texto($x['cargo'] ?? '');
            $deLista = $cargo !== '' ? RrhhCargo::buscar($empresaId, $cargo) : null;
            if ($cargo === '') {
                $mal('cargo', 'Elige el cargo.');
            } elseif (mb_strlen($cargo) > 100) {
                $mal('cargo', 'El cargo es muy largo (hasta 100).');
            } elseif (! $corporativo && ! $deLista?->activo) {
                $mal('cargo', "El cargo «{$cargo}» no está en la lista de Recursos Humanos.");
            }
            if (! $cantidad = $entero($x['cantidad'] ?? null, 999)) {
                $mal('cantidad', 'De 1 a 999 personas.');
            }
            $tiempoUnidad = $x['tiempo_unidad'] ?? null;
            if (! ($tiempo = $entero($x['tiempo'] ?? null, 999)) || ! is_string($tiempoUnidad) || ! isset(RequerimientoPersonalItem::TIEMPOS[$tiempoUnidad])) {
                $mal('tiempo', 'Escribe por cuánto tiempo.');
            }
            $experiencia = null;
            $experienciaUnidad = null;
            if (! in_array($x['experiencia'] ?? null, [null, '', 0, '0'], true)) {
                $experienciaUnidad = $x['experiencia_unidad'] ?? null;
                if (! ($experiencia = $entero($x['experiencia'], 600)) || ! in_array($experienciaUnidad, ['meses', 'anios'], true)) {
                    $mal('experiencia', 'Escribe la experiencia en meses o años (vacío = sin experiencia).');
                }
            }
            $regimen = $x['regimen'] ?? null;
            if (! is_string($regimen) || ! isset(FichaTrabajador::REGIMENES[$regimen])) {
                $mal('regimen', 'Elige el régimen.');
            }
            $observacion = $texto($x['observacion'] ?? '');
            if (mb_strlen($observacion) > 300) {
                $mal('observacion', 'Hasta 300 letras.');
            }
            $fase = $x['fase_proyecto_id'] ?? null;
            if ($fase !== null && $fase !== '' && ! (is_numeric($fase) && $fases->has((int) $fase))) {
                $mal('fase_proyecto_id', 'Esa fase no existe o está inactiva.');
            }
            $inicio = is_string($x['fecha_inicio'] ?? null) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $x['fecha_inicio'], $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? CarbonImmutable::parse($x['fecha_inicio'], Requerimiento::ZONA) : null;
            if (! $inicio) {
                $mal('fecha_inicio', 'Elige la fecha de inicio.');
            } elseif ($inicio->lt($hoy->subYear()) || $inicio->gt($hoy->addYears(5))) {
                $mal('fecha_inicio', 'Revisa el año de la fecha.');
            }
            $limpios[] = [
                'item' => $i + 1, 'cargo' => $deLista->nombre ?? $cargo, 'cantidad' => $cantidad, 'tiempo' => $tiempo, 'tiempo_unidad' => $tiempoUnidad,
                'experiencia' => $experiencia, 'experiencia_unidad' => $experiencia ? $experienciaUnidad : null, 'regimen' => $regimen,
                'observacion' => $observacion ?: null, 'fase_proyecto_id' => $fase ? (int) $fase : null, 'fecha_inicio' => $inicio?->toDateString(),
            ];
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $limpios;
    }

    private static function motivo(?string $motivo, string $falta): string
    {
        $motivo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $motivo)));
        if ($motivo === '' || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => [$motivo === '' ? $falta : 'El motivo puede tener como máximo 300 letras.']]);
        }

        return $motivo;
    }
}
