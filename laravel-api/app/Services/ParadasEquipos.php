<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoParada;
use App\Models\EstadoPersonal;
use App\Models\Proyecto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hoja de parada de equipo.
 *
 * - La abre el operador cuando el equipo se para (o el controlador por él, si
 *   no hay internet). Desde el inicio y hasta que se ponga el fin, el equipo
 *   está PARADO; el estado del operador no cambia.
 * - Se guarda las veces que haga falta. Para terminarla: fin, al menos un ítem,
 *   y en cada ítem cómo salió y cómo volvió (texto libre).
 * - Un equipo no puede tener dos paradas a la misma hora.
 * - Aceptar, aprobar y devolver: igual que el parte diario (AprobacionPartes).
 * - Soluciones: las anota quien digita en el área de equipos (el asistente, o
 *   el jefe si no hay). No cambian lo que firmó el operador; en una hoja
 *   aprobada se pueden agregar las que faltan, no cambiar las que ya están.
 */
class ParadasEquipos
{
    public const CAMPOS = ['inicio', 'fin', 'motivos', 'motivo_detalle', 'comentario', 'items', 'accesorios', 'terminar', 'version'];

    // ── Ver ──

    public static function ver(CuentaTrabajador $cuenta): array
    {
        $hoy = ActividadesControl::hoy();
        $ayer = date('Y-m-d', strtotime("$hoy -1 day"));
        $asignaciones = EquipoAsignacion::deCuenta($cuenta)->where('desde', '<=', $hoy)->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', $ayer))
            ->whereHas('trabajador', fn ($t) => $t->where('activo', true));

        return [
            'ahora' => EquipoParada::hora(now()),
            'equipos' => self::equipos($asignaciones->with('equipo.proyecto')),
            'paradas' => EquipoParada::deCuenta($cuenta)->where(fn ($q) => $q->whereNull('realizado_en')->orWhere('fecha', '>=', date('Y-m-d', strtotime("$hoy -60 day"))))
                ->with(['proyecto', 'items'])->orderByDesc('inicio')->orderByDesc('id')->get()->map->resumen(),
        ];
    }

    /** Equipos con operador ese día, para que el controlador abra la hoja por él. */
    public static function porParar(Proyecto $p, mixed $fecha): array
    {
        $fecha = PartesEquipos::fechaPermitida($fecha, AprobacionPartes::DIAS_CONTROLADOR);

        return self::equipos(EquipoAsignacion::where('proyecto_id', $p->id)->vigentesEn($fecha)->with('equipo.proyecto'));
    }

    private static function equipos($asignaciones): array
    {
        return $asignaciones->with(['equipo.dato', 'equipo.paradaAbierta'])->orderBy('equipo_id')->orderBy('turno')->orderByDesc('id')->get()->map(fn (EquipoAsignacion $a) => [
            'asignacion_id' => $a->id, 'equipo' => PartesEquipos::nombreEquipo($a->equipo), 'codigo' => $a->equipo->codigo, 'operador' => $a->nombre_completo,
            'turno' => EquipoAsignacion::TURNOS[$a->turno], 'proyecto' => "{$a->equipo->proyecto->codigo} — {$a->equipo->proyecto->nombre}",
            'parado' => $a->equipo->paradaAbierta?->aviso(),
        ])->all();
    }

    /** Avisos del Inicio. */
    public static function avisos(CuentaTrabajador $cuenta): array
    {
        $n = EquipoParada::deCuenta($cuenta)->whereNull('realizado_en')->get()->countBy(fn ($p) => $p->situacion());

        return ['paradas_sin_terminar' => $n['sin_terminar'] ?? 0, 'paradas_por_aceptar' => $n['por_aceptar'] ?? 0, 'paradas_observadas' => $n['observado'] ?? 0];
    }

    /** La hoja, con lo que esta persona de la obra puede hacer. */
    public static function hoja(CuentaEmpleado $cuenta, EquipoParada $p): array
    {
        $p = $p->fresh();
        $llena = $p->realizado_en === null && AprobacionPartes::llena($cuenta, $p->proyecto);

        return $p->hoja() + ['puede' => [
            'llenar' => $llena,
            'borrar' => $llena && $p->digitado_nombre !== null && self::noSePuedeBorrar($p) === null,
            'aceptar_por' => AprobacionPartes::aceptaPor($cuenta, $p),
            'aprobar' => AprobacionPartes::leToca($cuenta, $p),
            'solucionar' => AccesoEquipos::digita($cuenta, $p->proyecto),
        ]];
    }

    // ── Llenar ──

    /** @param  array<string, mixed>  $d  {inicio, fin (si ya volvió), motivos, motivo_detalle} */
    public static function empezar(EquipoAsignacion $a, array $d, ?CuentaEmpleado $controlador = null): EquipoParada
    {
        return DB::transaction(function () use ($a, $d, $controlador) {
            $proyecto = Proyecto::whereKey($a->proyecto_id)->lockForUpdate()->firstOrFail(); // el número, uno por vez
            $equipo = Equipo::whereKey($a->equipo_id)->lockForUpdate()->with(['dato', 'accesorios'])->firstOrFail();
            $a->refresh();
            $p = new EquipoParada;
            $p->empresa_id = $a->empresa_id;
            $p->proyecto_id = $proyecto->id;
            $p->equipo_id = $equipo->id;
            $p->equipo_asignacion_id = $a->id;
            $p->tipo = $equipo->tipo;
            $p->equipo_nombre = PartesEquipos::nombreEquipo($equipo);
            $p->equipo_codigo = $equipo->codigo;
            $p->operador = $a->nombre_completo;
            $p->fecha = ActividadesControl::hoy();
            $p->digitado_nombre = $controlador?->nombreCompleto();
            $errores = [];
            if (! $controlador && ! $a->trabajador->activo) {
                $errores['inicio'] = 'Este equipo ya no está a tu cargo. Recarga la página.';
            }
            self::ponerMotivos($p, $d, $errores);
            self::ponerHoras($p, $d['inicio'] ?? null, $d['fin'] ?? null, $errores);
            self::lanzar($errores);

            $p->numero = (int) EquipoParada::where('proyecto_id', $proyecto->id)->max('numero') + 1;
            $p->save();
            foreach ($equipo->accesorios->values() as $i => $x) {
                $p->accesorios()->create(['orden' => $i + 1, 'descripcion' => $x->descripcion, 'cantidad' => $x->cantidad]);
            }

            return $p;
        });
    }

    /** Guarda la hoja. Con «terminar» (o si ya estaba terminada) debe estar completa. */
    public static function guardar(EquipoParada $parada, array $d, ?CuentaEmpleado $controlador = null): EquipoParada
    {
        return DB::transaction(function () use ($parada, $d, $controlador) {
            Equipo::whereKey($parada->equipo_id)->lockForUpdate()->firstOrFail();
            $p = EquipoParada::whereKey($parada->id)->lockForUpdate()->firstOrFail();
            if ($p->paso > 0) {
                self::lanzar(['parada' => 'Esta hoja ya fue aprobada: no se puede corregir.']);
            }
            if ($controlador && $p->realizado_en) {
                self::lanzar(['parada' => 'El operador ya realizó esta hoja: solo él puede corregirla.']);
            }
            $p->exigirVersion($d['version'] ?? null);
            $completa = ($d['terminar'] ?? false) === true || $p->realizado_en !== null || $p->digitado_en !== null;
            if ($controlador) {
                $p->digitado_nombre = $controlador->nombreCompleto();
            }
            $errores = [];
            self::ponerMotivos($p, $d, $errores);
            self::ponerHoras($p, $d['inicio'] ?? null, $d['fin'] ?? null, $errores);
            $p->comentario = PartesEquipos::texto($d['comentario'] ?? null, 1000, 'comentario', $errores);
            $hay = $p->items()->get()->keyBy('id');
            $items = PartesEquipos::filas($d['items'] ?? null, 'items', $errores, function (array $f, string $campo) use (&$errores, $completa) {
                $r = [
                    'id' => is_numeric($f['id'] ?? null) ? (int) $f['id'] : null,
                    'descripcion' => PartesEquipos::texto($f['descripcion'] ?? null, 200, "$campo.descripcion", $errores, true),
                    'salida' => PartesEquipos::texto($f['salida'] ?? null, 120, "$campo.salida", $errores, true),
                    'entrada' => PartesEquipos::texto($f['entrada'] ?? null, 120, "$campo.entrada", $errores, true),
                ];
                foreach ($completa ? ['descripcion', 'salida', 'entrada'] : ['descripcion'] as $c) {
                    if ($r[$c] === null) {
                        $errores["$campo.$c"] ??= 'Falta.';
                    }
                }

                return $r;
            }, ['descripcion', 'salida', 'entrada']);
            $ids = collect($items)->pluck('id')->filter();
            if ($ids->diff($hay->keys())->isNotEmpty() || $ids->duplicates()->isNotEmpty()) {
                $errores['items'] = 'La lista cambió. Recarga la página.';
            } elseif ($resuelto = $hay->except($ids->all())->firstWhere('solucion', '!=', null)) {
                $errores['items'] = "No puedes quitar «{$resuelto->descripcion}»: el área de equipos ya anotó su solución.";
            }
            $accesorios = $p->accesorios()->get()->keyBy('id');
            $salen = collect(is_array($d['accesorios'] ?? null) ? $d['accesorios'] : []);
            if ($salen->contains(fn ($x) => ! is_array($x) || ! is_numeric($x['id'] ?? null) || ! is_bool($x['sale'] ?? null) || ! $accesorios->has((int) $x['id']))) {
                $errores['accesorios'] = 'La lista no es válida. Recarga la página.';
            }
            if ($completa) {
                if ($p->fin === null) {
                    $errores['fin'] ??= 'Falta cuándo terminó la parada.';
                }
                if ($items === []) {
                    $errores['items'] ??= 'Agrega al menos un ítem: qué tenía el equipo.';
                }
            }
            self::lanzar($errores);

            if ($controlador) {
                $p->digitado_en = $completa ? now() : null;
            } elseif ($completa && $p->realizado_en === null) {
                $p->firmarOperador();
            }
            if ($completa) {
                $p->observado = false;
            }
            $p->version++;
            $p->save();
            $p->items()->whereNotIn('id', $ids)->delete();
            foreach ($items as $i => $f) {
                $datos = ['orden' => $i + 1] + array_diff_key($f, ['id' => 1]);
                $f['id'] ? $hay[$f['id']]->update($datos) : $p->items()->create($datos);
            }
            foreach ($salen as $x) {
                $accesorios[(int) $x['id']]->update(['sale' => $x['sale']]);
            }

            return $p;
        });
    }

    /** Sin terminar: el operador borra la suya; el controlador, solo la que llenó él. */
    public static function borrar(EquipoParada $parada, ?CuentaEmpleado $controlador = null): void
    {
        DB::transaction(function () use ($parada, $controlador) {
            $p = EquipoParada::whereKey($parada->id)->lockForUpdate()->firstOrFail();
            if ($motivo = self::noSePuedeBorrar($p)) {
                self::lanzar(['parada' => $motivo]);
            }
            if ($controlador ? $p->digitado_nombre === null : $p->digitado_en !== null) {
                self::lanzar(['parada' => $controlador ? 'Esta hoja la empezó el operador: solo él puede borrarla.' : 'Esta hoja la llenó el controlador: corrígela o acéptala.']);
            }
            $p->delete();
        });
    }

    private static function noSePuedeBorrar(EquipoParada $p): ?string
    {
        return match (true) {
            $p->realizado_en !== null => 'Esta hoja ya está terminada: no se puede borrar.',
            $p->aprobaciones()->exists() => 'Esta hoja fue devuelta para corregir: no se puede borrar.',
            $p->items()->whereNotNull('solucion')->exists() => 'El área de equipos ya anotó una solución en esta hoja: no se puede borrar.',
            default => null,
        };
    }

    // ── Soluciones ──

    /** @param  mixed  $filas  [{item_id, solucion}]: solo las que cambian */
    public static function solucionar(CuentaEmpleado $quien, EquipoParada $parada, mixed $filas): void
    {
        DB::transaction(function () use ($quien, $parada, $filas) {
            $p = EquipoParada::whereKey($parada->id)->lockForUpdate()->firstOrFail();
            $items = $p->items()->get()->keyBy('id');
            if (! is_array($filas) || $filas === [] || collect($filas)->contains(fn ($f) => ! is_array($f) || ! is_numeric($f['item_id'] ?? null) || ! $items->has((int) $f['item_id']))) {
                self::lanzar(['soluciones' => 'La lista cambió. Recarga la página.']);
            }
            $errores = [];
            foreach ($filas as $f) {
                $i = $items[(int) $f['item_id']];
                $campo = "soluciones.{$i->id}";
                $texto = PartesEquipos::texto($f['solucion'] ?? null, 500, $campo, $errores);
                if ($texto === $i->solucion) {
                    continue;
                }
                if ($p->aprobado_en && $i->solucion !== null) {
                    $errores[$campo] = 'La hoja ya está aprobada: esta solución no se puede cambiar.';
                }
                $i->solucion = $texto;
                $i->solucion_nombre = $texto === null ? null : $quien->nombreCompleto();
                $i->solucion_en = $texto === null ? null : now();
            }
            self::lanzar($errores);
            $items->each->save();
        });
    }

    // ── Ayudas ──

    private static function ponerMotivos(EquipoParada $p, array $d, array &$errores): void
    {
        $motivos = is_array($d['motivos'] ?? null) ? $d['motivos'] : [];
        if ($motivos === [] || collect($motivos)->contains(fn ($m) => ! is_string($m) || ! isset(EquipoParada::MOTIVOS[$m]))) {
            $errores['motivos'] = 'Marca por qué se paró.';

            return;
        }
        foreach (array_keys(EquipoParada::MOTIVOS) as $m) {
            $p->{"motivo_$m"} = in_array($m, $motivos, true);
        }
        $p->motivo_detalle = $p->motivo_otro ? PartesEquipos::texto($d['motivo_detalle'] ?? null, 200, 'motivo_detalle', $errores, true) : null;
        if ($p->motivo_otro && $p->motivo_detalle === null) {
            $errores['motivo_detalle'] = 'Escribe cuál es el otro motivo.';
        }
    }

    /** Revisa inicio y fin: ni futuros, ni fuera de su asignación, ni encima de otra parada del equipo. */
    private static function ponerHoras(EquipoParada $p, mixed $inicio, mixed $fin, array &$errores): void
    {
        $i = self::leerHora($inicio);
        $f = self::leerHora($fin);
        $ahora = CarbonImmutable::now(EstadoPersonal::ZONA);
        $dias = $p->digitado_nombre !== null ? AprobacionPartes::DIAS_CONTROLADOR : 1;
        $minimo = CarbonImmutable::parse($p->fecha->toDateString(), EstadoPersonal::ZONA)->subDays($dias);
        if ($i === null || $i > $ahora) {
            $errores['inicio'] ??= $i ? 'No puede ser una hora futura.' : 'Pon la fecha y la hora en que se paró.';
        } elseif ($i < $minimo && ! ($p->exists && $i->equalTo($p->inicio))) {
            $errores['inicio'] ??= "No puede ser antes del {$minimo->format('d/m/Y')}.";
        }
        if (MasterEquipos::texto($fin) !== null && $f === null) {
            $errores['fin'] = 'Pon la fecha y la hora completas.';
        } elseif ($f && $f > $ahora) {
            $errores['fin'] = 'No puede ser una hora futura.';
        } elseif ($f && $i && $f <= $i) {
            $errores['fin'] = 'Debe ser después del inicio.';
        }
        if (isset($errores['inicio']) || isset($errores['fin'])) {
            return;
        }
        // La madrugada del turno noche es del día en que empezó el turno.
        $a = $p->asignacion;
        $posibles = $a->turno === 'noche' && $i->hour < 12 ? [$i->subDay()->toDateString(), $i->toDateString()] : [$i->toDateString()];
        $dia = collect($posibles)->first(fn ($x) => $x >= $a->desde->toDateString() && ($a->hasta === null || $x <= $a->hasta->toDateString()));
        if ($dia === null) {
            $errores['inicio'] = "Ese día el equipo no estaba a cargo de {$a->nombre_completo}.";

            return;
        }
        $otra = EquipoParada::where('equipo_id', $p->equipo_id)->when($p->exists, fn ($q) => $q->whereKeyNot($p->id))
            ->where(fn ($q) => $q->whereNull('fin')->orWhere('fin', '>', $i->utc()))->when($f, fn ($q) => $q->where('inicio', '<', $f->utc()))->orderBy('inicio')->first();
        if ($otra && $f === null && $otra->inicio >= $i) {
            $errores['fin'] = "Después hay otra parada (n.º {$otra->numero}): pon también cuándo terminó esta.";

            return;
        }
        if ($otra) {
            $errores['inicio'] = $otra->fin
                ? "Se cruza con la parada n.º {$otra->numero}, que terminó el ".date('d/m/Y H:i', strtotime(EquipoParada::hora($otra->fin))).'.'
                : 'Este equipo ya está parado desde el '.date('d/m/Y H:i', strtotime(EquipoParada::hora($otra->inicio))).": hoja n.º {$otra->numero}, de {$otra->operador}.";

            return;
        }
        $p->dia = $dia;
        $p->inicio = $i->utc();
        $p->fin = $f?->utc();
    }

    /** «2026-12-25T06:03» (hora de Lima), o null si no es una fecha y hora que existe. */
    private static function leerHora(mixed $v): ?CarbonImmutable
    {
        $v = str_replace(' ', 'T', (string) MasterEquipos::texto($v));
        $t = date_create_immutable_from_format('!Y-m-d\TH:i', $v, new \DateTimeZone(EstadoPersonal::ZONA)) ?: null;

        return $t?->format('Y-m-d\TH:i') === $v ? CarbonImmutable::instance($t) : null;
    }

    private static function lanzar(array $errores): void
    {
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }
}
