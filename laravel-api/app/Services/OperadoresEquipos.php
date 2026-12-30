<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParada;
use App\Models\EquipoParte;
use App\Models\EquipoRecepcion;
use App\Models\EstadoPersonal;
use App\Models\Proyecto;
use App\Models\Trabajador;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Operadores de los equipos.
 *
 * - Asignar o cambiar de operador: el jefe de equipos, su asistente o
 *   Producción de la obra. El controlador solo mira.
 * - El frente de trabajo de cada operador: los mismos (FrentesOperadores).
 * - Recibir y entregar: el operador, desde su celular. Si él no puede (se fue,
 *   no hay internet), la entrega la anotan el jefe o su asistente.
 * - Confirmar una entrega: el operador que recibe el equipo después (al
 *   recibirlo) o el jefe o su asistente.
 */
class OperadoresEquipos
{
    private const JEFATURA = [Area::MODULO_JEFE_EQUIPOS, Area::MODULO_ASISTENTE_EQUIPOS];

    // ── Quién ──

    /** @return Collection<int, Proyecto> */
    public static function proyectos(CuentaEmpleado $cuenta): Collection
    {
        return AccesoEquipos::proyectos($cuenta)->concat(self::deProduccion($cuenta))->unique('id')->sortBy('codigo')->values();
    }

    public static function asigna(CuentaEmpleado $cuenta, Proyecto $p): bool
    {
        return self::confirma($cuenta, $p) || self::deProduccion($cuenta)->contains('id', $p->id);
    }

    /** Confirma entregas y las anota por el operador: jefe de equipos o su asistente. */
    public static function confirma(CuentaEmpleado $cuenta, Proyecto $p): bool
    {
        return AccesoEquipos::proyectos($cuenta, self::JEFATURA)->contains('id', $p->id);
    }

    private static function deProduccion(CuentaEmpleado $cuenta): Collection
    {
        return AccesoEquipos::proyectosDeAreas($cuenta, [AccesoTareo::AREA_PRODUCCION]);
    }

    /** Operadores y conductores que se pueden asignar (los marca RRHH en «Trabajadores de obra»). */
    public static function operadores(Proyecto $p): Collection
    {
        return Trabajador::where('proyecto_id', Trabajador::proyectoDeLista($p)->id)->where('activo', true)
            ->whereNotNull('operador_tipo')->whereNotNull('dni')->orderBy('nombre_completo')->get();
    }

    // ── Ver ──

    public static function ver(CuentaEmpleado $cuenta, Proyecto $p): array
    {
        $equipos = Equipo::where('proyecto_id', $p->id)->with(['dato', 'accesorios', 'paradaAbierta'])->orderBy('id')->get();
        $asignaciones = EquipoAsignacion::whereIn('equipo_id', $equipos->pluck('id'))->whereNull('hasta')->with(['trabajador', 'frentes.actividad.periodos'])->get()->groupBy('equipo_id');
        $deHoy = FrentesOperadores::deHoy($p->id);
        $recepciones = EquipoRecepcion::whereIn('equipo_id', $equipos->pluck('id'))->where(fn ($q) => $q->whereNull('entregado_el')->orWhereNull('confirmado_en'))
            ->with(['asignacion', 'items'])->orderBy('id')->get()->groupBy('equipo_id');

        return [
            'hoy' => ActividadesControl::hoy(),
            'puede_asignar' => self::asigna($cuenta, $p),
            'puede_confirmar' => self::confirma($cuenta, $p),
            'motivos' => self::motivos(),
            // Si Control de proyecto no designó ninguna a un equipo, se elige entre todas las de la obra.
            'actividades' => $deHoy->map(FrentesOperadores::paraLista(...)),
            'operadores' => self::operadores($p)->map(fn (Trabajador $t) => [
                'id' => $t->id, 'nombre' => $t->nombre_completo, 'tipo' => EstadoPersonal::TIPOS_OPERADOR[$t->operador_tipo],
                // Los que manejan este tipo de equipo salen primero al asignar.
                'maneja' => $t->operador_tipo === 'maquinaria_pesada' ? 'pesado' : 'liviano',
            ])->values(),
            'equipos' => $equipos->map(function (Equipo $e) use ($asignaciones, $recepciones, $deHoy) {
                $suyas = ($asignaciones[$e->id] ?? collect())->keyBy('turno');
                $r = $recepciones[$e->id] ?? collect();
                $designadas = FrentesOperadores::designadas($e);
                $opciones = FrentesOperadores::opciones($e, $deHoy, $designadas);

                return self::equipo($e) + [
                    'activo' => $e->activo,
                    'parado' => $e->paradaAbierta?->aviso(),
                    'actividades' => $designadas->map(FrentesOperadores::paraLista(...)),
                    'turnos' => collect(EquipoAsignacion::TURNOS)->map(fn ($texto, $turno) => ['turno' => $turno, 'texto' => $texto, 'asignacion' => isset($suyas[$turno]) ? self::asignacion($suyas[$turno]) + ['frentes' => FrentesOperadores::actuales($suyas[$turno], $opciones)] : null])->values(),
                    'lo_tiene' => $r->firstWhere('entregado_el', null)?->paraLista(),
                    'por_confirmar' => $r->whereNotNull('entregado_el')->map->paraLista()->values(),
                ];
            })->values(),
        ];
    }

    /** Todos los operadores y las entregas y recepciones de un equipo, lo último primero. */
    public static function historial(Equipo $e): array
    {
        return self::equipo($e) + [
            'asignaciones' => EquipoAsignacion::where('equipo_id', $e->id)->with(['trabajador', 'frentes'])->orderByDesc('desde')->orderByDesc('id')->get()->map(fn ($a) => self::asignacion($a) + [
                'frentes' => $a->frentes->reverse()->values()->map(fn ($f) => $f->only(['codigo', 'nombre', 'horas', 'designado_nombre', 'terminado_nombre']) + ['desde' => $f->desde->toDateString(), 'hasta' => $f->hasta?->toDateString()]),
            ]),
            'recepciones' => EquipoRecepcion::where('equipo_id', $e->id)->with(['asignacion', 'items'])->orderByDesc('id')->get()->map->paraLista(),
        ];
    }

    /** «Mis equipos» del operador: los asignados y los que todavía no entregó. */
    public static function misEquipos(CuentaTrabajador $cuenta): array
    {
        $hoy = ActividadesControl::hoy();
        $asignaciones = self::pendientesDe($cuenta)->with(['equipo.dato', 'equipo.accesorios', 'equipo.proyecto', 'equipo.paradaAbierta', 'recepciones.items', 'frentes.actividad.periodos'])->orderBy('id')->get();
        $enManos = EquipoRecepcion::whereIn('equipo_id', $asignaciones->pluck('equipo_id'))->whereNull('entregado_el')->with('asignacion')->get()->keyBy('equipo_id');

        return [
            'hoy' => $hoy,
            'motivos' => self::motivos(),
            'equipos' => $asignaciones->map(function (EquipoAsignacion $a) use ($enManos) {
                $e = $a->equipo;
                $loTiene = $enManos[$e->id] ?? null;
                $mia = $loTiene?->equipo_asignacion_id === $a->id ? $loTiene : null;
                $ultima = $a->recepciones->last();

                return self::equipo($e) + [
                    'asignacion_id' => $a->id,
                    'proyecto' => "{$e->proyecto->codigo} — {$e->proyecto->nombre}",
                    'turno' => EquipoAsignacion::TURNOS[$a->turno],
                    'desde' => $a->desde->toDateString(),
                    'hasta' => $a->hasta?->toDateString(),
                    'frentes' => FrentesOperadores::actuales($a, FrentesOperadores::opciones($e))->whereNull('aviso')->values(),
                    'recepcion' => $mia ? $a->recepciones->firstWhere('id', $mia->id)->setRelation('asignacion', $a)->paraLista() : null,
                    // Lo tiene otro (o él mismo en el otro turno): primero hay que entregarlo.
                    'lo_tiene' => $loTiene && ! $mia ? $loTiene->asignacion->nombre_completo : null,
                    'parado' => $e->paradaAbierta?->aviso(),
                    'puede_recibir' => ! $loTiene && $e->activo,
                    'ultima_entrega' => ! $mia && $ultima ? $ultima->setRelation('asignacion', $a)->paraLista() : null,
                    'accesorios' => $e->accesorios->map->only(['id', 'descripcion', 'cantidad', 'condicion']),
                ];
            })->values(),
        ];
    }

    /** Asignaciones vigentes de un trabajador activo, y las que terminaron sin que entregara el equipo. */
    public static function pendientesDe(CuentaTrabajador $cuenta)
    {
        return EquipoAsignacion::deCuenta($cuenta)->where(fn ($q) => $q
            ->where(fn ($v) => $v->vigentesEn(ActividadesControl::hoy())->whereHas('trabajador', fn ($t) => $t->where('activo', true)))
            ->orWhereHas('recepciones', fn ($r) => $r->whereNull('entregado_el')));
    }

    /** ¿Cuántos equipos le asignaron y nadie tiene todavía? (aviso del Inicio). */
    public static function porRecibir(CuentaTrabajador $cuenta): int
    {
        return collect(self::misEquipos($cuenta)['equipos'])->where('puede_recibir', true)->whereNull('ultima_entrega')->count();
    }

    // ── Asignar ──

    /** @param  array<string, mixed>  $d  {trabajador_id, turno, desde, actividades: list<int>, horas: {id: horas}} */
    public static function asignar(CuentaEmpleado $quien, Equipo $equipo, array $d): EquipoAsignacion
    {
        return self::conEquipo($equipo, function (Equipo $equipo) use ($quien, $d) {
            $hoy = ActividadesControl::hoy();
            $errores = [];
            $turno = is_string($d['turno'] ?? null) ? $d['turno'] : '';
            if (! isset(EquipoAsignacion::TURNOS[$turno])) {
                $errores['turno'] = 'Elige el turno: DÍA o NOCHE.';
            }
            $t = is_numeric($d['trabajador_id'] ?? null) ? self::operadores($equipo->proyecto)->firstWhere('id', (int) $d['trabajador_id']) : null;
            if (! $t) {
                $errores['trabajador_id'] = 'Elige un operador o conductor activo de la obra.';
            }
            $desde = MasterEquipos::fecha($d['desde'] ?? null);
            if ($desde === null || $desde > $hoy) {
                $errores['desde'] = $desde === null ? 'Elige desde qué fecha.' : 'La fecha no puede ser futura.';
            }
            if (! $equipo->activo) {
                $errores['trabajador_id'] = 'Este equipo está inactivo: actívalo primero en el máster.';
            }
            self::lanzar($errores);

            $ultima = EquipoAsignacion::where('equipo_id', $equipo->id)->where('turno', $turno)->orderByDesc('desde')->orderByDesc('id')->first();
            if ($ultima && $ultima->hasta === null && $ultima->trabajador_id === $t->id) {
                self::lanzar(['trabajador_id' => "{$t->nombre_completo} ya es el operador de este turno. Para moverlo a otra actividad usa «Cambiar frente»."]);
            }
            $limite = $ultima?->hasta ?? $ultima?->desde;
            if ($limite && $desde < $limite->toDateString()) {
                self::lanzar(['desde' => "Debe ser desde el {$limite->format('d/m/Y')}: antes lo tenía {$ultima->nombre_completo}."]);
            }
            if ($ultima && $ultima->hasta === null) {
                // Termina el día antes; si ese día ya hizo su parte (cambio a media jornada), ese mismo día.
                $conParte = self::ultimoParte($ultima);
                if ($conParte > $desde) {
                    self::lanzar(['desde' => "{$ultima->nombre_completo} ya hizo partes o paradas hasta el ".date('d/m/Y', strtotime($conParte)).': elige esa fecha o una posterior.']);
                }
                $ultima->hasta = max($ultima->desde->toDateString(), date('Y-m-d', strtotime("$desde -1 day")), (string) $conParte);
                $ultima->terminado_nombre = $quien->nombreCompleto();
                $ultima->save();
                FrentesOperadores::cerrar($ultima);
            }
            $a = new EquipoAsignacion;
            $a->empresa_id = $equipo->empresa_id;
            $a->proyecto_id = $equipo->proyecto_id;
            $a->equipo_id = $equipo->id;
            $a->trabajador_id = $t->id;
            $a->nombre_completo = $t->nombre_completo;
            $a->turno = $turno;
            $a->desde = $desde;
            $a->asignado_nombre = $quien->nombreCompleto();
            $a->save();
            FrentesOperadores::poner($quien, $a, $d['actividades'] ?? null, $d['horas'] ?? null, $desde);

            return $a;
        });
    }

    /** Mueve al operador a otro frente sin quitarlo. @param  array<string, mixed>  $d  {actividades: list<int>, horas: {id: horas}, desde} */
    public static function cambiarFrente(CuentaEmpleado $quien, EquipoAsignacion $asignacion, array $d): void
    {
        self::conEquipo($asignacion->equipo, function (Equipo $equipo) use ($quien, $asignacion, $d) {
            $a = $asignacion->fresh();
            if ($a->hasta || ! $equipo->activo) {
                self::lanzar(['actividades' => $a->hasta ? 'Esta asignación ya terminó. Recarga la página.' : 'Este equipo está inactivo.']);
            }
            $desde = MasterEquipos::fecha($d['desde'] ?? null);
            if ($desde === null || $desde > ActividadesControl::hoy()) {
                self::lanzar(['desde' => $desde === null ? 'Elige desde qué fecha.' : 'La fecha no puede ser futura.']);
            }
            FrentesOperadores::poner($quien, $a, $d['actividades'] ?? null, $d['horas'] ?? null, $desde);
        });
    }

    /**
     * Producción digita, desde hoy, las horas por día de cada operador al lado
     * de las de Control de proyecto. Poner horas en una actividad lo manda a
     * ese frente; los otros frentes que tenía siguen igual.
     *
     * @param  mixed  $filas  [{asignacion_id, actividad_id, horas}]
     */
    public static function ponerHoras(CuentaEmpleado $quien, Equipo $equipo, mixed $filas): void
    {
        if (! is_array($filas) || count($filas) > ActividadesControl::MAX || collect($filas)->contains(fn ($f) => ! is_array($f) || ! is_int($f['asignacion_id'] ?? null) || ! is_int($f['actividad_id'] ?? null))) {
            self::lanzar(['horas' => 'La lista no es válida. Recarga la página.']);
        }
        self::conEquipo($equipo, function (Equipo $equipo) use ($quien, $filas) {
            $asignaciones = EquipoAsignacion::where('equipo_id', $equipo->id)->whereNull('hasta')->with('frentes')->get()->keyBy('id');
            $opciones = FrentesOperadores::opciones($equipo)->pluck('id');
            foreach (collect($filas)->groupBy('asignacion_id') as $id => $suyas) {
                $a = $asignaciones[$id] ?? null;
                if (! $a || ! $equipo->activo) {
                    self::lanzar(['horas' => 'El operador de este equipo cambió. Recarga la página.']);
                }
                $tiene = $a->frentes->whereNull('hasta')->whereIn('control_actividad_id', $opciones)->pluck('horas', 'control_actividad_id')->all();
                // Vacías en una actividad a la que no va: no hay nada que poner.
                $nuevas = $suyas->filter(fn ($f) => array_key_exists($f['actividad_id'], $tiene) || MasterEquipos::texto($f['horas'] ?? null) !== null)->pluck('horas', 'actividad_id')->all();
                $horas = array_replace($tiene, $nuevas);
                FrentesOperadores::poner($quien, $a, array_keys($horas), $horas, ActividadesControl::hoy());
            }
        });
    }

    /** Deja el turno sin operador. Si él todavía tiene el equipo, le sigue saliendo para que lo entregue. */
    public static function terminar(CuentaEmpleado $quien, EquipoAsignacion $asignacion, mixed $hasta): void
    {
        self::conEquipo($asignacion->equipo, function () use ($quien, $asignacion, $hasta) {
            $a = $asignacion->fresh();
            $hasta = MasterEquipos::fecha($hasta);
            if ($a->hasta) {
                self::lanzar(['hasta' => 'Esta asignación ya terminó. Recarga la página.']);
            }
            if ($hasta === null || $hasta > ActividadesControl::hoy() || $hasta < $a->desde->toDateString()) {
                self::lanzar(['hasta' => "Elige una fecha entre el {$a->desde->format('d/m/Y')} y hoy."]);
            }
            if (self::ultimoParte($a) > $hasta) {
                self::lanzar(['hasta' => 'Ya hizo partes o paradas hasta el '.date('d/m/Y', strtotime(self::ultimoParte($a))).': elige esa fecha o una posterior.']);
            }
            $a->hasta = $hasta;
            $a->terminado_nombre = $quien->nombreCompleto();
            $a->save();
            FrentesOperadores::cerrar($a);
        });
    }

    // ── Recibir, entregar y confirmar ──

    /** @param  array<string, mixed>  $d  {fecha, items: [{accesorio_id, ok, condicion, comentario}]} */
    public static function recibir(CuentaTrabajador $cuenta, EquipoAsignacion $asignacion, array $d): EquipoRecepcion
    {
        return self::conEquipo($asignacion->equipo, function (Equipo $equipo) use ($asignacion, $d) {
            $a = $asignacion->fresh(['trabajador']);
            $hoy = ActividadesControl::hoy();
            if (($a->hasta && $a->hasta->toDateString() < $hoy) || ! $a->trabajador->activo || ! $equipo->activo) {
                self::lanzar(['fecha' => 'Este equipo ya no está a tu cargo. Recarga la página.']);
            }
            $loTiene = EquipoRecepcion::where('equipo_id', $equipo->id)->whereNull('entregado_el')->with('asignacion')->first();
            if ($loTiene) {
                self::lanzar(['fecha' => "Todavía lo tiene {$loTiene->asignacion->nombre_completo}: primero debe entregarlo. Si no puede, avisa al jefe de equipos."]);
            }
            $ultimaEntrega = EquipoRecepcion::where('equipo_id', $equipo->id)->max('entregado_el');
            $desde = max($a->desde->toDateString(), substr((string) $ultimaEntrega, 0, 10));
            $errores = [];
            $fecha = self::entre($d['fecha'] ?? null, $desde, $hoy, $errores);
            $items = self::revisados($d['items'] ?? null, $equipo->accesorios, 'accesorio_id', $errores);
            self::lanzar($errores);

            $r = new EquipoRecepcion;
            $r->equipo_id = $equipo->id;
            $r->equipo_asignacion_id = $a->id;
            $r->recibido_el = $fecha;
            $r->recibido_en = now();
            $r->save();
            foreach ($equipo->accesorios->values() as $i => $x) {
                [$ok, $condicion, $comentario] = $items[$x->id];
                $r->items()->create(['orden' => $i + 1, 'descripcion' => $x->descripcion, 'cantidad' => $x->cantidad, 'recibe' => $ok, 'recibe_condicion' => $condicion, 'recibe_comentario' => $comentario]);
            }
            // Al recibirlo confirma lo que entregó el anterior (nadie confirma su propia entrega).
            EquipoRecepcion::where('equipo_id', $equipo->id)->whereNotNull('entregado_el')->whereNull('confirmado_en')
                ->whereHas('asignacion', fn ($q) => $q->where('trabajador_id', '<>', $a->trabajador_id))
                ->update(['confirmado_en' => now(), 'confirmado_nombre' => $a->nombre_completo]);

            return $r;
        });
    }

    /**
     * El operador entrega el equipo; o el jefe de equipos (o su asistente) la
     * anota por él, y entonces queda confirmada.
     *
     * @param  array<string, mixed>  $d  {fecha, motivo, items: [{item_id, ok, condicion, comentario}]}
     */
    public static function entregar(CuentaTrabajador|CuentaEmpleado $quien, EquipoRecepcion $recepcion, array $d): void
    {
        self::conEquipo($recepcion->equipo, function () use ($quien, $recepcion, $d) {
            $r = $recepcion->fresh(['items', 'asignacion']);
            if ($r->entregado_el) {
                self::lanzar(['fecha' => 'Este equipo ya fue entregado. Recarga la página.']);
            }
            $errores = [];
            $fecha = self::entre($d['fecha'] ?? null, $r->recibido_el->toDateString(), ActividadesControl::hoy(), $errores);
            $motivo = is_string($d['motivo'] ?? null) ? $d['motivo'] : '';
            if (! isset(EquipoRecepcion::MOTIVOS[$motivo])) {
                $errores['motivo'] = 'Elige por qué se entrega.';
            }
            $items = self::revisados($d['items'] ?? null, $r->items, 'item_id', $errores);
            self::lanzar($errores);

            $porJefe = $quien instanceof CuentaEmpleado;
            $r->entregado_el = $fecha;
            $r->entregado_en = now();
            $r->motivo = $motivo;
            $r->entregado_nombre = $porJefe ? $quien->nombreCompleto() : $r->asignacion->nombre_completo;
            if ($porJefe) {
                $r->confirmado_en = now();
                $r->confirmado_nombre = $quien->nombreCompleto();
            }
            $r->save();
            foreach ($r->items as $x) {
                [$ok, $condicion, $comentario] = $items[$x->id];
                $x->update(['entrega' => $ok, 'entrega_condicion' => $condicion, 'entrega_comentario' => $comentario]);
            }
        });
    }

    public static function confirmar(CuentaEmpleado $quien, EquipoRecepcion $recepcion): void
    {
        self::conEquipo($recepcion->equipo, function () use ($quien, $recepcion) {
            $r = $recepcion->fresh();
            if (! $r->entregado_el || $r->confirmado_en) {
                self::lanzar(['fecha' => $r->entregado_el ? 'Esta entrega ya está confirmada.' : 'El operador todavía no entregó el equipo.']);
            }
            $r->confirmado_en = now();
            $r->confirmado_nombre = $quien->nombreCompleto();
            $r->save();
        });
    }

    // ── Ayudas ──

    /** Día del último parte diario o de la última parada de esa asignación. */
    private static function ultimoParte(EquipoAsignacion $a): ?string
    {
        return max(EquipoParte::where('equipo_asignacion_id', $a->id)->max('fecha'), EquipoParada::where('equipo_asignacion_id', $a->id)->max('dia'));
    }

    /** Uno por vez en cada equipo. */
    private static function conEquipo(Equipo $equipo, callable $hacer): mixed
    {
        return DB::transaction(fn () => $hacer(Equipo::whereKey($equipo->id)->lockForUpdate()->firstOrFail()));
    }

    /**
     * Lee la revisión de cada accesorio. Deben venir todos.
     *
     * @return array<int, array{0: bool, 1: ?string, 2: ?string}> por id
     */
    private static function revisados(mixed $filas, Collection $esperados, string $llave, array &$errores): array
    {
        $porId = collect(is_array($filas) ? $filas : [])->filter(fn ($f) => is_array($f) && is_numeric($f[$llave] ?? null))->keyBy(fn ($f) => (int) $f[$llave]);
        $r = [];
        foreach ($esperados as $x) {
            $f = $porId[$x->id] ?? null;
            $ok = $f['ok'] ?? null;
            $condicion = MasterEquipos::mayusculas($f['condicion'] ?? null);
            $comentario = MasterEquipos::texto($f['comentario'] ?? null);
            if (! is_bool($ok)) {
                $errores["items.{$x->id}"] = 'Marca si está o falta.';
            } elseif ($ok && $condicion === null) {
                $errores["items.{$x->id}"] = 'Elige en qué condición está.';
            } elseif (mb_strlen((string) $condicion) > 40 || mb_strlen((string) $comentario) > 200) {
                $errores["items.{$x->id}"] = 'El texto es muy largo.';
            }
            $r[$x->id] = [$ok === true, $ok === true ? $condicion : null, $comentario];
        }
        if ($porId->keys()->diff($esperados->pluck('id'))->isNotEmpty()) {
            $errores['fecha'] ??= 'Los accesorios de este equipo cambiaron. Recarga la página.';
        }

        return $r;
    }

    private static function entre(mixed $valor, string $desde, string $hasta, array &$errores): ?string
    {
        $f = MasterEquipos::fecha($valor);
        if ($f === null || $f < $desde || $f > $hasta) {
            $errores['fecha'] = $desde === $hasta ? 'La fecha debe ser la de hoy.' : 'Elige una fecha entre el '.date('d/m/Y', strtotime($desde)).' y hoy.';
        }

        return $f;
    }

    private static function lanzar(array $errores): void
    {
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    private static function motivos(): Collection
    {
        return collect(EquipoRecepcion::MOTIVOS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values();
    }

    private static function equipo(Equipo $e): array
    {
        return ['id' => $e->id, 'codigo' => $e->codigo, 'descripcion' => $e->dato->descripcion, 'modelo' => $e->dato->modelo, 'tipo' => $e->tipo];
    }

    private static function asignacion(EquipoAsignacion $a): array
    {
        return [
            'id' => $a->id, 'trabajador_id' => $a->trabajador_id, 'nombre' => $a->nombre_completo, 'trabajador_activo' => $a->trabajador->activo,
            'turno' => EquipoAsignacion::TURNOS[$a->turno], 'desde' => $a->desde->toDateString(), 'hasta' => $a->hasta?->toDateString(),
            'asignado_nombre' => $a->asignado_nombre, 'terminado_nombre' => $a->terminado_nombre,
        ];
    }
}
