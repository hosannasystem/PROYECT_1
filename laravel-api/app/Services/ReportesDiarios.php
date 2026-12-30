<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuComplemento;
use App\Models\ApuRecurso;
use App\Models\Cronograma;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\EstadoPersonal;
use App\Models\Presupuesto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use App\Models\ReporteDiarioCorreo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Reporte diario» de cada obra, sobre su cronograma vigente.
 *
 * - Producción (del proyecto, o del principal si es un adicional) escribe el
 *   metrado hecho en el día: le salen las partidas programadas en ese periodo y
 *   las atrasadas, y puede agregar otra del presupuesto. No ve montos.
 * - Por cada partida con metrado escribe también las horas reales de cada cargo
 *   y equipo; al lado ve las que da el APU para ese metrado. Puede agregar uno
 *   que el APU no tenga. Las horas de un detalle del APU cuentan contra las de su
 *   original: con ellas, el original puede quedar en blanco (vale 0). Lo mismo con los insumos y herramientas: ver
 *   ConsumoReporteDiario.
 * - Pasar del metrado del presupuesto se permite, con su motivo.
 * - Control de proyecto (o el administrador corporativo) lo aprueba u observa.
 *   Se aprueban en orden de fecha: así el «metrado anterior» de uno aprobado ya
 *   no cambia. Para corregir uno aprobado se observa el último.
 * - Al aprobar, el PDF con las fotos se manda a los correos de la obra que
 *   registró el gerente y las fotos se borran del servidor. Si el correo no
 *   sale, no se aprueba ni se borra nada.
 * - Los días pasados que ya quedaron cerrados se llenan o corrigen con una
 *   regularización abierta por Control de proyecto (RegularizacionReportes).
 * - El residente y el gerente solo ven. Calidad y SSOMA entran para comentar;
 *   las fotos y los comentarios están en PanelReporteDiario.
 */
class ReportesDiarios
{
    private const MAX_METRADO = '99999999';

    /** La mano de obra de una partida: se pueden agregar aunque ningún APU los tenga. */
    private const CARGOS = ['OPERARIO', 'OFICIAL', 'PEON'];

    // ───────────────────────── Quién puede ─────────────────────────

    /** Con qué registro de Producción llena esa cuenta el reporte de esa obra, o null. */
    public static function llena(CuentaEmpleado $cuenta, Proyecto $proyecto): ?Empleado
    {
        return $cuenta->empresa_id !== $proyecto->empresa_id ? null : self::deArea($cuenta, [AccesoTareo::AREA_PRODUCCION])
            ->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->sortBy('digitador')->first();
    }

    /** Si lo llena en alguna obra: su menú dice «Realizar reporte». */
    public static function llenaAlguno(CuentaEmpleado $cuenta): bool
    {
        return self::deArea($cuenta, [AccesoTareo::AREA_PRODUCCION])->isNotEmpty();
    }

    public static function puedeVer(CuentaEmpleado $cuenta, Proyecto $proyecto): bool
    {
        return self::llena($cuenta, $proyecto) !== null || Presupuesto::puedeVer($cuenta, $proyecto)
            || collect(PanelReporteDiario::AREAS)->keys()->contains(fn ($area) => PanelReporteDiario::comenta($cuenta, $proyecto, $area) !== null);
    }

    /** @return Collection<int, Proyecto> */
    public static function proyectos(CuentaEmpleado $cuenta): Collection
    {
        return Presupuesto::proyectosVisibles($cuenta)->concat(AccesoEquipos::proyectosDeAreas($cuenta, self::areas()))->unique('id')->values();
    }

    public static function veAlguno(CuentaEmpleado $cuenta): bool
    {
        return self::deArea($cuenta, self::areas())->isNotEmpty() || Presupuesto::veAlguno($cuenta);
    }

    /** Lo que espera a esa cuenta: los enviados que revisa y los observados que debe corregir. */
    public static function pendientes(CuentaEmpleado $cuenta): int
    {
        return ReporteDiario::where('empresa_id', $cuenta->empresa_id)->whereIn('estado', [ReporteDiario::ENVIADO, ReporteDiario::OBSERVADO])->with('proyecto')->get()
            ->groupBy('proyecto_id')->sum(function (Collection $g) use ($cuenta) {
                $n = $g->countBy('estado');
                $proyecto = $g->first()->proyecto;

                return ($n->has(ReporteDiario::ENVIADO) && Presupuesto::editor($cuenta, $proyecto) ? $n[ReporteDiario::ENVIADO] : 0)
                    + ($n->has(ReporteDiario::OBSERVADO) && self::llena($cuenta, $proyecto) ? $n[ReporteDiario::OBSERVADO] : 0);
            });
    }

    /** @return list<string> las áreas de obra que entran al reporte, además de las que ven el presupuesto */
    private static function areas(): array
    {
        return [AccesoTareo::AREA_PRODUCCION, ...array_values(PanelReporteDiario::AREAS)];
    }

    /**
     * Los registros de esa cuenta en esas áreas de obra.
     *
     * @param  list<string>  $areas
     * @return Collection<int, Empleado>
     */
    public static function deArea(CuentaEmpleado $cuenta, array $areas): Collection
    {
        return $cuenta->empleadosActivos()->whereNotNull('proyecto_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', 'proyecto')->whereIn('nombre', $areas))->orderBy('id')->get();
    }

    // ───────────────────────── Ver ─────────────────────────

    public static function hoy(): string
    {
        return CarbonImmutable::now(EstadoPersonal::ZONA)->toDateString();
    }

    /**
     * Los días de un mes, del más nuevo al más viejo: los de trabajo y los que tienen reporte.
     *
     * @return array{inicio: ?string, dias: list<array<string, mixed>>}
     */
    public static function mes(Proyecto $proyecto, string $mes): array
    {
        $cronograma = Cronograma::vigente($proyecto);
        $reportes = ReporteDiario::where('proyecto_id', $proyecto->id)->get()->keyBy(fn ($r) => $r->fecha->toDateString());
        $inicio = $cronograma?->periodos()->min('desde');
        if ($inicio === null) {
            return ['inicio' => null, 'dias' => []];
        }
        $inicio = substr((string) $inicio, 0, 10);
        $abierta = RegularizacionReportes::activa($proyecto);
        $partidas = DB::table('reporte_diario_partidas')->whereIn('reporte_diario_id', $reportes->pluck('id'))->groupBy('reporte_diario_id')->selectRaw('reporte_diario_id, COUNT(*) n')->pluck('n', 'reporte_diario_id');
        $fechas = [];
        for ($d = CarbonImmutable::parse("$mes-01"), $fin = min($d->endOfMonth()->toDateString(), self::hoy()); $d->toDateString() <= $fin; $d = $d->addDay()) {
            if ($d->toDateString() >= $inicio || $reportes->has($d->toDateString())) {
                $fechas[] = $d->toDateString();
            }
        }
        $trabajo = $fechas ? Cronograma::diasDeTrabajo($proyecto->empresa_id, array_map(fn ($f) => ['desde' => $f, 'hasta' => $f], $fechas), $cronograma->dias_laborables) : [];
        $dias = [];
        foreach ($fechas as $i => $f) {
            $r = $reportes->get($f);
            $regulariza = (bool) $abierta?->incluye($f);
            if ($r || $trabajo[$i] || $regulariza) {
                $dias[] = ['fecha' => $f, 'regulariza' => $regulariza, 'se_trabaja' => $trabajo[$i] === 1, 'estado' => $r?->estado, 'partidas' => (int) ($r ? $partidas[$r->id] ?? 0 : 0),
                    'llenado_nombre' => $r?->enviado_nombre ?? $r?->llenado_nombre, 'revisado_nombre' => $r?->revisado_nombre];
            }
        }

        return ['inicio' => $inicio, 'dias' => array_reverse($dias)];
    }

    /**
     * El reporte de un día. Las partidas vienen todas: «tipo» dice cuáles tocan
     * (programada en el periodo, atrasada de uno anterior) y «hoy», lo escrito.
     */
    public static function dia(Proyecto $proyecto, string $fecha, ?CuentaEmpleado $cuenta = null): array
    {
        $cronograma = self::cronograma($proyecto, $fecha);
        $reporte = ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', $fecha)->first();
        $hoy = $reporte ? DB::table('reporte_diario_partidas')->where('reporte_diario_id', $reporte->id)->get()->keyBy('presupuesto_partida_id') : collect();
        $horas = $reporte ? DB::table('reporte_diario_horas')->where('reporte_diario_id', $reporte->id)->orderBy('orden')->get()->groupBy('presupuesto_partida_id') : collect();
        $consumo = $reporte ? DB::table('reporte_diario_insumos')->where('reporte_diario_id', $reporte->id)->orderBy('orden')->get()->groupBy('presupuesto_partida_id') : collect();
        $personal = PersonalReporteDiario::guardado($reporte);
        $antes = self::anterior($proyecto, $fecha);
        $diasAntes = self::diasAntes($proyecto, $fecha);
        $regulariza = RegularizacionReportes::incluye($proyecto, $fecha);
        $despues = $regulariza ? self::posterior($proyecto, $fecha) : collect();
        $periodos = $cronograma->periodos->map(fn ($p) => ['desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString()])->all();
        $actual = collect($periodos)->search(fn ($p) => $p['desde'] <= $fecha && $fecha <= $p['hasta']);
        $pasados = collect($periodos)->filter(fn ($p) => $p['hasta'] < $fecha)->count();
        $programado = $cronograma->programado();
        $dias = $actual === false ? 0 : Cronograma::diasDeTrabajo($proyecto->empresa_id, [$periodos[$actual]], $cronograma->dias_laborables)[0];
        $grupo = null;
        $partidas = [];
        $todas = Cronograma::presupuesto($proyecto)->partidas()->with('apu.recursos')->orderBy('orden')->get();
        $insumos = ConsumoReporteDiario::insumos($proyecto, $todas, $reporte);
        $partes = HorasActividades::delDia($proyecto, $fecha);
        foreach ($todas as $p) {
            if ($p->nivel === 1) {
                $grupo = "{$p->item}. {$p->descripcion}";
            }
            if ($p->es_titulo || $p->metrado === null) {
                continue;
            }
            $suyo = $programado[$p->id] ?? collect();
            $enPeriodo = $actual === false ? '0' : (string) ($suyo[$actual]['metrado'] ?? '0');
            $previo = $suyo->filter(fn ($x, $i) => $i < $pasados)->reduce(fn ($t, $x) => bcadd($t, $x['metrado'], 4), '0');
            $hecho = $antes[$p->id] ?? '0.0000';
            $partidas[] = [
                'id' => $p->id, 'grupo' => $grupo, 'item' => $p->item, 'descripcion' => $p->descripcion, 'unidad' => $p->unidad, 'metrado' => $p->metrado,
                'tipo' => match (true) {
                    bccomp($enPeriodo, '0', 4) > 0 => 'programada', bccomp($previo, $hecho, 4) > 0 => 'atrasada', default => null,
                },
                'programado' => bcadd($enPeriodo, '0', 4), 'meta' => $dias ? bcdiv($enPeriodo, (string) $dias, 4) : null,
                'anterior' => $hecho, 'dias_antes' => $diasAntes[$p->id] ?? [], 'posterior' => $despues[$p->id] ?? '0.0000', // solo al regularizar
                'hoy' => $hoy[$p->id]->metrado ?? null, 'motivo' => $hoy[$p->id]->motivo ?? null,
                'recursos' => self::recursos($p)->values(),
                'partes_equipos' => $partes[$p->item] ?? [], // lo que dicen los partes diarios de los equipos
                'horas' => ($horas[$p->id] ?? collect())->map(fn ($h) => ['clave' => $h->clave, 'tipo' => $h->tipo, 'descripcion' => $h->descripcion, 'unidad' => $h->unidad, 'apu' => $h->horas_apu, 'reales' => $h->horas,
                    'cuadrilla' => $h->cuadrilla_apu, 'cuadrilla_real' => $h->cuadrilla_real, 'motivo_refuerzo' => $h->motivo_refuerzo])->values(),
                'personal' => ($personal[$p->id] ?? collect())->map(fn ($x) => ['clave' => $x->clave, 'trabajador_id' => $x->trabajador_id, 'nombre' => $x->nombre, 'horas' => $x->horas])->values(),
                'insumos_partida' => $insumos[$p->id]->values(),
            ] + ConsumoReporteDiario::vista($consumo[$p->id] ?? collect());
        }

        return [
            'fecha' => $fecha,
            'se_trabaja' => Cronograma::diasDeTrabajo($proyecto->empresa_id, [['desde' => $fecha, 'hasta' => $fecha]], $cronograma->dias_laborables)[0] === 1,
            'periodo' => $actual === false ? null : $periodos[$actual] + ['numero' => $actual + 1, 'dias' => $dias],
            'reporte' => $reporte ? $reporte->only(['id', 'estado', 'cambios', 'llenado_nombre', 'enviado_nombre', 'revisado_nombre', 'observacion', 'correos'])
                + ['enviado_en' => $reporte->enviado_en?->toIso8601String(), 'revisado_en' => $reporte->revisado_en?->toIso8601String(), 'correo_en' => $reporte->correo_en?->toIso8601String()] : null,
            // Hay uno posterior ya aprobado: este día quedó cerrado.
            'cerrado' => ($valorizado = CierreValorizacion::avisoDia($proyecto, $fecha)) !== null || (! $regulariza && self::aprobadoDespues($proyecto, $fecha)),
            'regulariza' => $regulariza, // se puede llenar o corregir aunque haya aprobados después
            'valorizado' => $valorizado, // o es de una valorización cerrada
            'partidas' => $partidas,
            'fotos' => PanelReporteDiario::fotos($reporte),
            'max_fotos' => PanelReporteDiario::MAX_FOTOS,
            'comentarios' => PanelReporteDiario::comentarios($proyecto, $fecha, $cuenta),
            'otros_recursos' => self::otrosRecursos($todas)->values(),
            'personal' => PersonalReporteDiario::lista($proyecto, $fecha, $reporte)->values(),
        ];
    }

    // ───────────────────────── Llenar ─────────────────────────

    /**
     * Guarda el día tal como viene (lo que no viene, se quita) y, con $enviar, lo manda a revisión.
     *
     * @param  int  $cambios  el que tenía en pantalla; 0 si todavía no había reporte
     */
    public static function guardar(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios, array $filas, bool $enviar): void
    {
        if ($enviar && $quien->digitador) {
            throw ValidationException::withMessages(['reporte' => 'Como digitador puedes guardar; lo envía tu jefe de Producción.']);
        }
        self::conAbierto($quien, $proyecto, $fecha, $cambios, function (ReporteDiario $r) use ($quien, $proyecto, $fecha, $filas, $enviar) {
            $limpias = self::revisarFilas($proyecto, $fecha, $filas, $enviar, $r);
            $horas = collect($limpias)->flatMap(fn ($f) => $f['horas']);
            $insumos = collect($limpias)->flatMap(fn ($f) => $f['insumos']);
            $personal = collect($limpias)->flatMap(fn ($f) => $f['personal']);
            $limpias = array_map(fn ($f) => Arr::except($f, ['horas', 'personal', 'insumos']), $limpias);
            if ($enviar) {
                PanelReporteDiario::exigirTitulos($r);
                $r->forceFill(['estado' => ReporteDiario::ENVIADO, 'enviado_por' => $quien->id, 'enviado_nombre' => mb_strtoupper($quien->nombre_completo), 'enviado_en' => now(),
                    'revisado_por' => null, 'revisado_nombre' => null, 'revisado_en' => null, 'observacion' => null])->save();
            }
            DB::table('reporte_diario_partidas')->where('reporte_diario_id', $r->id)->delete();
            foreach (collect($limpias)->map(fn ($f) => $f + ['reporte_diario_id' => $r->id])->chunk(1000) as $grupo) {
                DB::table('reporte_diario_partidas')->insert($grupo->values()->all());
            }
            foreach ($horas->map(fn ($h) => $h + ['reporte_diario_id' => $r->id])->chunk(1000) as $grupo) {
                DB::table('reporte_diario_horas')->insert($grupo->values()->all());
            }
            foreach ($personal->map(fn ($x) => $x + ['reporte_diario_id' => $r->id])->chunk(1000) as $grupo) {
                DB::table('reporte_diario_personal')->insert($grupo->values()->all());
            }
            foreach ($insumos->map(fn ($x) => $x + ['reporte_diario_id' => $r->id])->chunk(1000) as $grupo) {
                DB::table('reporte_diario_insumos')->insert($grupo->values()->all());
            }
        });
    }

    /**
     * Producción cambia algo del día: exige que esté abierto, empieza el
     * borrador si no lo había y anota quién y que cambió.
     *
     * @param  callable(ReporteDiario): void  $hacer
     */
    public static function conAbierto(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios, callable $hacer): void
    {
        self::conReporte($proyecto, $fecha, $cambios, function (?ReporteDiario $r) use ($quien, $proyecto, $fecha, $hacer) {
            self::cronograma($proyecto, $fecha);
            if ($r && ! $r->estaAbierto()) {
                throw ValidationException::withMessages(['reporte' => $r->estado === ReporteDiario::APROBADO ? 'Este reporte ya está aprobado.' : 'Este reporte ya se envió: lo está revisando Control de proyecto.']);
            }
            if (self::aprobadoDespues($proyecto, $fecha) && ! RegularizacionReportes::incluye($proyecto, $fecha)) {
                throw ValidationException::withMessages(['reporte' => 'Ya hay un reporte aprobado de un día posterior: este día quedó cerrado. Para llenarlo, Control de proyecto debe abrir una regularización.']);
            }
            $r ??= (new ReporteDiario)->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'fecha' => $fecha, 'estado' => ReporteDiario::BORRADOR, 'cambios' => 0]);
            $r->forceFill(['llenado_por' => $quien->id, 'llenado_nombre' => mb_strtoupper($quien->nombre_completo), 'cambios' => $r->cambios + 1])->save();
            $hacer($r);
        });
    }

    /** Borra un día que todavía no se envió, con sus fotos. Los comentarios de las áreas quedan. */
    public static function eliminar(Proyecto $proyecto, string $fecha, int $cambios): void
    {
        $fotos = [];
        self::conReporte($proyecto, $fecha, $cambios, function (?ReporteDiario $r) use (&$fotos) {
            abort_unless($r, 404, 'Ese día no tiene reporte.');
            if ($r->estado !== ReporteDiario::BORRADOR) {
                throw ValidationException::withMessages(['reporte' => 'Solo se elimina un borrador que todavía no se envió.']);
            }
            $fotos = PanelReporteDiario::archivos($r);
            $r->delete();
        });
        PanelReporteDiario::borrarArchivos($fotos);
    }

    // ───────────────────────── Revisar ─────────────────────────

    public static function aprobar(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios): void
    {
        $enviadas = [];
        self::conReporte($proyecto, $fecha, $cambios, function (?ReporteDiario $r) use ($quien, $proyecto, $fecha, &$enviadas) {
            self::exigirEstado($r, [ReporteDiario::ENVIADO]);
            // Lo que se está regularizando no detiene los demás días.
            $abierta = RegularizacionReportes::activa($proyecto);
            $antes = ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', '<', $fecha)->where('estado', '<>', ReporteDiario::APROBADO)
                ->when($abierta && ! $abierta->incluye($fecha), fn ($q) => $q->whereNotBetween('fecha', [$abierta->desde->toDateString(), $abierta->hasta->toDateString()]))->orderBy('fecha')->first();
            if ($antes) {
                throw ValidationException::withMessages(['reporte' => "Se aprueban en orden: primero falta el del {$antes->fecha->format('d/m/Y')}."]);
            }
            // Un día anterior pudo cambiar después de enviar este.
            $filas = DB::table('reporte_diario_partidas')->where('reporte_diario_id', $r->id)->get()->map(fn ($f) => ['partida_id' => $f->presupuesto_partida_id, 'metrado' => $f->metrado, 'motivo' => $f->motivo])->all();
            try {
                self::revisarFilas($proyecto, $fecha, $filas, true);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['reporte' => collect($e->errors())->flatten()->first().' Obsérvalo para que Producción lo complete.']);
            }
            $r->forceFill(['estado' => ReporteDiario::APROBADO, 'revisado_por' => $quien->id, 'revisado_nombre' => mb_strtoupper($quien->nombre_completo), 'revisado_en' => now(), 'cambios' => $r->cambios + 1])->save();
            $enviadas = self::mandar($proyecto, $r);
        });
        PanelReporteDiario::borrarArchivos($enviadas); // ya viajaron en el correo
    }

    /**
     * Manda el PDF a los correos de la obra y deja las fotos solo con su
     * título. Sin correos registrados solo pasa un reporte sin fotos.
     *
     * @return list<string> los archivos de las fotos, por borrar
     */
    private static function mandar(Proyecto $proyecto, ReporteDiario $r): array
    {
        $fotos = PanelReporteDiario::archivos($r);
        if (PanelReporteDiario::faltaArchivo($fotos)) {
            throw ValidationException::withMessages(['reporte' => 'No se encuentra el archivo de una foto. Obsérvalo para que Producción la suba otra vez.']);
        }
        $correos = ReporteDiarioCorreo::de($proyecto);
        if (! $correos) {
            if ($fotos) {
                throw ValidationException::withMessages(['correo' => 'El gerente aún no registró los correos de esta obra (en «Reporte diario», botón «Correos»): sin ellos las fotos se perderían.']);
            }

            return [];
        }
        $corregido = $r->correo_en !== null;
        $r->forceFill(['correos' => implode(', ', $correos), 'correo_en' => now()])->save();
        $motivo = app(CorreoEmpresa::class)->enviarReporteDiario($proyecto, $r, $correos, ReporteDiarioDocumento::pdf($proyecto, $r->fecha->toDateString()), count($fotos), $corregido);
        if ($motivo !== null) {
            throw ValidationException::withMessages(['correo' => "No se aprobó porque no salió el correo: $motivo"]);
        }
        PanelReporteDiario::soloTitulos($r);

        return $fotos;
    }

    /** Lo devuelve a Producción con lo que debe corregir. También el último aprobado. */
    public static function observar(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios, ?string $observacion): void
    {
        $observacion = trim((string) $observacion);
        if ($observacion === '') {
            throw ValidationException::withMessages(['observacion' => 'Escribe qué debe corregir Producción.']);
        }
        self::conReporte($proyecto, $fecha, $cambios, function (?ReporteDiario $r) use ($quien, $proyecto, $fecha, $observacion) {
            self::exigirEstado($r, [ReporteDiario::ENVIADO, ReporteDiario::APROBADO]);
            if (self::aprobadoDespues($proyecto, $fecha) && ! RegularizacionReportes::incluye($proyecto, $fecha)) {
                throw ValidationException::withMessages(['reporte' => 'Ya hay un reporte aprobado de un día posterior: primero observa ese, o abre una regularización para corregir este.']);
            }
            PanelReporteDiario::quitarEnviadas($r);
            $r->forceFill(['estado' => ReporteDiario::OBSERVADO, 'observacion' => $observacion, 'revisado_por' => $quien->id, 'revisado_nombre' => mb_strtoupper($quien->nombre_completo), 'revisado_en' => now(), 'cambios' => $r->cambios + 1])->save();
        });
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /** El cronograma que vale, si ese día se puede reportar. */
    public static function cronograma(Proyecto $proyecto, string $fecha): Cronograma
    {
        $c = Cronograma::vigente($proyecto);
        if (! $c) {
            throw ValidationException::withMessages(['reporte' => 'Esta obra todavía no tiene un cronograma conforme.']);
        }
        if ($fecha > self::hoy()) {
            throw ValidationException::withMessages(['fecha' => 'Ese día todavía no llega.']);
        }
        $inicio = $c->periodos->first()->desde;
        // Al reprogramar pudo cambiar el inicio: lo ya reportado se sigue viendo.
        if ($fecha < $inicio->toDateString() && ! ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', $fecha)->exists()) {
            throw ValidationException::withMessages(['fecha' => "La obra empieza el {$inicio->format('d/m/Y')} según su cronograma."]);
        }

        return $c;
    }

    /** Lo hecho antes de ese día: id de la partida => metrado. */
    private static function anterior(Proyecto $proyecto, string $fecha): Collection
    {
        return DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->whereDate('r.fecha', '<', $fecha)->groupBy('x.presupuesto_partida_id')
            ->selectRaw('x.presupuesto_partida_id id, SUM(x.metrado) t')->pluck('t', 'id');
    }

    /** Lo reportado después de ese día: id de la partida => metrado. */
    private static function posterior(Proyecto $proyecto, string $fecha): Collection
    {
        return DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->whereDate('r.fecha', '>', $fecha)->groupBy('x.presupuesto_partida_id')
            ->selectRaw('x.presupuesto_partida_id id, SUM(x.metrado) t')->pluck('t', 'id');
    }

    /** En qué días se hizo, lo último primero: id de la partida => [{ fecha, metrado }]. Suman lo de anterior(). */
    private static function diasAntes(Proyecto $proyecto, string $fecha): Collection
    {
        return DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->whereDate('r.fecha', '<', $fecha)->orderByDesc('r.fecha')
            ->get(['x.presupuesto_partida_id as id', DB::raw('r.fecha::date::text AS fecha'), 'x.metrado'])
            ->groupBy('id')->map(fn (Collection $g) => $g->map(fn ($x) => ['fecha' => $x->fecha, 'metrado' => $x->metrado])->all());
    }

    private static function aprobadoDespues(Proyecto $proyecto, string $fecha): bool
    {
        return ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', '>', $fecha)->where('estado', ReporteDiario::APROBADO)->exists();
    }

    /** Uno a la vez por obra, y solo si nadie lo cambió mientras lo tenía abierto. */
    private static function conReporte(Proyecto $proyecto, string $fecha, int $cambios, callable $hacer): void
    {
        DB::transaction(function () use ($proyecto, $fecha, $cambios, $hacer) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $r = ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', $fecha)->first();
            if (($r?->cambios ?? 0) !== $cambios) {
                throw ValidationException::withMessages(['reporte' => 'Otra persona cambió este reporte mientras lo tenías abierto. Vuelve a cargar la página.']);
            }
            if ($aviso = CierreValorizacion::avisoDia($proyecto, $fecha)) {
                throw ValidationException::withMessages(['reporte' => $aviso]);
            }
            $hacer($r);
        });
    }

    private static function exigirEstado(?ReporteDiario $r, array $estados): void
    {
        abort_unless($r, 404, 'Ese día no tiene reporte.');
        if (! in_array($r->estado, $estados, true)) {
            throw ValidationException::withMessages(['reporte' => 'Producción todavía no envía este reporte.']);
        }
    }

    /** Los cargos y equipos del APU que se miden en horas, sin precio: primero la mano de obra; los detalles, debajo de su original (`detalle_de`, su clave) y en su unidad. @return Collection<string, array<string, mixed>> por clave */
    private static function recursos(PresupuestoPartida $p): Collection
    {
        $recursos = ($p->apu?->recursos ?? collect())->filter(fn (ApuRecurso $r) => ! $r->detalle && in_array($r->tipo, ['mano_obra', 'equipo'], true) && Apu::enHoras($r->unidad))
            ->sortBy(fn (ApuRecurso $r) => $r->tipo === 'mano_obra' ? 0 : 1)->groupBy(fn (ApuRecurso $r) => PedidoPorPartida::claveRecurso($r))
            ->map(fn (Collection $rs, string $clave) => ['clave' => $clave, 'tipo' => $rs[0]->tipo, 'descripcion' => $rs[0]->descripcion, 'unidad' => $rs[0]->unidad,
                'cuadrilla' => $rs->whereNotNull('cuadrilla')->isEmpty() ? null : $rs->reduce(fn ($s, $r) => bcadd($s, $r->cuadrilla ?? '0', 4), '0'),
                'cantidad' => $rs->reduce(fn ($s, $r) => bcadd($s, $r->cantidad, 8), '0'), 'detalle' => false, 'detalle_de' => null]); // horas por unidad de metrado
        $detalles = PedidoPorPartida::detalles($p)->filter(fn (array $d) => in_array($d['tipo'], ['mano_obra', 'equipo'], true) && ($d['de'] === null ? Apu::enHoras($d['unidad']) : $recursos->has($d['de'])))
            ->map(fn (array $d, string $clave) => ['clave' => $clave, 'tipo' => $d['tipo'], 'descripcion' => $d['descripcion'], 'unidad' => $d['original']?->unidad ?? $d['unidad'],
                'cuadrilla' => null, 'cantidad' => '0', 'detalle' => true, 'detalle_de' => $d['de']]);

        return $recursos->flatMap(fn (array $r, string $clave) => [$clave => $r] + $detalles->where('detalle_de', $clave)->all())->union($detalles->whereNull('detalle_de'));
    }

    /** Lo que se puede agregar a una partida que no lo tiene: los cargos de siempre y todo lo de los demás APUs. */
    private static function otrosRecursos(Collection $partidas): Collection
    {
        return collect(self::CARGOS)->mapWithKeys(fn ($c) => [$k = 'mano_obra|'.ApuComplemento::clave($c, 'HH') => ['clave' => $k, 'tipo' => 'mano_obra', 'descripcion' => $c, 'unidad' => 'HH']])
            ->union($partidas->flatMap(fn ($p) => self::recursos($p)->where('detalle', false))->map(fn ($r) => Arr::except($r, ['cantidad', 'cuadrilla', 'detalle', 'detalle_de']))->sortBy([['tipo', 'desc'], ['descripcion', 'asc']])->keyBy('clave'));
    }

    /** Cuántas personas trabajaron de más que en la cuadrilla del APU (0,5 de una persona cuenta como una); null si no se sabe. */
    public static function refuerzo(int|string|null $real, ?string $apu): ?int
    {
        return $real === null || $apu === null ? null : max(0, (int) $real - (int) ceil((float) $apu));
    }

    /** Las horas reales de una partida, con su cuadrilla real (opcional). @return array{0: list<array<string, mixed>>, 1: ?string} las filas y el error */
    private static function revisarHoras(PresupuestoPartida $p, string $metrado, mixed $horas, Collection $otros, bool $enviar): array
    {
        $delApu = self::recursos($p);
        $filas = [];
        foreach (is_array($horas) ? $horas : [] as $h) {
            $clave = is_array($h) && is_string($h['clave'] ?? null) ? $h['clave'] : '';
            $n = is_array($h) && is_scalar($h['horas'] ?? null) ? trim((string) $h['horas']) : '';
            $r = $delApu[$clave] ?? $otros[$clave] ?? null;
            $cuadrilla = is_array($h) && is_scalar($h['cuadrilla'] ?? null) ? trim((string) $h['cuadrilla']) : '';
            $cuadrilla = ($r['tipo'] ?? null) !== 'mano_obra' || $cuadrilla === '0' ? '' : $cuadrilla;
            if ($n === '' && $cuadrilla === '') {
                continue;
            }
            if (! $r || isset($filas[$clave])) {
                return [[], 'hay un cargo o equipo que ya no está en los APUs. Vuelve a cargar la página.'];
            }
            if ($n !== '' && ! preg_match('/^\d{1,5}(\.\d{1,2})?$/', $n)) {
                return [[], "las horas de {$r['descripcion']} deben ser un número, con 2 decimales como máximo."];
            }
            $motivo = is_array($h) && is_scalar($h['motivo'] ?? null) ? trim((string) $h['motivo']) : '';
            if ($cuadrilla !== '' && ! preg_match('/^[1-9]\d{0,2}$/D', $cuadrilla)) {
                return [[], "la cuadrilla real de {$r['descripcion']} es cuántas personas trabajaron: un número entero, hasta 999."];
            }
            if ($cuadrilla !== '' && (float) $n <= 0) {
                return [[], "{$r['descripcion']} tiene cuadrilla real: escribe también sus horas."];
            }
            if (mb_strlen($motivo) > 200) {
                return [[], "el motivo del refuerzo de {$r['descripcion']} puede tener hasta 200 letras."];
            }
            $filas[$clave] = ['horas' => $n, 'cuadrilla_real' => $cuadrilla === '' ? null : (int) $cuadrilla, 'motivo' => $motivo];
        }
        // Lo que hizo un detalle cuenta contra su original: si este quedó en blanco, no trabajó.
        if ($enviar) {
            foreach ($delApu->only(array_keys($filas))->pluck('detalle_de')->filter() as $de) {
                $filas[$de] ??= ['horas' => '0', 'cuadrilla_real' => null, 'motivo' => ''];
            }
        }
        $faltan = $delApu->reject(fn ($r, $clave) => $r['detalle'] || isset($filas[$clave]))->pluck('descripcion');
        if ($enviar && $faltan->isNotEmpty()) {
            return [[], "faltan las horas reales de {$faltan->implode(', ')}. Si no trabajó, escribe 0."];
        }

        // La cuadrilla del APU de un detalle es lo que queda de la de su original; si no se sabe cuántos fueron en él, tampoco se sabe.
        $quedan = [];
        $cuadrillaApu = function (string $clave) use ($delApu, $filas, &$quedan): ?string {
            $r = $delApu[$clave] ?? null;
            if (! ($r['detalle'] ?? false)) {
                return $r ? $r['cuadrilla'] : '0';
            }
            if ($r['detalle_de'] === null || ($apu = $delApu[$r['detalle_de']]['cuadrilla']) === null) {
                return null;
            }
            $f = $filas[$r['detalle_de']] ?? null;
            $enOriginal = $f['cuadrilla_real'] ?? ((float) ($f['horas'] ?? 0) > 0 ? null : 0);
            if ($enOriginal === null) {
                return null;
            }
            $queda = $quedan[$r['detalle_de']] ??= bccomp($q = bcsub($apu, (string) $enOriginal, 4), '0', 4) > 0 ? $q : '0';
            $despues = bcsub($queda, (string) ($filas[$clave]['cuadrilla_real'] ?? 0), 4);
            $quedan[$r['detalle_de']] = bccomp($despues, '0', 4) > 0 ? $despues : '0';

            return $queda;
        };

        return [$delApu->union($otros)->intersectByKeys($filas)->map(fn ($r, $clave) => [
            'presupuesto_partida_id' => $p->id, 'clave' => $clave, 'tipo' => $r['tipo'], 'descripcion' => $r['descripcion'], 'unidad' => $r['unidad'],
            'horas_apu' => Apu::redondear(bcmul($delApu[$clave]['cantidad'] ?? '0', $metrado, 12), 2), 'horas' => $filas[$clave]['horas'],
            'cuadrilla_apu' => $c = $cuadrillaApu($clave), 'cuadrilla_real' => $real = $filas[$clave]['cuadrilla_real'],
            'motivo_refuerzo' => self::refuerzo($real, $c) && $filas[$clave]['motivo'] !== '' ? $filas[$clave]['motivo'] : null,
        ])->values()->map(fn ($r, $i) => $r + ['orden' => $i + 1])->all(), null];
    }

    /**
     * Las filas con metrado, limpias. El motivo solo queda si pasa del
     * presupuesto; se exige al enviar, igual que las horas reales y los insumos
     * (con $llenando, el reporte que se guarda). Al regularizar, estas dos son
     * opcionales y el exceso cuenta lo de días posteriores. Errores: «filas.{i}.metrado|motivo|horas|insumos».
     *
     * @return list<array{presupuesto_partida_id: int, metrado: string, motivo: ?string, horas: list<array<string, mixed>>, personal: list<array<string, mixed>>, insumos: list<array<string, mixed>>}>
     */
    private static function revisarFilas(Proyecto $proyecto, string $fecha, array $filas, bool $enviar, ?ReporteDiario $llenando = null): array
    {
        $partidas = Cronograma::presupuesto($proyecto)->partidas()->where('es_titulo', false)->whereNotNull('metrado')->with('apu.recursos')->orderBy('orden')->get()->keyBy('id');
        $otros = $llenando ? self::otrosRecursos($partidas) : collect();
        $gente = $llenando ? PersonalReporteDiario::lista($proyecto, $fecha, $llenando) : collect();
        $insumos = $llenando ? ConsumoReporteDiario::insumos($proyecto, $partidas, $llenando) : collect();
        $antes = self::anterior($proyecto, $fecha);
        $regulariza = RegularizacionReportes::incluye($proyecto, $fecha);
        $despues = $regulariza ? self::posterior($proyecto, $fecha) : collect();
        [$errores, $limpias] = [[], []];
        foreach ($filas as $i => $f) {
            $m = trim((string) ($f['metrado'] ?? ''));
            if ($m === '' || (is_numeric($m) && (float) $m === 0.0)) {
                continue;
            }
            $p = $partidas->get((int) ($f['partida_id'] ?? 0));
            if (! $p) {
                $errores["filas.$i.partida_id"] = 'Esa partida no es del presupuesto de esta obra. Vuelve a cargar la página.';

                continue;
            }
            if (isset($limpias[$p->id])) {
                $errores["filas.$i.partida_id"] = "{$p->item}: está repetida.";

                continue;
            }
            if (! preg_match('/^\d{1,9}(\.\d{1,4})?$/', $m) || bccomp($m, self::MAX_METRADO, 4) > 0) {
                $errores["filas.$i.metrado"] = "{$p->item}: el metrado debe ser un número mayor que cero, con 4 decimales como máximo.";

                continue;
            }
            $motivo = trim((string) preg_replace('/\s+/u', ' ', (string) ($f['motivo'] ?? '')));
            if (mb_strlen($motivo) > 500) {
                $errores["filas.$i.motivo"] = "{$p->item}: el motivo es muy largo (máximo 500 letras).";
            }
            $pasa = bccomp(bcadd(bcadd($antes[$p->id] ?? '0', $despues[$p->id] ?? '0', 4), $m, 4), $p->metrado, 4) > 0;
            if ($pasa && $enviar && $motivo === '') {
                $errores["filas.$i.motivo"] = "{$p->item}: pasa del metrado del presupuesto".(bccomp($despues[$p->id] ?? '0', '0', 4) > 0 ? ' con lo ya reportado en días posteriores' : '').', escribe el motivo.';
            }
            $limpias[$p->id] = ['presupuesto_partida_id' => $p->id, 'metrado' => $m, 'motivo' => $pasa && $motivo !== '' ? $motivo : null, 'horas' => [], 'personal' => [], 'insumos' => []];
            if ($llenando) {
                // Con nombres, las horas del cargo son la suma de las suyas y su cuadrilla real, cuántos son.
                [$limpias[$p->id]['personal'], $suma, $error] = PersonalReporteDiario::revisar($p->id, $f['personal'] ?? [], self::recursos($p)->union($otros), $gente);
                if ($error === null) {
                    [$conNombres, $horas] = collect(is_array($f['horas'] ?? null) ? $f['horas'] : [])->partition(fn ($h) => is_array($h) && is_string($h['clave'] ?? null) && isset($suma[$h['clave']]));
                    $cuantos = collect($limpias[$p->id]['personal'])->countBy('clave');
                    $horas = $horas->concat(collect($suma)->map(fn ($n, $clave) => ['clave' => $clave, 'horas' => $n, 'cuadrilla' => $cuantos[$clave], 'motivo' => $conNombres->firstWhere('clave', $clave)['motivo'] ?? null])->values())->all();
                    [$limpias[$p->id]['horas'], $error] = self::revisarHoras($p, $m, $horas, $otros, $enviar && ! $regulariza);
                }
                if ($error !== null) {
                    $errores["filas.$i.horas"] = "{$p->item}: $error";
                }
                [$limpias[$p->id]['insumos'], $error] = ConsumoReporteDiario::revisar($p, $m, $f['insumos'] ?? [], $f['herramientas'] ?? [], $insumos[$p->id], $enviar, ! $regulariza);
                if ($error !== null) {
                    $errores["filas.$i.insumos"] = "{$p->item}: $error";
                }
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        if ($enviar && ! $limpias) {
            throw ValidationException::withMessages(['reporte' => 'Escribe el metrado de al menos una partida antes de enviar.']);
        }

        return array_values($limpias);
    }
}
