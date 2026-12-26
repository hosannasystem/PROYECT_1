<?php

namespace App\Services;

use App\Models\Area;
use App\Models\ControlActividad;
use App\Models\ControlActividadPeriodo;
use App\Models\ControlGrupo;
use App\Models\CuentaEmpleado;
use App\Models\EquipoParteActividad;
use App\Models\EstadoPersonal;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Actividades de control» de un proyecto. Las crea y actualiza el área
 * Control de proyecto (la de obra, las de su proyecto y sus adicionales; la
 * corporativa, todas). El personal de equipos y Producción las ven; Producción
 * marca si están realizadas (ActividadesEquipos).
 *
 * Vigencia: desde y hasta (opcional, también futuro). Una actividad es
 * «programada» antes de empezar, «activa» hasta su último día incluido y
 * «terminada» después. Se digitan a mano o se copian del presupuesto.
 */
class ActividadesControl
{
    public const MAX = 500;

    /** @return Collection<int, Proyecto> donde crea y actualiza actividades */
    public static function proyectosQueEdita(CuentaEmpleado $cuenta): Collection
    {
        $lugares = $cuenta->empleadosActivos()->with('area')->get()->filter(fn ($e) => $e->area?->usaModulo(Area::MODULO_CONTROL_PROYECTO));
        $q = Proyecto::where('empresa_id', $cuenta->empresa_id)->orderBy('codigo');
        if (! $lugares->contains(fn ($e) => $e->proyecto_id === null)) {
            $ids = $lugares->pluck('proyecto_id');
            $q->where(fn ($w) => $w->whereIn('id', $ids)->orWhereIn('proyecto_padre_id', $ids));
        }

        return $q->get();
    }

    /** @return Collection<int, Proyecto> donde las ve (las edita, trabaja con equipos o es Producción) */
    public static function proyectos(CuentaEmpleado $cuenta): Collection
    {
        return self::proyectosQueEdita($cuenta)->concat(AccesoEquipos::proyectos($cuenta))->concat(ActividadesEquipos::proyectosQueMarca($cuenta))->unique('id')->sortBy('codigo')->values();
    }

    public static function hoy(): string
    {
        return CarbonImmutable::now(EstadoPersonal::ZONA)->toDateString();
    }

    public static function ver(Proyecto $proyecto): array
    {
        $hoy = self::hoy();
        $enUso = EquipoParteActividad::whereIn('control_actividad_id', ControlActividad::where('proyecto_id', $proyecto->id)->select('id'))->distinct()->pluck('control_actividad_id')->flip();

        return [
            'hoy' => $hoy,
            'grupos' => ControlGrupo::where('proyecto_id', $proyecto->id)->with('actividades.periodos')->orderBy('orden')->orderBy('id')->get()
                ->map(fn (ControlGrupo $g) => [
                    'id' => $g->id,
                    'nombre' => $g->nombre,
                    'actividades' => $g->actividades->map(function (ControlActividad $a) use ($enUso) {
                        $ultimo = $a->periodos->last();

                        return [
                            'id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre,
                            'estado' => self::estado($a),
                            'desde' => $ultimo->desde->toDateString(),
                            'hasta' => $ultimo->hasta?->toDateString(),
                            'periodos' => $a->periodos->map(fn ($p) => [
                                'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta?->toDateString(),
                                'inicio_nombre' => $p->inicio_nombre, 'termino_nombre' => $p->termino_nombre,
                            ]),
                            'en_uso' => $enUso->has($a->id),
                            'actualizado_nombre' => $a->actualizado_nombre,
                            'marca' => $a->marca, 'marca_fecha' => $a->marca_fecha?->toDateString(), 'marca_nombre' => $a->marca_nombre,
                        ];
                    }),
                ]),
        ];
    }

    /**
     * Guarda los grupos con sus actividades, en el orden en que vienen. Lo que
     * no viene no se toca; lo que se borra va en $quitarGrupos y
     * $quitarActividades. Los errores salen como
     * «grupos.{i}.actividades.{j}.{campo}».
     */
    public static function guardar(CuentaEmpleado $quien, Proyecto $proyecto, mixed $grupos, mixed $quitarGrupos, mixed $quitarActividades): void
    {
        $grupos ??= [];
        $quitarGrupos ??= [];
        $quitarActividades ??= [];
        $listas = is_array($grupos) && array_is_list($grupos) && is_array($quitarGrupos) && is_array($quitarActividades)
            && collect($grupos)->every(fn ($g) => is_array($g) && is_array($g['actividades'] ?? []) && array_is_list($g['actividades'] ?? []));
        if (! $listas || count($grupos) + collect($grupos)->sum(fn ($g) => count($g['actividades'] ?? [])) > self::MAX) {
            throw ValidationException::withMessages(['grupos' => 'La lista no es válida (hasta '.self::MAX.' ítems).']);
        }

        DB::transaction(function () use ($quien, $proyecto, $grupos, $quitarGrupos, $quitarActividades) {
            // Uno por vez en el proyecto: dos personas no guardan el mismo código.
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            $gGuardados = ControlGrupo::where('proyecto_id', $proyecto->id)->get()->keyBy('id');
            $aGuardadas = ControlActividad::where('proyecto_id', $proyecto->id)->with('periodos')->get()->keyBy('id');
            $gSalen = $gGuardados->only(array_filter($quitarGrupos, 'is_numeric'))->keyBy('id');
            $aSalen = $aGuardadas->only(array_filter($quitarActividades, 'is_numeric'))->keyBy('id');

            $errores = [];
            $nombres = [];
            $codigos = [];
            $gVistos = [];
            $aVistas = [];
            $limpios = [];
            foreach ($grupos as $i => $g) {
                $n = $i + 1;
                $grupo = self::buscar($gGuardados, $gSalen, $gVistos, $g['id'] ?? null);
                if ($grupo === false) {
                    $errores["grupos.$i.nombre"] = "Grupo $n: ya no existe. Recarga la página.";

                    continue;
                }
                $nombre = MasterEquipos::mayusculas($g['nombre'] ?? null);
                if ($nombre === null || mb_strlen($nombre) > 150) {
                    $errores["grupos.$i.nombre"] = $nombre === null ? "Grupo $n: escribe el nombre del grupo." : "Grupo $n: el nombre es muy largo (hasta 150 letras).";
                }
                $nombres[$nombre ?? ''][] = $i;
                $actividades = [];
                foreach ($g['actividades'] ?? [] as $j => $a) {
                    $a = is_array($a) ? $a : [];
                    $clave = "grupos.$i.actividades.$j";
                    $actividad = self::buscar($aGuardadas, $aSalen, $aVistas, $a['id'] ?? null);
                    if ($actividad === false) {
                        $errores["$clave.nombre"] = 'Esta actividad ya no existe. Recarga la página.';

                        continue;
                    }
                    $f = ['codigo' => MasterEquipos::mayusculas($a['codigo'] ?? null), 'nombre' => MasterEquipos::mayusculas($a['nombre'] ?? null)];
                    if ($f['codigo'] === null || ! preg_match('/^[\p{Lu}0-9.\-]{1,20}$/u', $f['codigo'])) {
                        $errores["$clave.codigo"] = 'El código lleva letras o números, sin espacios (de 1 a 20).';
                    } else {
                        $codigos[$f['codigo']][] = $clave;
                    }
                    if ($f['nombre'] === null || mb_strlen($f['nombre']) > 200) {
                        $errores["$clave.nombre"] = $f['nombre'] === null ? 'Escribe la actividad (o quítala).' : 'La actividad es muy larga (hasta 200 letras).';
                    }
                    $desde = self::desde($actividad ?: null, $a['desde'] ?? null, $errores, "$clave.desde");
                    $actividades[] = [$actividad ?: null, $f, $desde, self::hasta($actividad ?: null, $a, $desde, $errores, "$clave.hasta")];
                }
                $limpios[] = [$grupo ?: null, $nombre, $actividades];
            }

            foreach ($gGuardados->except([...array_keys($gVistos), ...$gSalen->keys()]) as $g) {
                $nombres[$g->nombre][] = null;
            }
            foreach ($aGuardadas->except([...array_keys($aVistas), ...$aSalen->keys()]) as $a) {
                $codigos[$a->codigo][] = null;
            }
            foreach ($nombres as $nombre => $donde) {
                foreach (count($donde) > 1 && $nombre !== '' ? array_filter($donde, 'is_int') : [] as $i) {
                    $errores["grupos.$i.nombre"] ??= 'Grupo '.($i + 1).": «{$nombre}» está repetido.";
                }
            }
            foreach ($codigos as $codigo => $donde) {
                foreach (count($donde) > 1 ? array_filter($donde) : [] as $clave) {
                    $errores["$clave.codigo"] ??= "El código «{$codigo}» está repetido.";
                }
            }
            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            DB::statement('SET CONSTRAINTS control_actividades_codigo_unico DEFERRED');
            $usadas = $aSalen->whereIn('id', EquipoParteActividad::whereIn('control_actividad_id', $aSalen->keys())->distinct()->pluck('control_actividad_id'));
            if ($usadas->isNotEmpty()) {
                throw ValidationException::withMessages(['grupos' => 'Ya se usó en partes diarios y no se puede quitar: '.$usadas->pluck('codigo')->implode(', ').'. Puedes terminarla.']);
            }
            $hechas = $aSalen->where('marca', 'realizado');
            if ($hechas->isNotEmpty()) {
                throw ValidationException::withMessages(['grupos' => 'Producción ya la marcó como realizada y no se puede quitar: '.$hechas->pluck('codigo')->implode(', ').'. Puedes terminarla.']);
            }
            $aSalen->each->delete();
            foreach ($limpios as $i => [$grupo, $nombre, $actividades]) {
                $grupo ??= new ControlGrupo;
                $grupo->empresa_id = $proyecto->empresa_id;
                $grupo->proyecto_id = $proyecto->id;
                $grupo->fill(['orden' => $i + 1, 'nombre' => $nombre])->save();
                foreach ($actividades as $j => [$actividad, $f, $desde, $hasta]) {
                    $actividad ??= new ControlActividad;
                    $actividad->empresa_id = $proyecto->empresa_id;
                    $actividad->proyecto_id = $proyecto->id;
                    $actividad->fill($f + ['control_grupo_id' => $grupo->id, 'orden' => $j + 1]);
                    if (! $actividad->exists || $actividad->isDirty(['codigo', 'nombre'])) {
                        $actividad->actualizado_nombre = $quien->nombreCompleto();
                    }
                    $actividad->save();
                    if ($desde !== null) {
                        $p = $actividad->periodos->last() ?? new ControlActividadPeriodo;
                        if (! $p->exists || $p->desde->toDateString() !== $desde) {
                            $p->control_actividad_id = $actividad->id;
                            $p->desde = $desde;
                            $p->inicio_nombre = $quien->nombreCompleto();
                        }
                        if ($p->hasta?->toDateString() !== $hasta) {
                            $p->hasta = $hasta;
                            $p->termino_nombre = $hasta ? $quien->nombreCompleto() : null;
                        }
                        $p->save();
                    }
                }
            }
            foreach ($gSalen as $g) {
                if (ControlActividad::where('control_grupo_id', $g->id)->exists()) {
                    throw ValidationException::withMessages(['grupos' => "El grupo «{$g->nombre}» todavía tiene actividades: quítalas primero."]);
                }
                $g->delete();
            }
            DB::statement('SET CONSTRAINTS control_actividades_codigo_unico IMMEDIATE');
        });
    }

    /**
     * Partidas del presupuesto del proyecto, para elegir cuáles se agregan.
     *
     * @return list<array{item: string, nivel: int, es_titulo: bool, descripcion: string}>
     */
    public static function delPresupuesto(Proyecto $proyecto): array
    {
        return PresupuestoPartida::whereHas('presupuesto', fn ($q) => $q->where('proyecto_id', $proyecto->id))->orderBy('orden')
            ->get(['item', 'nivel', 'es_titulo', 'descripcion'])->map->only(['item', 'nivel', 'es_titulo', 'descripcion'])->all();
    }

    /** Marca la actividad como terminada: su último día de ejecución es $fecha (también si tenía un «hasta» posterior). */
    public static function terminar(CuentaEmpleado $quien, ControlActividad $actividad, mixed $fecha): void
    {
        DB::transaction(function () use ($quien, $actividad, $fecha) {
            $p = self::ultimoPeriodo($actividad);
            $fecha = MasterEquipos::fecha($fecha) ?? self::error('Elige la fecha en que terminó.');
            if (self::paso($p)) {
                self::error('Esta actividad ya está terminada.');
            }
            if ($fecha > self::hoy()) {
                self::error('La fecha en que terminó no puede ser futura.');
            }
            if ($fecha < $p->desde->toDateString()) {
                self::error('No puede terminar antes de empezar ('.$p->desde->format('d/m/Y').').');
            }
            $p->hasta = $fecha;
            $p->termino_nombre = $quien->nombreCompleto();
            $p->save();
        });
    }

    /**
     * Vuelve a poner activa una terminada, desde $fecha. Si es seguida (o
     * corrige un término puesto por error), continúa el mismo período; si no,
     * empieza otro y el anterior queda en el historial.
     */
    public static function reactivar(CuentaEmpleado $quien, ControlActividad $actividad, mixed $fecha, mixed $hasta = null): void
    {
        DB::transaction(function () use ($quien, $actividad, $fecha, $hasta) {
            $p = self::ultimoPeriodo($actividad);
            $fecha = MasterEquipos::fecha($fecha) ?? self::error('Elige desde qué fecha vuelve a ejecutarse.');
            if (! $p->hasta) {
                self::error('Esta actividad ya está activa.');
            }
            $sinHasta = $hasta === null || $hasta === '';
            $hasta = MasterEquipos::fecha($hasta);
            if (! $sinHasta && ($hasta === null || $hasta < $fecha)) {
                self::error('La fecha «hasta» debe ser igual o posterior a «desde». Déjala vacía si no sabes cuándo termina.');
            }
            if ($fecha > $p->hasta->addDay()->toDateString()) {
                $p = new ControlActividadPeriodo;
                $p->control_actividad_id = $actividad->id;
                $p->desde = $fecha;
                $p->inicio_nombre = $quien->nombreCompleto();
            } elseif ($hasta !== null && $hasta < $p->desde->toDateString()) {
                self::error('«Hasta» no puede ser antes de su inicio ('.$p->desde->format('d/m/Y').').');
            }
            $p->hasta = $hasta;
            $p->termino_nombre = $hasta ? $quien->nombreCompleto() : null;
            $p->save();
        });
    }

    /** programada | activa | terminada, a la fecha de hoy (con sus períodos ya cargados). */
    public static function estado(ControlActividad $a): string
    {
        $ultimo = $a->periodos->last();

        return self::paso($ultimo) ? 'terminada' : ($ultimo->desde->toDateString() > self::hoy() ? 'programada' : 'activa');
    }

    /** ¿Ya pasó su último día? */
    private static function paso(ControlActividadPeriodo $p): bool
    {
        return $p->hasta !== null && $p->hasta->toDateString() < self::hoy();
    }

    /** La fila guardada, null si es nueva o false si ya no existe, se quita o vino dos veces. */
    private static function buscar(Collection $guardados, Collection $salen, array &$vistos, mixed $id): ControlGrupo|ControlActividad|false|null
    {
        if ($id === null) {
            return null;
        }
        $m = is_numeric($id) ? $guardados->get((int) $id) : null;
        if (! $m || $salen->has($m->id) || isset($vistos[$m->id])) {
            return false;
        }
        $vistos[$m->id] = true;

        return $m;
    }

    /** Fecha de inicio por guardar: hoy si es nueva y no la escribió; null si está terminada (no se cambia). */
    private static function desde(?ControlActividad $a, mixed $valor, array &$errores, string $clave): ?string
    {
        $periodos = $a?->periodos;
        if ($periodos?->last() && self::paso($periodos->last())) {
            return null;
        }
        $fecha = $valor === null || $valor === '' ? ($periodos?->last()?->desde->toDateString() ?? self::hoy()) : MasterEquipos::fecha($valor);
        $anterior = $periodos && $periodos->count() > 1 ? $periodos[$periodos->count() - 2]->hasta : null;
        if ($fecha === null) {
            $errores[$clave] = 'La fecha no es válida.';
        } elseif ($anterior && $fecha <= $anterior->toDateString()) {
            $errores[$clave] = 'Debe ser después del '.$anterior->format('d/m/Y').', cuando terminó la vez anterior.';
        }

        return $fecha;
    }

    /** Fecha «hasta» por guardar: la que ya tenía si no viene; null = sin fecha de término. */
    private static function hasta(?ControlActividad $a, array $fila, ?string $desde, array &$errores, string $clave): ?string
    {
        $antes = $a?->periodos->last()?->hasta?->toDateString();
        if (! array_key_exists('hasta', $fila) || isset($errores[str_replace('.hasta', '.desde', $clave)])) {
            $hasta = $antes;
        } elseif ($fila['hasta'] === null || $fila['hasta'] === '') {
            return null;
        } else {
            $hasta = MasterEquipos::fecha($fila['hasta']);
            if ($hasta === null) {
                $errores[$clave] = 'La fecha no es válida.';
            }
        }
        if ($hasta !== null && $desde !== null && $hasta < $desde) {
            $errores[$clave] = 'Debe ser igual o posterior a «desde».';
        }

        return $hasta;
    }

    private static function ultimoPeriodo(ControlActividad $actividad): ControlActividadPeriodo
    {
        Proyecto::whereKey($actividad->proyecto_id)->lockForUpdate()->first();

        return $actividad->periodos()->get()->last();
    }

    private static function error(string $texto): never
    {
        throw ValidationException::withMessages(['fecha' => $texto]);
    }
}
