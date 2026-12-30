<?php

namespace App\Services;

use App\Models\ControlActividad;
use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParada;
use App\Models\EquipoParte;
use App\Models\EquipoParteTiempo;
use App\Models\EquipoTiempo;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Parte de equipo diario.
 *
 * - Lo realiza el operador asignado al equipo en esa fecha y turno. Puede
 *   empezar el de hoy o el de ayer (a veces no hay internet).
 * - Lo guarda las veces que quiera, incompleto; para terminarlo debe estar
 *   completo. Terminado se puede corregir, siempre completo, hasta que alguien
 *   lo apruebe (AprobacionPartes).
 * - Si lo llena el controlador de equipos, el operador debe aceptarlo; si lo
 *   corrige, queda aceptado.
 * - Liviano: kilometraje y viajes. Pesado: horómetro.
 * - Los dos: actividades de control (el liviano, si quiere: ya tiene sus viajes),
 *   las asignadas a su equipo o, si no hay, todas las vigentes. Primero sale el
 *   frente al que lo mandaron ese día (FrentesOperadores).
 * - Las horas asignadas las pone Producción (FrentesOperadores); el parte
 *   guarda las de ese día al terminarlo.
 * - Los dos: tiempos no productivos, en horas y minutos; el pesado también por
 *   horómetro inicial y final si el motor estaba encendido. El estado del equipo es T, o el código del
 *   tiempo no productivo que más duró.
 * - El número lo da el sistema, por proyecto. Sin terminar se puede borrar.
 */
class PartesEquipos
{
    private const MAX_FILAS = 60;

    /** Lo que se manda al guardar. */
    public const CAMPOS = ['lectura_inicial', 'lectura_final', 'combustible', 'abastecimientos', 'viajes', 'actividades', 'tiempos', 'observaciones', 'terminar', 'version'];

    /** Lista del operador: los que puede empezar y los que ya tiene. */
    public static function ver(CuentaTrabajador $cuenta): array
    {
        $hoy = ActividadesControl::hoy();

        return [
            'hoy' => $hoy,
            'por_hacer' => self::porHacer($cuenta, $hoy),
            'partes' => EquipoParte::deCuenta($cuenta)
                ->where(fn ($q) => $q->whereNull('realizado_en')->orWhere('fecha', '>=', self::dias($hoy, -60)))
                ->with('proyecto')->orderByDesc('fecha')->orderByDesc('numero')->get()->map->resumen(),
        ];
    }

    /** Avisos del Inicio: los de días pasados sin terminar, los que debe aceptar y los que le devolvieron. */
    public static function avisos(CuentaTrabajador $cuenta): array
    {
        $n = EquipoParte::deCuenta($cuenta)->whereNull('realizado_en')->get()
            ->filter(fn ($p) => $p->situacion() !== 'sin_terminar' || $p->fecha->toDateString() < ActividadesControl::hoy())->countBy(fn ($p) => $p->situacion());

        return ['partes_sin_terminar' => $n['sin_terminar'] ?? 0, 'partes_por_aceptar' => $n['por_aceptar'] ?? 0, 'partes_observados' => $n['observado'] ?? 0];
    }

    /** Equipos que manejó hoy o ayer y todavía no tienen su parte. */
    private static function porHacer(CuentaTrabajador $cuenta, string $hoy): array
    {
        $r = [];
        foreach ([$hoy, self::dias($hoy, -1)] as $fecha) {
            $asignaciones = EquipoAsignacion::deCuenta($cuenta)->vigentesEn($fecha)->whereHas('trabajador', fn ($t) => $t->where('activo', true))
                ->with(['equipo.dato', 'equipo.proyecto'])->orderBy('id')->get()->unique(fn ($a) => "$a->equipo_id $a->turno");
            foreach ($asignaciones as $a) {
                if (EquipoParte::where('equipo_id', $a->equipo_id)->where('fecha', $fecha)->where('turno', $a->turno)->exists()) {
                    continue;
                }
                $r[] = [
                    'asignacion_id' => $a->id, 'fecha' => $fecha, 'turno' => EquipoAsignacion::TURNOS[$a->turno], 'tipo' => $a->equipo->tipo,
                    'equipo' => self::nombreEquipo($a->equipo), 'codigo' => $a->equipo->codigo, 'proyecto' => "{$a->equipo->proyecto->codigo} — {$a->equipo->proyecto->nombre}",
                ];
            }
        }

        return $r;
    }

    /** Empieza el parte: le da su número y propone el kilometraje con que terminó el anterior. */
    public static function empezar(EquipoAsignacion $a, mixed $fecha, ?CuentaEmpleado $controlador = null): EquipoParte
    {
        return DB::transaction(function () use ($a, $fecha, $controlador) {
            $proyecto = Proyecto::whereKey($a->proyecto_id)->lockForUpdate()->firstOrFail(); // el número, uno por vez
            $equipo = Equipo::whereKey($a->equipo_id)->lockForUpdate()->with('dato')->firstOrFail();
            $a->refresh();
            $fecha = self::fechaPermitida($fecha, $controlador ? AprobacionPartes::DIAS_CONTROLADOR : 1);
            if ((! $controlador && ! $a->trabajador->activo) || $fecha < $a->desde->toDateString() || ($a->hasta && $fecha > $a->hasta->toDateString())) {
                self::lanzar(['fecha' => 'Ese día este equipo no estaba a '.($controlador ? 'cargo de ese operador' : 'tu cargo').'. Recarga la página.']);
            }
            $ya = EquipoParte::where('equipo_id', $equipo->id)->where('fecha', $fecha)->where('turno', $a->turno)->first();
            if ($ya) {
                self::lanzar(['fecha' => "Ese día y turno ya tiene el parte n.º {$ya->numero}, de {$ya->operador}. Recarga la página."]);
            }
            $p = new EquipoParte;
            $p->empresa_id = $a->empresa_id;
            $p->proyecto_id = $proyecto->id;
            $p->numero = (int) EquipoParte::where('proyecto_id', $proyecto->id)->max('numero') + 1;
            $p->equipo_id = $equipo->id;
            $p->equipo_asignacion_id = $a->id;
            $p->tipo = $equipo->tipo;
            $p->equipo_nombre = self::nombreEquipo($equipo);
            $p->equipo_codigo = $equipo->codigo;
            $p->operador = $a->nombre_completo;
            $p->fecha = $fecha;
            $p->turno = $a->turno;
            $p->estado = EquipoTiempo::TRABAJANDO;
            $p->digitado_nombre = $controlador?->nombreCompleto();
            $p->lectura_inicial = EquipoParte::anterior($equipo->id, $fecha, $a->turno)?->lectura_final;
            $p->save();

            return $p;
        });
    }

    /**
     * Lo que se puede marcar en el parte: las actividades de control de su
     * equipo que se ejecutaban ese día (todas las del proyecto, si ese día no
     * tenía ninguna asignada) y los tiempos no productivos activos, más
     * lo que el parte ya tenía marcado.
     *
     * @return array{actividades: Collection, tiempos: Collection}
     */
    public static function opciones(EquipoParte $p): array
    {
        EquipoTiempo::asegurarIniciales($p->proyecto);
        $delDia = ControlActividad::where('proyecto_id', $p->proyecto_id)->activasEn($p->fecha->toDateString())->pluck('id');
        $suyas = $delDia->intersect($p->equipo->actividadesControl()->pluck('control_actividades.id'));
        $frente = $delDia->intersect($p->asignacion->frentes()->vigentesEn($p->fecha->toDateString())->pluck('control_actividad_id'));
        $ids = ($suyas->isEmpty() ? $delDia : $suyas)->concat($frente)->concat($p->actividades()->pluck('control_actividad_id'));

        return [
            // Lo ya marcado conserva el código y el nombre con que se guardó.
            'actividades' => ControlActividad::where('proyecto_id', $p->proyecto_id)->whereIn('id', $ids)
                ->with('grupo')->get()->sortBy(fn ($a) => [$frente->contains($a->id) ? 0 : 1, $a->grupo->orden, $a->grupo->id, $a->orden, $a->id])->values()
                ->map(fn ($a) => ['id' => $a->id, 'grupo' => $frente->contains($a->id) ? 'FRENTE DE TRABAJO DESIGNADO' : $a->grupo->nombre, 'codigo' => $a->codigo, 'nombre' => $a->nombre]),
            'tiempos' => EquipoTiempo::enOrden(EquipoTiempo::where('proyecto_id', $p->proyecto_id)
                ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $p->tiempos()->pluck('equipo_tiempo_id'))))
                ->map->only(['id', 'grupo', 'codigo', 'nombre']),
        ];
    }

    /**
     * Guarda la hoja. Con «terminar» (o si ya estaba terminada) debe estar completa.
     *
     * @param  array<string, mixed>  $d
     * @param  CuentaEmpleado|null  $controlador  si lo llena él por el operador
     */
    public static function guardar(EquipoParte $parte, array $d, ?CuentaEmpleado $controlador = null): EquipoParte
    {
        return DB::transaction(function () use ($parte, $d, $controlador) {
            $p = EquipoParte::whereKey($parte->id)->lockForUpdate()->firstOrFail();
            if ($p->paso > 0) {
                self::lanzar(['parte' => 'Este parte ya fue aprobado: no se puede corregir.']);
            }
            if ($controlador && $p->realizado_en) {
                self::lanzar(['parte' => 'El operador ya realizó este parte: solo él puede corregirlo.']);
            }
            if (array_key_exists('version', $d)) {
                $p->exigirVersion($d['version']);
            }
            $completo = ($d['terminar'] ?? false) === true || $p->realizado_en !== null || $p->digitado_en !== null;
            $errores = [];

            $inicial = self::numero($d['lectura_inicial'] ?? null, 9999999, 'lectura_inicial', $errores);
            $final = self::numero($d['lectura_final'] ?? null, 9999999, 'lectura_final', $errores);
            if ($inicial !== null && $final !== null && $final < $inicial) {
                $errores['lectura_final'] = 'El final no puede ser menor que el inicial.';
            }
            $pesado = $p->tipo === 'pesado';
            if ($pesado && $inicial !== null && $final !== null && $final - $inicial > 24) {
                $errores['lectura_final'] = 'Son más de 24 horas: revisa el horómetro inicial y el final.';
            }
            $viajes = $pesado ? [] : self::filas($d['viajes'] ?? null, 'viajes', $errores, function (array $f, string $campo) use (&$errores, $completo) {
                $r = [
                    'descripcion' => self::texto($f['descripcion'] ?? null, 200, "$campo.descripcion", $errores, true),
                    'origen' => self::texto($f['origen'] ?? null, 120, "$campo.origen", $errores, true),
                    'destino' => self::texto($f['destino'] ?? null, 120, "$campo.destino", $errores, true),
                    'km' => self::numero($f['km'] ?? null, 99999, "$campo.km", $errores),
                    'viajes' => self::entero($f['viajes'] ?? null, "$campo.viajes", $errores),
                ];
                foreach ($completo ? array_keys($r) : ['descripcion'] as $c) {
                    if ($r[$c] === null) {
                        $errores["$campo.$c"] ??= 'Falta.';
                    }
                }

                return $r;
            });
            $opciones = self::opciones($p);
            $actividades = self::marcados($d['actividades'] ?? null, 'actividades', $opciones['actividades'], $p->actividades()->get()->keyBy('control_actividad_id'), false, $errores);
            $tiempos = self::marcados($d['tiempos'] ?? null, 'tiempos', $opciones['tiempos'], $p->tiempos()->get()->keyBy('equipo_tiempo_id'), true, $errores, $pesado);
            if ($pesado) {
                self::revisarTramos($tiempos, $inicial, $final, $errores);
            }
            $hoy = ActividadesControl::hoy();
            $abastecimientos = self::filas($d['abastecimientos'] ?? null, 'abastecimientos', $errores, function (array $f, string $campo) use (&$errores, $hoy) {
                $r = [
                    'fecha' => MasterEquipos::fecha($f['fecha'] ?? null),
                    'unidad' => self::texto($f['unidad'] ?? null, 20, "$campo.unidad", $errores, true),
                    'cantidad' => self::numero($f['cantidad'] ?? null, 99999, "$campo.cantidad", $errores),
                    'interno' => self::texto($f['interno'] ?? null, 120, "$campo.interno", $errores, true),
                    'externo' => self::texto($f['externo'] ?? null, 120, "$campo.externo", $errores, true),
                    'vale' => self::texto($f['vale'] ?? null, 40, "$campo.vale", $errores, true),
                ];
                if ($r['fecha'] === null || $r['fecha'] > $hoy) {
                    $errores["$campo.fecha"] = $r['fecha'] ? 'No puede ser futura.' : 'Falta la fecha.';
                }
                if ($r['unidad'] === null) {
                    $errores["$campo.unidad"] ??= 'Falta.';
                }
                if (! ($r['cantidad'] > 0)) {
                    $errores["$campo.cantidad"] ??= 'Falta.';
                }

                return $r;
            }, ['unidad', 'cantidad', 'interno', 'externo', 'vale']);
            $combustible = [];
            foreach (['inicio', 'final'] as $m) {
                foreach (['galon', 'tablero'] as $x) {
                    $combustible["{$m}_$x"] = self::texto(is_array($d['combustible'] ?? null) ? ($d['combustible']["{$m}_$x"] ?? null) : null, 30, "combustible.$m", $errores);
                }
            }
            $observaciones = self::texto($d['observaciones'] ?? null, 1000, 'observaciones', $errores);

            if ($completo) {
                if ($inicial === null) {
                    $errores['lectura_inicial'] ??= 'Falta el inicial.';
                }
                if ($final === null) {
                    $errores['lectura_final'] ??= 'Falta el final.';
                }
                foreach (['inicio' => 'al iniciar', 'final' => 'al terminar'] as $m => $cuando) {
                    if ($combustible["{$m}_galon"] === null && $combustible["{$m}_tablero"] === null) {
                        $errores["combustible.$m"] ??= "Pon cuánto combustible había $cuando: en galones o según el tablero.";
                    }
                }
                if ($pesado && $actividades === [] && $tiempos === [] && $opciones['actividades']->isNotEmpty()) {
                    $errores['actividades'] ??= 'Marca al menos una actividad. Si no trabajó, anota el tiempo no productivo.';
                }
                if (! $pesado && $viajes === [] && ! isset($errores['viajes']) && ($final !== $inicial || ($observaciones === null && $tiempos === []))) {
                    $errores['viajes'] = 'Agrega al menos un viaje. Si el equipo no se movió, deja el mismo kilometraje y marca el tiempo no productivo o explica en Observaciones.';
                }
            }
            self::lanzar($errores);

            $p->lectura_inicial = $inicial;
            $p->lectura_final = $final;
            foreach ($combustible as $campo => $valor) {
                $p->{"combustible_$campo"} = $valor;
            }
            $p->observaciones = $observaciones;
            if ($p->realizado_en === null) {
                $p->asignadas = FrentesOperadores::horasDe($p->asignacion, $p->fecha->toDateString());
            }
            // El que más duró (si empatan, el primero de la lista).
            $p->estado = collect($tiempos)->sortByDesc('minutos')->first()['codigo'] ?? EquipoTiempo::TRABAJANDO;
            if ($controlador) {
                $p->digitado_nombre = $controlador->nombreCompleto();
                $p->digitado_en = $completo ? now() : null;
            } elseif ($completo && $p->realizado_en === null) {
                $p->firmarOperador();
            }
            if ($completo) {
                $p->observado = false;
            }
            $p->version++;
            $p->save();
            foreach (['viajes' => $viajes, 'abastecimientos' => $abastecimientos, 'actividades' => $actividades, 'tiempos' => $tiempos] as $relacion => $filas) {
                $p->$relacion()->delete();
                foreach ($filas as $i => $f) {
                    $p->$relacion()->create(['orden' => $i + 1] + $f);
                }
            }

            return $p;
        });
    }

    /** El operador acepta el parte (o la hoja de parada) que el controlador llenó por él; o el jefe de equipos, si el operador ya no puede. */
    public static function aceptar(EquipoParte|EquipoParada $parte, mixed $version, ?CuentaEmpleado $jefe = null): EquipoParte|EquipoParada
    {
        return DB::transaction(function () use ($parte, $version, $jefe) {
            $p = $parte::whereKey($parte->id)->lockForUpdate()->firstOrFail();
            if ($p->situacion() !== 'por_aceptar') {
                self::lanzar([$p::LLAVE => $p->realizado_en ? $p::ESTE.' ya fue aceptad'.$p::O.'.' : 'El controlador todavía no terminó de llenarl'.$p::O.'.']);
            }
            $p->exigirVersion($version);
            $p->firmarOperador();
            $p->aceptado_nombre = $jefe?->nombreCompleto();
            $p->version++;
            $p->save();

            return $p;
        });
    }

    /** Sin terminar: el operador borra el suyo; el controlador, solo el que llenó él. */
    public static function borrar(EquipoParte $parte, ?CuentaEmpleado $controlador = null): void
    {
        DB::transaction(function () use ($parte, $controlador) {
            $p = EquipoParte::whereKey($parte->id)->lockForUpdate()->firstOrFail();
            if ($p->realizado_en) {
                self::lanzar(['parte' => 'Este parte ya está terminado: no se puede borrar.']);
            }
            if ($p->aprobaciones()->exists()) {
                self::lanzar(['parte' => 'Este parte fue devuelto para corregir: no se puede borrar.']);
            }
            if ($controlador ? $p->digitado_nombre === null : $p->digitado_en !== null) {
                self::lanzar(['parte' => $controlador ? 'Este parte lo empezó el operador: solo él puede borrarlo.' : 'Este parte lo llenó el controlador: corrígelo o acéptalo.']);
            }
            $p->delete();
        });
    }

    // ── Ayudas ──

    /** Hoy o hasta esos días atrás. */
    public static function fechaPermitida(mixed $fecha, int $dias): string
    {
        $hoy = ActividadesControl::hoy();
        $fecha = MasterEquipos::fecha($fecha);
        if ($fecha === null || $fecha > $hoy || $fecha < self::dias($hoy, -$dias)) {
            self::lanzar(['fecha' => $dias === 1 ? 'Solo puedes empezar el parte de hoy o el de ayer.' : "Elige una fecha de los últimos $dias días."]);
        }

        return $fecha;
    }

    public static function nombreEquipo(Equipo $e): string
    {
        return trim("{$e->dato->descripcion} {$e->dato->modelo}");
    }

    /**
     * Lee las filas de una tabla. Las que están vacías del todo no cuentan.
     *
     * @param  list<string>|null  $cuentan  campos que dicen si la fila tiene algo (todos, si es null)
     */
    public static function filas(mixed $filas, string $nombre, array &$errores, callable $leer, ?array $cuentan = null): array
    {
        if ($filas === null) {
            return [];
        }
        if (! is_array($filas) || count($filas) > self::MAX_FILAS) {
            $errores[$nombre] = 'La lista no es válida (máximo '.self::MAX_FILAS.' filas).';

            return [];
        }
        $r = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $con = $cuentan ? array_intersect_key($f, array_flip($cuentan)) : $f;
            if (array_filter($con, fn ($v) => MasterEquipos::texto($v) !== null) !== []) {
                $r[] = $leer($f, "$nombre.$i");
            }
        }

        return $r;
    }

    /**
     * Lee lo marcado: [{id, horas, minutos, tramos}], una vez cada uno, en el orden de la lista.
     * Los tramos ([{inicial, final}], de horómetro) se suman a las horas y minutos.
     *
     * @param  Collection  $opciones  lo que se puede marcar
     * @param  Collection  $antes  lo que el parte ya tenía, por id
     */
    private static function marcados(mixed $filas, string $nombre, Collection $opciones, Collection $antes, bool $conHoras, array &$errores, bool $conTramos = false): array
    {
        $filas ??= [];
        if (! is_array($filas) || collect($filas)->contains(fn ($f) => ! is_array($f) || ! is_numeric($f['id'] ?? null))) {
            $errores[$nombre] = 'La lista no es válida. Recarga la página.';

            return [];
        }
        $marcados = collect($filas)->keyBy(fn ($f) => (int) $f['id']);
        if ($marcados->keys()->diff($opciones->pluck('id'))->isNotEmpty()) {
            $errores[$nombre] = 'La lista cambió. Recarga la página.';
        }
        $llave = $nombre === 'actividades' ? 'control_actividad_id' : 'equipo_tiempo_id';
        $r = [];
        foreach ($opciones as $o) {
            if (! $f = $marcados->get($o['id'])) {
                continue;
            }
            [$h, $m] = [MasterEquipos::texto($f['horas'] ?? null) ?? '0', MasterEquipos::texto($f['minutos'] ?? null) ?? '0'];
            $total = preg_match('/^\d{1,2}$/', $h) && preg_match('/^[0-5]?\d$/', $m) ? $h * 60 + $m : null;
            if ($total === null || $total > 1440) {
                $errores["$nombre.{$o['id']}"] = 'Horas de 0 a 24 y minutos de 0 a 59.';
                $total = null; // no cuenta en la suma
            }
            $tramos = $conTramos ? self::tramos($f['tramos'] ?? null, "$nombre.{$o['id']}", $errores) : [];
            if ($total !== null && ! isset($errores["$nombre.{$o['id']}"])) {
                $total += (int) round(EquipoParteTiempo::encendido($tramos) * 60);
            }
            if ($total !== null && $total > 1440) {
                $errores["$nombre.{$o['id']}"] = 'Son más de 24 horas.';
            } elseif ($total === 0 && $conHoras && ! isset($errores["$nombre.{$o['id']}"])) {
                $errores["$nombre.{$o['id']}"] = $conTramos ? 'Pon el horómetro inicial y final, o cuánto tiempo fue.' : 'Pon cuánto tiempo fue.';
            }
            $copia = $antes->get($o['id'])?->only(['grupo', 'codigo', 'nombre']) ?? array_intersect_key($o, array_flip(['grupo', 'codigo', 'nombre']));
            $r[] = [$llave => $o['id'], 'minutos' => $total ?: null] + ($conTramos ? ['tramos' => $tramos ?: null] : []) + $copia;
        }
        if (! isset($errores[$nombre]) && collect($r)->sum('minutos') > 1440) {
            $errores[$nombre] = 'Entre todos suman más de 24 horas.';
        }

        return $r;
    }

    /** @return list<array{0: float, 1: float}> los que están llenos, en orden */
    private static function tramos(mixed $filas, string $campo, array &$errores): array
    {
        $filas ??= [];
        if (! is_array($filas) || count($filas) > 20) {
            $errores[$campo] = 'Máximo 20 tramos de horómetro.';

            return [];
        }
        $r = [];
        foreach ($filas as $f) {
            $malos = [];
            $i = self::numero($f['inicial'] ?? null, 9999999, 'x', $malos);
            $n = self::numero($f['final'] ?? null, 9999999, 'x', $malos);
            if ($i === null && $n === null && $malos === []) {
                continue;
            }
            if ($malos !== [] || $i === null || $n === null || $n <= $i) {
                $errores[$campo] ??= $malos !== [] ? 'Horómetro: solo números, con punto para los decimales (1011.5).'
                    : ($i === null ? 'Falta el horómetro inicial.' : ($n === null ? 'Falta el horómetro final.' : 'El horómetro final debe ser mayor que el inicial.'));

                continue;
            }
            $r[] = [$i, $n];
        }
        sort($r);

        return $r;
    }

    /** Los tramos van dentro del horómetro del turno y no se cruzan entre sí, tampoco entre motivos. */
    private static function revisarTramos(array $tiempos, ?float $inicial, ?float $final, array &$errores): void
    {
        $todos = collect($tiempos)->flatMap(fn ($t) => collect($t['tramos'] ?? [])->map(fn ($x) => [...$x, $t]))->sortBy(fn ($x) => $x[0])->values();
        $antes = null;
        foreach ($todos as $x) {
            [$i, $n, $t] = $x;
            $campo = "tiempos.{$t['equipo_tiempo_id']}";
            if (($inicial !== null && $i < $inicial) || ($final !== null && $n > $final)) {
                $errores[$campo] ??= "De $i a $n está fuera del horómetro del turno (".($inicial ?? '…').' a '.($final ?? '…').').';
            } elseif ($antes && $i < $antes[1]) {
                $errores[$campo] ??= "De $i a $n se cruza con otro tramo: {$antes[2]['codigo']}, de {$antes[0]} a {$antes[1]}.";
            }
            $antes = $antes && $antes[1] > $n ? $antes : $x;
        }
    }

    /** Número con hasta 2 decimales y punto. «19,500» no se adivina: se avisa. */
    public static function numero(mixed $v, float $max, string $campo, array &$errores): ?float
    {
        $t = MasterEquipos::texto($v);
        if ($t === null) {
            return null;
        }
        if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $t) || (float) $t > $max) {
            $errores[$campo] = 'Solo números, con punto para los decimales (19500.5).';

            return null;
        }

        return (float) $t;
    }

    private static function entero(mixed $v, string $campo, array &$errores): ?int
    {
        $t = MasterEquipos::texto($v);
        if ($t === null) {
            return null;
        }
        if (! preg_match('/^[1-9]\d{0,2}$/', $t)) {
            $errores[$campo] = 'De 1 a 999.';

            return null;
        }

        return (int) $t;
    }

    public static function texto(mixed $v, int $max, string $campo, array &$errores, bool $mayusculas = false): ?string
    {
        $t = $mayusculas ? MasterEquipos::mayusculas($v) : MasterEquipos::texto($v);
        if (mb_strlen((string) $t) > $max) {
            $errores[$campo] = "Máximo $max letras.";
        }

        return $t;
    }

    private static function dias(string $fecha, int $n): string
    {
        return date('Y-m-d', strtotime("$fecha $n day"));
    }

    private static function lanzar(array $errores): void
    {
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }
}
