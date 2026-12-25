<?php

namespace App\Services;

use App\Models\ControlActividad;
use App\Models\CuentaTrabajador;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParte;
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
 *   completo. Terminado se puede corregir, siempre completo.
 * - Liviano: kilometraje y viajes. Pesado: horómetro, actividades de control y
 *   tiempos no productivos; el estado del equipo es T, o el código del tiempo
 *   no productivo que más duró.
 * - El número lo da el sistema, por proyecto. Sin terminar se puede borrar.
 */
class PartesEquipos
{
    private const MAX_FILAS = 60;

    /** Lista del operador: los que puede empezar y los que ya tiene. */
    public static function ver(CuentaTrabajador $cuenta): array
    {
        $hoy = ActividadesControl::hoy();

        return [
            'hoy' => $hoy,
            'por_hacer' => self::porHacer($cuenta, $hoy),
            'partes' => EquipoParte::deCuenta($cuenta)
                ->where(fn ($q) => $q->whereNull('realizado_en')->orWhere('fecha', '>=', self::dias($hoy, -60)))
                ->orderByDesc('fecha')->orderByDesc('numero')->get()->map->resumen(),
        ];
    }

    /** ¿Cuántos partes de días pasados dejó sin terminar? (aviso del Inicio). */
    public static function sinTerminar(CuentaTrabajador $cuenta): int
    {
        return EquipoParte::deCuenta($cuenta)->whereNull('realizado_en')->where('fecha', '<', ActividadesControl::hoy())->count();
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
    public static function empezar(CuentaTrabajador $cuenta, mixed $asignacionId, mixed $fecha): EquipoParte
    {
        $a = is_numeric($asignacionId) ? EquipoAsignacion::deCuenta($cuenta)->with(['equipo', 'trabajador'])->find((int) $asignacionId) : null;
        abort_unless((bool) $a, 404);

        return DB::transaction(function () use ($a, $fecha) {
            $proyecto = Proyecto::whereKey($a->proyecto_id)->lockForUpdate()->firstOrFail(); // el número, uno por vez
            $equipo = Equipo::whereKey($a->equipo_id)->lockForUpdate()->with('dato')->firstOrFail();
            $a->refresh();
            $hoy = ActividadesControl::hoy();
            $fecha = MasterEquipos::fecha($fecha);
            if ($fecha === null || ! in_array($fecha, [$hoy, self::dias($hoy, -1)], true)) {
                self::lanzar(['fecha' => 'Solo puedes empezar el parte de hoy o el de ayer.']);
            }
            if (! $a->trabajador->activo || $fecha < $a->desde->toDateString() || ($a->hasta && $fecha > $a->hasta->toDateString())) {
                self::lanzar(['fecha' => 'Ese día este equipo no estaba a tu cargo. Recarga la página.']);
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
            $p->lectura_inicial = EquipoParte::anterior($equipo->id, $fecha, $a->turno)?->lectura_final;
            $p->save();

            return $p;
        });
    }

    /**
     * Lo que se puede marcar en el parte de un equipo pesado: las actividades de
     * control que se ejecutaban ese día y los tiempos no productivos activos, más
     * lo que el parte ya tenía marcado. Null en un liviano.
     *
     * @return array{actividades: Collection, tiempos: Collection}|null
     */
    public static function opciones(EquipoParte $p): ?array
    {
        if ($p->tipo !== 'pesado') {
            return null;
        }
        EquipoTiempo::asegurarIniciales($p->proyecto);

        return [
            // Lo ya marcado conserva el código y el nombre con que se guardó.
            'actividades' => ControlActividad::where('proyecto_id', $p->proyecto_id)
                ->where(fn ($q) => $q->activasEn($p->fecha->toDateString())->orWhereIn('id', $p->actividades()->pluck('control_actividad_id')))
                ->with('grupo')->get()->sortBy(fn ($a) => [$a->grupo->orden, $a->grupo->id, $a->orden, $a->id])->values()
                ->map(fn ($a) => ['id' => $a->id, 'grupo' => $a->grupo->nombre, 'codigo' => $a->codigo, 'nombre' => $a->nombre]),
            'tiempos' => EquipoTiempo::where('proyecto_id', $p->proyecto_id)
                ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $p->tiempos()->pluck('equipo_tiempo_id')))
                ->orderByRaw("grupo = 'mano_obra'")->orderBy('orden')->orderBy('id')->get()->map->only(['id', 'grupo', 'codigo', 'nombre']),
        ];
    }

    /**
     * Guarda la hoja. Con «terminar» (o si ya estaba terminada) debe estar completa.
     *
     * @param  array<string, mixed>  $d
     */
    public static function guardar(EquipoParte $parte, array $d): EquipoParte
    {
        return DB::transaction(function () use ($parte, $d) {
            $p = EquipoParte::whereKey($parte->id)->lockForUpdate()->firstOrFail();
            $completo = ($d['terminar'] ?? false) === true || $p->realizado_en !== null;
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
            $actividades = $pesado ? self::marcados($d['actividades'] ?? null, 'actividades', $opciones['actividades'], $p->actividades()->get()->keyBy('control_actividad_id'), false, $errores) : [];
            $tiempos = $pesado ? self::marcados($d['tiempos'] ?? null, 'tiempos', $opciones['tiempos'], $p->tiempos()->get()->keyBy('equipo_tiempo_id'), true, $errores) : [];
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
                if (! $pesado && $viajes === [] && ! isset($errores['viajes']) && ($final !== $inicial || $observaciones === null)) {
                    $errores['viajes'] = 'Agrega al menos un viaje. Si el equipo no se movió, deja el mismo kilometraje y explica en Observaciones.';
                }
            }
            self::lanzar($errores);

            $p->lectura_inicial = $inicial;
            $p->lectura_final = $final;
            foreach ($combustible as $campo => $valor) {
                $p->{"combustible_$campo"} = $valor;
            }
            $p->observaciones = $observaciones;
            // El que más duró (si empatan, el primero de la lista).
            $p->estado = collect($tiempos)->sortByDesc('minutos')->first()['codigo'] ?? EquipoTiempo::TRABAJANDO;
            if ($completo && $p->realizado_en === null) {
                $p->realizado_en = now();
                $p->realizado_nombre = $p->operador;
                $p->realizado_cargo = ($p->tipo === 'liviano' ? 'CONDUCTOR' : 'OPERADOR').' DE '.$p->equipo_nombre;
            }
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

    public static function borrar(EquipoParte $parte): void
    {
        DB::transaction(function () use ($parte) {
            $p = EquipoParte::whereKey($parte->id)->lockForUpdate()->firstOrFail();
            if ($p->realizado_en) {
                self::lanzar(['parte' => 'Este parte ya está terminado: no se puede borrar.']);
            }
            $p->delete();
        });
    }

    // ── Ayudas ──

    public static function nombreEquipo(Equipo $e): string
    {
        return trim("{$e->dato->descripcion} {$e->dato->modelo}");
    }

    /**
     * Lee las filas de una tabla. Las que están vacías del todo no cuentan.
     *
     * @param  list<string>|null  $cuentan  campos que dicen si la fila tiene algo (todos, si es null)
     */
    private static function filas(mixed $filas, string $nombre, array &$errores, callable $leer, ?array $cuentan = null): array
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
     * Lee lo marcado: [{id, horas, minutos}], una vez cada uno, en el orden de la lista.
     *
     * @param  Collection  $opciones  lo que se puede marcar
     * @param  Collection  $antes  lo que el parte ya tenía, por id
     */
    private static function marcados(mixed $filas, string $nombre, Collection $opciones, Collection $antes, bool $conHoras, array &$errores): array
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
            } elseif ($total === 0 && $conHoras) {
                $errores["$nombre.{$o['id']}"] = 'Pon cuánto tiempo fue.';
            }
            $copia = $antes->get($o['id'])?->only(['grupo', 'codigo', 'nombre']) ?? array_intersect_key($o, array_flip(['grupo', 'codigo', 'nombre']));
            $r[] = [$llave => $o['id'], 'minutos' => $total ?: null] + $copia;
        }
        if (! isset($errores[$nombre]) && collect($r)->sum('minutos') > 1440) {
            $errores[$nombre] = 'Entre todos suman más de 24 horas.';
        }

        return $r;
    }

    /** Número con hasta 2 decimales y punto. «19,500» no se adivina: se avisa. */
    private static function numero(mixed $v, float $max, string $campo, array &$errores): ?float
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

    private static function texto(mixed $v, int $max, string $campo, array &$errores, bool $mayusculas = false): ?string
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
