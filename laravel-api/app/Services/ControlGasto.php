<?php

namespace App\Services;

use App\Models\Apu;
use App\Models\ApuComplemento;
use App\Models\ApuRecurso;
use App\Models\Area;
use App\Models\Empleado;
use App\Models\EnvioAlmacenItem;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\PresupuestoPartida;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use App\Models\RequerimientoItemReparto;
use App\Models\TipoCambio;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Control del gasto» del costo directo y los gastos generales de una obra: lo presupuestado en los
 * APUs contra lo que dicen las órdenes, por partida y por insumo.
 * - Los materiales se comparan por insumo; los subcontratos, los equipos alquilados y las
 *   herramientas, por monto. La mano de obra y los equipos propios, por sus horas en toda la
 *   obra (HorasApu): el tareo no dice de qué partida son. Cada partida lleva las de sus
 *   reportes diarios aprobados, que no se suman a las de la obra: son las mismas.
 * - La hora de mano de obra cuesta lo que se pagó: en las quincenas con planilla, el costo real por hora
 *   de su cargo (PlanillaHoras) reemplaza al precio del APU; en las demás, ese precio la estima. Lo pagado
 *   que no llega a una partida queda en el total de la obra.
 * - Los gastos generales llevan además lo pagado en las planillas mensuales (PersonalGastoGeneral), cada
 *   persona en su línea; lo de quien no tiene línea va aparte y también suma.
 * - Gastado: órdenes aprobadas o enviadas al proveedor. En trámite: las que
 *   todavía están en borrador, por aprobar o rechazadas, y lo que el almacén
 *   ya recibió y todavía no tiene orden (al precio acordado).
 * - Un detalle sin precio del APU no tiene monto propio: lo que se compra o trabaja con él cuenta en la
 *   fila del recurso del que es detalle, y dice su nombre.
 * - Los equipos alquilados que se valorizan cuestan lo de su orden de servicio (AlquileresValorizados), repartido
 *   entre las partidas que los usaron; sus horas de esas fechas ya no cuestan aparte.
 * - La alimentación y el hospedaje del personal cuestan lo de las órdenes de sus valorizaciones (ServicioPersonalGasto), en los gastos generales.
 * - El presupuesto no lleva IGV: a las órdenes con IGV incluido se les quita.
 * - Lo que se pide junto para varias partidas se divide entre ellas según lo
 *   que le toca a cada una.
 * - TYM no tiene APUs: su costo directo se compara por monto, fila por fila,
 *   como los gastos generales, con lo reembolsable aparte.
 * - Órdenes en la otra moneda (soles o dólares): con el tipo de cambio de su
 *   fecha. Si no hay tipo de cambio no se suman y se avisa.
 */
class ControlGasto
{
    public const GASTADO = [Orden::APROBADA, Orden::ENVIADA];

    /** @var array<string, ?string> tipo de cambio por fecha */
    private array $cambios = [];

    /** Lo recibido sin orden, por producto del requerimiento (se lee una sola vez). */
    private ?Collection $recibidos = null;

    /** Las horas de los reportes diarios, los costos por hora cambiados y los precios por hora de la obra (HorasApu; se leen una sola vez). */
    private ?Collection $reportadas = null;

    private ?Collection $costos = null;

    private ?Collection $precios = null;

    /** Las quincenas con planilla y su costo por hora. */
    private ?Collection $tarifas = null;

    private ?Collection $fuera = null;

    /** Las órdenes de las valorizaciones de equipos (se leen una sola vez). */
    private ?array $alquileres = null;

    /** Las órdenes de las valorizaciones de alimentación y de hospedaje, y el gasto general al que van (se leen una sola vez). */
    private ?array $servicios = null;

    /** El recurso del APU de cada equipo alquilado, según la pestaña «Horas». */
    private ?Collection $recursoDeAlquilado = null;

    /** Lo que resumen() encontró, para ponerle fecha a cada gasto (movimientos). */
    private array $vistas = [];

    private function __construct(private readonly Presupuesto $presupuesto, private readonly Proyecto $proyecto) {}

    public static function de(Proyecto $proyecto): ?self
    {
        $p = Presupuesto::where('proyecto_id', $proyecto->id)->first();

        return $p ? new self($p, $proyecto) : null;
    }

    /** Totales de los materiales, una fila por partida con APU (`grupos`: lo de cada sección), y lo comprado para la obra sin partida. */
    public function resumen(): array
    {
        // Lo que no quedó en una partida ni en un gasto general: sin decidir o pagado con la utilidad.
        $sinPartida = $this->lineasFuera()->filter(fn ($l) => $l->presupuesto_partida_id === null && $l->presupuesto_gasto_id === null)->values();
        $fuera = $this->fuera(true);
        $comun = [
            'fuera' => ['utilidad' => $this->utilidad($fuera), 'compras' => $fuera->sortByDesc('fecha')->values()],
            'moneda' => $this->presupuesto->moneda,
            'tym' => $this->presupuesto->esTym(),
            'gastos_generales' => $this->porMonto($this->presupuesto->gastos()->get(), 'presupuesto_gasto_id', $this->personal(), $this->servicios()),
            'sin_partida' => $this->saldo('0.00', $sinPartida) + ['compras' => $sinPartida->sortByDesc('orden_id')->values()->map(fn ($l) => $this->lineaVista($l))],
        ];
        // Los alquilados que ningún reporte diario aprobado tiene en una partida: cuentan en el total de la obra.
        $sueltas = $this->alquileres()['sueltas'];
        $suyo = $this->saldo('0.00', $sueltas);
        $comun['alquiler_sin_partida'] = $suyo + ['compras' => $sueltas->map(fn ($l) => $this->lineaVista($l))->values()];
        if ($comun['tym']) {
            $directo = $this->porMonto($this->presupuesto->partidas()->get(), 'presupuesto_partida_id');
            foreach (['gastado', 'en_tramite', 'saldo'] as $c) {
                $directo['total'][$c] = bcadd($directo['total'][$c], $suyo[$c], 2);
            }

            return $comun + ['costo_directo' => $directo];
        }

        $partidas = $this->presupuesto->partidas()->where('es_titulo', false)->with('apu.recursos')->get();
        $complementos = ApuComplemento::whereIn('presupuesto_partida_id', $partidas->pluck('id'))->orderBy('orden')->get()->groupBy('presupuesto_partida_id');
        $lineas = $this->lineas(fn ($q) => $q->whereIn('c.presupuesto_partida_id', $partidas->pluck('id')))->concat($this->alquileres()['lineas'])->groupBy('presupuesto_partida_id');

        $this->vistas['partidas'] = $lineas->flatten(1);
        $todos = collect();
        $dobles = collect();
        $filas = $partidas->map(function (PresupuestoPartida $p) use ($complementos, $lineas, $todos, $dobles) {
            $suyas = $lineas[$p->id] ?? collect();
            $insumos = $this->insumosDe($p, $complementos[$p->id] ?? collect(), $suyas);
            $presupuestado = $this->sumar($insumos, 'costo_apu');
            $recursos = $this->recursosDe($p, $presupuestado, $suyas);
            $todos->push(...$recursos);
            // El mismo equipo con una orden de su requerimiento y otra de su valorización: puede estar dos veces.
            $dobles->push(...collect($recursos)->filter(fn ($x) => $x['compras']->contains(fn ($l) => isset($l->valorizacion)) && $x['compras']->contains(fn ($l) => ! isset($l->valorizacion) && $l->monto !== null))->map(fn ($x) => "{$x['descripcion']} en {$p->item}"));
            $conHoras = $this->conHoras($p, $recursos);
            $this->vistas['horas'][$p->id] = collect($conHoras)->whereNotNull('horas');
            $grupos = $this->grupos($insumos, $conHoras, $suyas);

            // Sueltos van los de los materiales, como en `total`.
            $material = $grupos['material'] ?? $this->saldo('0.00', collect()) + ['pasa_costo' => false, 'pasa_cantidad' => false, 'fuera' => 0];

            return $grupos->isEmpty() ? null : $this->filaPartida($p) + ['grupos' => $grupos] + $material + ['pasa_insumo' => $material['pasa_costo']];
        })->filter()->values();

        $horas = HorasApu::ver($this->proyecto, $this->presupuesto, $todos, $this->tarifas());
        $this->vistas['obra'] = $horas;
        $deHoras = collect(HorasApu::TIPOS)->mapWithKeys(function (string $grupo, string $tipo) use ($horas, $filas) {
            $suyos = $filas->map(fn ($f) => $f['grupos'][$grupo] ?? null)->filter();
            [$total, $enPartidas, $enPlanilla] = [$horas[$tipo]['total'], $this->sumar($suyos, 'gasto_horas'), $this->sumar($suyos, 'gasto_planilla')];

            // Lo estimado, contra las horas de las partidas en quincenas sin planilla; lo pagado, contra las otras.
            return [$grupo => ['gasto' => $total['gasto_estimado'], 'en_partidas' => bcsub($enPartidas, $enPlanilla, 2), 'pagado' => $total['pagado'], 'pagado_en_partidas' => $enPlanilla, 'sin_enlazar' => $horas[$tipo]['sin_enlazar']->count()]];
        });

        return $comun + ['alquiler_doble' => $dobles, 'horas' => $deHoras, 'planillas' => ['en_adicionales' => $this->enAdicionales(), 'faltan' => $this->sinPlanilla()],
            'partidas' => $filas, 'total' => $this->conTotal($filas)['total']];
    }

    /**
     * Lo de cada grupo del costo directo en una partida: órdenes y horas de sus reportes diarios (`gasto_horas`, que ya está en `gastado`).
     *
     * @param  list<array<string, mixed>>  $insumos
     * @param  list<array<string, mixed>>  $recursos  con sus horas
     * @return Collection<string, array<string, mixed>>
     */
    private function grupos(array $insumos, array $recursos, Collection $lineas): Collection
    {
        $deGrupo = $lineas->groupBy(fn ($l) => self::grupoDe($l));
        $recursos = collect($recursos)->groupBy('tipo');

        return $recursos->keys()->concat($deGrupo->keys())->when($insumos, fn ($g) => $g->push('material'))->unique()->mapWithKeys(function (string $g) use ($insumos, $recursos, $deGrupo) {
            $filas = $g === 'material' ? collect($insumos) : $recursos[$g] ?? collect();
            $lineas = $deGrupo[$g] ?? collect();
            $saldo = $this->saldo($this->sumar($filas, $g === 'material' ? 'costo_apu' : 'presupuestado'), $lineas);
            $horas = $this->sumar($filas->pluck('horas')->filter(), 'gasto');
            $planilla = $this->sumar($filas->pluck('horas')->filter(), 'gasto_planilla');

            return [$g => array_merge($saldo, ['gastado' => bcadd($saldo['gastado'], $horas, 2), 'saldo' => bcsub($saldo['saldo'], $horas, 2), 'gasto_horas' => $horas, 'gasto_planilla' => $planilla,
                'pasa_costo' => $filas->contains('pasa_costo', true),
                'pasa_cantidad' => $filas->contains('pasa_cantidad', true),
                'fuera' => $lineas->filter(fn ($l) => self::esFuera($l))->count(),
            ])];
        });
    }

    /**
     * Gastos generales (y el costo directo en TYM), por monto: lo presupuestado
     * contra las órdenes de los pedidos cargados a cada fila. Lo que no se
     * compra (sueldos) va aparte, solo con lo presupuestado. En TYM, lo
     * «Reembolsable» también va aparte: el cliente paga el gasto real. Una
     * línea con personal de la planilla mensual se compara siempre.
     *
     * @param  Collection<int, PresupuestoPartida|PresupuestoGasto>  $todas
     * @param  ?Collection<int, array<string, mixed>>  $personal  lo pagado por línea; en 0, lo que no tiene línea
     * @param  ?Collection<int, object>  $comidas  las órdenes de alimentación, con o sin línea
     */
    private function porMonto(Collection $todas, string $columna, ?Collection $personal = null, ?Collection $comidas = null): array
    {
        $comidas ??= collect();
        $titulos = $todas->where('nivel', 1)->pluck('descripcion', 'item');
        $todas = $todas->where('es_titulo', false)->values();
        $lineas = $this->lineas(fn ($q) => $q->whereIn("c.$columna", $todas->pluck('id')))->concat($comidas->whereNotNull($columna))->groupBy($columna);
        // Lo que ya no se valoriza solo se ve si tiene pedidos, sin nada presupuestado.
        $todas = $todas->filter(fn ($g) => ($g->valoriza ?? true) || isset($lineas[$g->id]));
        $vista = fn ($g) => $g->only(['id', 'item', 'descripcion', 'unidad']) + ['grupo' => $g->nivel > 1 ? $titulos->get(strtok($g->item, '.')) : null, 'valoriza' => (bool) ($g->valoriza ?? true)]
            + ($g instanceof PresupuestoGasto ? ['duracion' => $g->duracion] : []);

        $personal ??= collect();
        [$compra, $aparte] = $todas->partition(fn ($g) => $g->se_compra || $personal->has($g->id) || $comidas->contains($columna, $g->id));
        $this->vistas[$columna] = $lineas->only($compra->pluck('id')->all())->flatten(1);
        [$reembolsa, $propias] = $compra->map(function ($g) use ($lineas, $vista, $personal) {
            $suyas = $lineas[$g->id] ?? collect();
            $v = $vista($g);
            $saldo = $this->conPersonal($this->saldo($v['valoriza'] ? $g->parcial : '0.00', $suyas), $personal->get($g->id));

            return $v + $saldo + ['pasa' => bccomp($saldo['saldo'], '0', 2) < 0, 'compras' => $suyas->map(fn ($l) => $this->lineaVista($l))->values()];
        })->partition(fn ($f) => $this->presupuesto->esTym() && Presupuesto::esReembolsable($f['unidad']))->map->values()->all();

        $r = $this->conTotal($propias);
        $sinLinea = $personal->has(0) ? $this->conPersonal($this->saldo('0.00', collect()), $personal[0]) : null;
        foreach ($sinLinea ? ['gastado', 'saldo'] : [] as $c) {
            $r['total'][$c] = bcadd($r['total'][$c], $sinLinea[$c], 2);
        }

        // Las de alimentación y hospedaje sin línea también suman en el total.
        $sueltas = $comidas->whereNull($columna)->values();
        $suyo = $this->saldo('0.00', $sueltas);
        foreach (['gastado', 'en_tramite', 'saldo', 'sin_cambio'] as $c) {
            $r['total'][$c] = $c === 'sin_cambio' ? $r['total'][$c] + $suyo[$c] : bcadd($r['total'][$c], $suyo[$c], 2);
        }

        return $r + [
            'servicios' => $comidas->isEmpty() ? [] : collect($this->servicios)->filter(fn ($s) => $s['ordenes']->isNotEmpty())->map(function ($s, $de) use ($columna) {
                $sin = $s['ordenes']->whereNull($columna)->values();

                return ['de' => $de] + $s['linea'] + ['sin_linea' => $sin->isEmpty() ? null : $this->saldo('0.00', $sin) + ['compras' => $sin->map(fn ($l) => $this->lineaVista($l))->values()]];
            })->values(),
            'personal_sin_linea' => $sinLinea,
            'reembolsables' => $this->conTotal($reembolsa),
            'no_se_compran' => $aparte->values()->map(fn ($g) => $vista($g) + ['presupuestado' => $g->parcial]),
            'no_se_compran_total' => $this->sumar($aparte, 'parcial'),
        ];
    }

    /** Lo pagado en las planillas mensuales: están en soles y son de la obra principal. */
    private function personal(): Collection
    {
        return $this->presupuesto->moneda === 'PEN' && $this->proyecto->proyecto_padre_id === null ? PersonalGastoGeneral::pagado($this->proyecto) : collect();
    }

    /** Suma a lo gastado en órdenes lo pagado al personal de esa línea. */
    private function conPersonal(array $saldo, ?array $personal): array
    {
        $pagado = $personal['monto'] ?? '0.00';

        return array_merge($saldo, ['gastado' => bcadd($saldo['gastado'], $pagado, 2), 'saldo' => bcsub($saldo['saldo'], $pagado, 2), 'personal' => $personal]);
    }

    /**
     * Lo comprado sin estar en el presupuesto, con lo que se decidió: una fila
     * por producto pedido. Solo se decide si su orden ya se mandó a aprobar; con
     * $todas, también lo que sigue en borrador o llegó al almacén sin orden.
     */
    public function fuera(bool $todas = false): Collection
    {
        $lineas = $this->lineasFuera()->when(! $todas, fn ($c) => $c->whereIn('orden_estado', FueraPresupuesto::ORDENES));

        return $lineas->groupBy('id')->map(function (Collection $ls, int $id) {
            $l = $ls[0];

            return [
                'id' => $id, 'requerimiento' => self::numeroRequerimiento($l), 'fecha' => $l->fecha, 'area' => $l->area_nombre, 'solicitante' => $l->solicitante_nombre,
                'descripcion' => $l->descripcion, 'unidad' => $l->unidad, 'centro' => $l->centro, 'centro_id' => $l->centro_id,
                'centro_del_area' => $l->centro_adicional_id !== null, // lo eligió quien lo pidió
                'cantidad' => $ls->reduce(fn ($s, $x) => bcadd($s, $x->orden_cantidad, 3), '0'),
                'ordenes' => $ls->map(fn ($x) => $this->lineaVista($x)['orden'])->filter()->values(),
                'guias' => $ls->pluck('recibido')->filter()->values(), // recibido sin orden
                // Lo que falta para poder decidir.
                'espera' => match (true) {
                    $l->decision_id !== null => null,
                    ! $this->presupuesto->esConforme() => 'conformidad',
                    $ls->whereIn('orden_estado', FueraPresupuesto::ORDENES)->isEmpty() => 'orden',
                    default => null,
                },
                'monto' => $ls->contains('monto', null) ? null : $ls->reduce(fn ($s, $x) => bcadd($s, $x->monto, 2), '0.00'),
                'detenida' => $l->decision_id === null && $ls->contains('orden_estado', Orden::POR_APROBAR),
                'decision' => $this->decision($l),
            ];
        })->values();
    }

    /** Lo de fuera del presupuesto que ya tiene orden o llegó al almacén (se lee una sola vez). */
    private function lineasFuera(): Collection
    {
        return $this->fuera ??= $this->lineas(fn ($q) => $q->where(fn ($w) => $w->where('d.presupuesto_id', $this->presupuesto->id)
            ->orWhere(fn ($x) => $x->whereNull('d.id')->whereNull('c.presupuesto_partida_id')->whereNull('c.presupuesto_gasto_id')
                // Lo pedido fuera del presupuesto dice de qué obra es; lo demás, la del requerimiento.
                ->where(fn ($y) => $y->where('c.sin_presupuesto_id', $this->presupuesto->id)->orWhere(fn ($z) => $z->whereNull('c.sin_presupuesto_id')->where('r.proyecto_id', $this->proyecto->id))))))
            ->filter(fn ($l) => $l->orden_id !== null || $l->recibido !== null)->values();
    }

    private function decision(object $l): ?array
    {
        if ($l->decision_id === null) {
            return null;
        }

        return ['destino' => $l->destino, 'destino_id' => $l->destino_partida_id ?? $l->destino_gasto_id, 'nota' => $l->decision_nota, 'nombre' => $l->decidido_nombre, 'por_centro' => $l->por_centro, 'en' => Carbon::parse($l->decidido_en)->toIso8601String(),
            'texto' => match ($l->destino) {
                'partida' => "Partida {$l->destino_partida}", 'gasto' => "Gasto general {$l->destino_gasto}", default => 'Utilidad',
            }];
    }

    /** De dónde puede salir lo que no está en el presupuesto, con lo que queda en cada parte. */
    public function destinos(): array
    {
        $r = $this->resumen();
        $campos = ['id', 'item', 'descripcion', 'presupuestado', 'gastado', 'en_tramite', 'saldo'];
        $partidas = $this->esTym() ? $r['costo_directo']['filas'] : $r['partidas']->map(fn ($p) => array_merge($p, array_map(fn ($c) => $this->sumar($p['grupos'], $c), array_combine($c = ['presupuestado', 'gastado', 'en_tramite', 'saldo'], $c))));

        return [
            'utilidad' => $r['fuera']['utilidad'],
            'partidas' => $partidas->filter(fn ($p) => $p['valoriza'])->map(fn ($p) => Arr::only($p, $campos))->values(),
            'gastos' => $r['gastos_generales']['filas']->map(fn ($g) => Arr::only($g, $campos))->values(),
        ];
    }

    /** La utilidad prevista y lo que queda después de lo que se decidió pagar con ella. */
    public function utilidad(?Collection $fuera = null): array
    {
        $prevista = $this->presupuesto->resumen()['utilidad'];
        $usada = ($fuera ?? $this->fuera(true))->filter(fn ($f) => ($f['decision']['destino'] ?? null) === 'utilidad')->reduce(fn ($s, $f) => bcadd($s, $f['monto'] ?? '0', 2), '0.00');

        return ['prevista' => $prevista, 'usada' => $usada, 'queda' => bcsub($prevista, $usada, 2)];
    }

    /**
     * Cada gasto con su fecha, para los reportes entre dos fechas; todos juntos suman lo mismo que resumen().
     * - Lo comprado: la fecha de su orden o, si no la tiene, la de su llegada.
     * - Las horas: el día trabajado. Lo pagado en las planillas se reparte por igual entre los días de su quincena o mes.
     *
     * @return array{resumen: array, movimientos: Collection<int, array{fecha: string, monto: string, gastado: bool, grupo: string, partida_id: ?int, gasto_id: ?int, linea: ?object}>, sin_cambio: Collection<int, string>}
     */
    public function movimientos(): array
    {
        $this->vistas = [];
        $r = $this->resumen();
        $m = collect();
        $sinCambio = collect();
        $lineas = function (Collection $ls, callable $grupo) use ($m, $sinCambio) {
            foreach ($ls->filter(fn ($l) => $l->orden_id !== null || $l->recibido !== null) as $l) {
                $l->monto === null ? $sinCambio->push($l->orden_fecha)
                    : $m->push(['fecha' => $l->orden_fecha, 'monto' => $l->monto, 'gastado' => in_array($l->orden_estado, self::GASTADO, true), 'grupo' => $grupo($l), 'partida_id' => $l->presupuesto_partida_id, 'gasto_id' => $l->presupuesto_gasto_id, 'linea' => $l]);
            }
        };
        $dias = function (array $porDia, string $grupo, ?int $partida = null, ?int $gasto = null) use ($m) {
            foreach ($porDia as $fecha => $monto) {
                if (bccomp($monto, '0', 2) !== 0) {
                    $m->push(['fecha' => $fecha, 'monto' => $monto, 'gastado' => true, 'grupo' => $grupo, 'partida_id' => $partida, 'gasto_id' => $gasto, 'linea' => null]);
                }
            }
        };

        $lineas($this->lineasFuera()->filter(fn ($l) => $l->presupuesto_partida_id === null && $l->presupuesto_gasto_id === null), fn () => 'fuera');
        $lineas($this->vistas['presupuesto_gasto_id'], fn () => 'gastos_generales');
        $lineas($this->servicios()->whereNull('presupuesto_gasto_id'), fn () => 'gastos_generales');
        $lineas($this->alquileres()['sueltas'], fn () => $r['tym'] ? 'costo_directo' : 'equipo');
        foreach ([...$r['gastos_generales']['filas'], ['id' => null, 'personal' => $r['gastos_generales']['personal_sin_linea']['personal'] ?? null]] as $f) {
            foreach ($f['personal']['meses'] ?? [] as $x) {
                $dias(RepartoPorDias::entre($x['monto'], "{$x['mes']}-01", Carbon::parse("{$x['mes']}-01")->endOfMonth()->toDateString()), 'gastos_generales', null, $f['id']);
            }
        }
        if ($r['tym']) {
            $reembolsables = $r['costo_directo']['reembolsables']['filas']->pluck('id')->flip();
            $lineas($this->vistas['presupuesto_partida_id'], fn ($l) => $reembolsables->has($l->presupuesto_partida_id) ? 'reembolsable' : 'costo_directo');

            return ['resumen' => $r, 'movimientos' => $m, 'sin_cambio' => $sinCambio];
        }

        $lineas($this->vistas['partidas'], self::grupoDe(...));
        foreach (HorasApu::TIPOS as $tipo => $grupo) {
            foreach ([false, true] as $planilla) {
                $suma = [];
                foreach ($this->vistas['horas'] ?? [] as $partida => $recursos) {
                    $dias($porDia = $this->horasPorDia($recursos->where('tipo', $grupo), $planilla), $grupo, $partida);
                    $suma = RepartoPorDias::sumar($suma, $porDia);
                }
                // Lo de toda la obra que no llegó a una partida: la misma diferencia de los totales, día por día.
                $obra = $planilla ? $this->pagadoPorDia($tipo) : $this->estimadoPorDia($tipo);
                if ($planilla && $grupo === 'mano_obra' && $this->proyecto->proyecto_padre_id === null && $this->tarifas()->isNotEmpty()) {
                    foreach (Proyecto::where('proyecto_padre_id', $this->proyecto->id)->get() as $p) {
                        $suyo = self::de($p);
                        if ($suyo && ! $suyo->esTym()) {
                            $suyo->resumen();
                            foreach ($suyo->vistas['horas'] ?? [] as $recursos) {
                                $suma = RepartoPorDias::sumar($suma, $suyo->horasPorDia($recursos->where('tipo', $grupo), true));
                            }
                        }
                    }
                }
                $falta = RepartoPorDias::sumar($obra, array_map(fn ($x) => bcsub('0', $x, 2), $suma));
                if (bccomp(RepartoPorDias::total($falta), '0', 2) > 0) {
                    $dias($falta, $grupo);
                }
            }
        }

        return ['resumen' => $r, 'movimientos' => $m, 'sin_cambio' => $sinCambio];
    }

    /** Lo que cuestan las horas de esos recursos cada día, en quincenas con o sin planilla. @return array<string, string> */
    private function horasPorDia(Collection $recursos, bool $planilla): array
    {
        return $recursos->reduce(function (array $s, array $x) use ($planilla) {
            $h = $x['horas'];
            $pesos = collect($h['dias'])->where('cubierto', $planilla)->groupBy('fecha')->map(fn ($g) => $g->sum(fn ($d) => (float) $d['horas'] * (float) $d['costo']))->all();

            return RepartoPorDias::sumar($s, RepartoPorDias::segun($planilla ? $h['gasto_planilla'] : bcsub($h['gasto'], $h['gasto_planilla'], 2), $pesos));
        }, []);
    }

    /** Las horas de toda la obra que se estiman con el precio por hora. @return array<string, string> */
    private function estimadoPorDia(string $tipo): array
    {
        $horas = HorasApu::porDia($this->proyecto, $tipo)->filter(fn ($h) => $tipo !== 'hh' || PlanillaHoras::deFecha($this->tarifas(), $h['fecha']) === null)->groupBy('clave');

        return $this->vistas['obra'][$tipo]['filas']->flatMap(fn ($f) => $f['quienes'])->reduce(fn (array $s, array $q) => RepartoPorDias::sumar($s,
            RepartoPorDias::segun($q['gasto_estimado'], ($horas[$q['clave']] ?? collect())->groupBy('fecha')->map(fn ($g) => (float) $g->sum('horas'))->all())), []);
    }

    /** Lo pagado en las planillas a los cargos que van a un recurso del APU. @return array<string, string> */
    private function pagadoPorDia(string $tipo): array
    {
        $claves = $this->vistas['obra'][$tipo]['filas']->flatMap(fn ($f) => $f['quienes'])->pluck('clave')->flip();

        return $tipo !== 'hh' ? [] : $this->tarifas()->reduce(fn (array $s, array $t) => RepartoPorDias::sumar($s,
            RepartoPorDias::entre(HorasTym::sumar($t['pagos']->filter(fn ($p) => $claves->has(HorasTym::clave($p->categoria)))->map(fn ($p) => ['monto' => $p->monto]), 'monto'), $t['desde'], $t['hasta'])), []);
    }

    private function conTotal(Collection $filas): array
    {
        $total = array_map(fn ($c) => $this->sumar($filas, $c), array_combine($c = ['presupuestado', 'gastado', 'en_tramite', 'saldo'], $c));

        return ['filas' => $filas, 'total' => $total + ['sin_cambio' => $filas->sum('sin_cambio')]];
    }

    /** Las horas de la mano de obra y de los equipos en toda la obra, con su costo. */
    public function horas(): array
    {
        return ['moneda' => $this->presupuesto->moneda] + HorasApu::ver($this->proyecto, $this->presupuesto, $this->recursosDeLaObra(), $this->tarifas()) + HorasTym::avisos($this->proyecto);
    }

    public function guardarHoras(Empleado $quien, array $filas): void
    {
        HorasApu::guardar($quien, $this->presupuesto, $this->recursosDeLaObra(), $filas);
    }

    /** Las planillas están en soles: en un presupuesto en otra moneda no se usan. */
    private function tarifas(): Collection
    {
        return $this->tarifas ??= $this->presupuesto->moneda === 'PEN' ? PlanillaHoras::tarifas($this->proyecto) : collect();
    }

    /** Lo que cuestan las horas de los adicionales en quincenas con planilla: se pagaron en la de esta obra, pero son gasto de ellos. */
    private function enAdicionales(): string
    {
        if ($this->proyecto->proyecto_padre_id !== null || $this->tarifas()->isEmpty()) {
            return '0.00';
        }

        return Proyecto::where('proyecto_padre_id', $this->proyecto->id)->get()->reduce(function (string $s, Proyecto $p) {
            $suyo = self::de($p);
            $r = $suyo && ! $suyo->esTym() ? $suyo->resumen()['horas']['mano_obra']['pagado_en_partidas'] : '0.00';

            return bcadd($s, $r, 2);
        }, '0.00');
    }

    /** Las quincenas con horas de mano de obra y sin planilla: su costo es un estimado. @return Collection<int, string> el primer día de cada una */
    private function sinPlanilla(): Collection
    {
        $principal = $this->proyecto->proyecto_padre_id ?? $this->proyecto->id;
        $tareo = $principal !== $this->proyecto->id ? collect() : DB::table('tareo_dias as d')->join('tareo_trabajadores as tt', 'tt.id', '=', 'd.tareo_trabajador_id')->join('tareos as t', 't.id', '=', 'tt.tareo_id')
            ->where('t.proyecto_id', $principal)->whereNotNull('tt.trabajador_id')->where('d.horas', '>', 0)->whereIn('d.rrhh_leyenda_tareo_id', HistorialTrabajador::letras($this->proyecto->empresa_id)[0] ?: [0])->distinct()->selectRaw('d.fecha::text AS fecha')->get()->pluck('fecha');
        $reportes = ($this->reportadas ??= HorasApu::deLosReportes($this->proyecto))->flatten(2)->where('tipo', 'mano_obra')->pluck('fecha');

        return $tareo->merge($reportes)->unique()->filter(fn ($f) => PlanillaHoras::deFecha($this->tarifas(), $f) === null)->map(fn ($f) => PlanillaHoras::quincena($f))->unique()->sort()->values();
    }

    public function esTym(): bool
    {
        return $this->presupuesto->esTym();
    }

    /** La mano de obra de los APUs de esa obra; vacía si no tiene presupuesto con APUs. @return Collection<string, array<string, mixed>> */
    public static function manoDeObra(Proyecto $proyecto): Collection
    {
        $c = self::de($proyecto);

        return ! $c || $c->esTym() ? collect() : HorasApu::manoDeObra($c->recursosDeLaObra());
    }

    private function recursosDeLaObra(): Collection
    {
        return $this->presupuesto->partidas()->where('es_titulo', false)->with('apu.recursos')->get()
            ->flatMap(fn (PresupuestoPartida $p) => $this->otrosRecursos($p, $this->sumar($this->insumosDe($p, collect(), collect()), 'costo_apu')));
    }

    /** Una partida: cada insumo con lo presupuestado, su complemento y sus pedidos y órdenes. */
    public function partida(int $id): ?array
    {
        $p = $this->presupuesto->partidas()->where('es_titulo', false)->with('apu.recursos')->find($id);
        if (! $p) {
            return null;
        }
        $lineas = $this->lineas(fn ($q) => $q->where('c.presupuesto_partida_id', $p->id))->concat($this->alquileres()['lineas']->where('presupuesto_partida_id', $p->id)->values());
        $insumos = $this->insumosDe($p, ApuComplemento::where('presupuesto_partida_id', $p->id)->orderBy('orden')->get(), $lineas);

        $recursos = $this->conHoras($p, $this->recursosDe($p, $this->sumar($insumos, 'costo_apu'), $lineas), PersonalReporteDiario::dePartida($this->proyecto, $p->id));

        return [
            'moneda' => $this->presupuesto->moneda,
            'partida' => $this->filaPartida($p),
            'grupos' => $this->grupos($insumos, $recursos, $lineas),
            'recursos' => array_map(fn ($x) => $this->conCompras($x), $recursos),
            'insumos' => array_map(fn ($x) => $this->conCompras($x), $insumos),
            'fuera' => $lineas->filter(fn ($l) => self::esFuera($l))->map(fn ($l) => $this->lineaVista($l) + ['grupo' => self::grupoDe($l)])->values(),
        ];
    }

    /**
     * La mano de obra y los equipos con sus horas de los reportes diarios aprobados y lo que cuestan: cada día, lo de
     * su planilla; si no la hay o ese cargo no tiene horas en el tareo, el precio del APU. El equipo con
     * una orden (alquilado) ya cuesta por ella: sus horas se ven y no se cobran otra vez. Con la de una valorización, solo las de sus fechas.
     *
     * @param  list<array<string, mixed>>  $recursos
     * @param  ?Collection<int, object>  $personal  quiénes trabajaron; solo para la ventana de la partida
     */
    private function conHoras(PresupuestoPartida $p, array $recursos, ?Collection $personal = null): array
    {
        $this->reportadas ??= HorasApu::deLosReportes($this->proyecto);
        $this->costos ??= HorasApu::costosCambiados($this->presupuesto);
        $horas = $this->reportadas[$p->id] ?? collect();
        $detalles = PedidoPorPartida::detalles($p);
        $enOriginal = fn (Collection $xs) => $xs->groupBy(fn ($x) => $detalles[$x->clave]['de'] ?? $x->clave);
        if ($detalles->isNotEmpty()) {
            $horas = $enOriginal($horas->flatten(1)->sortBy('fecha')->values());
        }
        $filas = collect($recursos)->keyBy('clave');
        // Lo que se agregó en el reporte sin estar en el APU de esta partida.
        $filas = $filas->union($horas->diffKeys($filas)->map(fn ($hs, string $clave) => ['clave' => $clave, 'tipo' => $hs[0]->tipo, 'descripcion' => $hs[0]->descripcion, 'unidad' => $hs[0]->unidad,
            'porcentaje' => null, 'cantidad' => '0.0000', 'precio' => null, 'quitado' => false, 'agregado' => true, 'detalle' => $detalles->has($clave), 'compras' => collect()] + $this->saldo('0.00', collect())));

        $personal = $enOriginal($personal ?? collect());

        $cubiertas = $this->alquileres()['cubiertas'];

        return $filas->map(function (array $x, string $clave) use ($p, $horas, $personal, $detalles, $cubiertas) {
            if (! in_array($x['tipo'], HorasApu::TIPOS, true) || $x['porcentaje'] !== null || ! Apu::enHoras($x['unidad'] ?? '')) {
                return $x;
            }
            $suyas = $horas[$clave] ?? collect();
            $gente = $personal[$clave] ?? collect();
            $reales = $suyas->reduce(fn ($s, $h) => bcadd($s, $h->horas, 2), '0.00');
            $cambiado = $this->costos[$x['tipo'].'|'.HorasTym::clave($x['descripcion'])] ?? null;
            $costo = $cambiado ?? ($x['precio'] !== null ? Apu::redondear($x['precio'], 2) : ($suyas->isEmpty() ? null : ($this->precios ??= HorasApu::preciosDeLaObra($this->recursosDeLaObra()))[$clave] ?? null));
            $conOrden = $x['compras']->contains(fn ($l) => $l->monto !== null && ! isset($l->valorizacion));
            // Cada día con su planilla, si la hay, y el costo real de su hora.
            $suyas = $suyas->map(function ($h) use ($p, $x, $costo, $detalles, $cubiertas) {
                $t = $x['tipo'] === 'mano_obra' ? PlanillaHoras::deFecha($this->tarifas(), $h->fecha) : null;

                $detalle = $detalles->has($h->clave) ? $h->descripcion : null;

                // El detalle cuesta lo de su propio cargo y, si no lo hay, lo de su original.
                return (object) ((array) $h + ['orden' => $cubiertas["{$p->id}|{$h->clave}|{$h->fecha}"] ?? null, 'cubierto' => $t !== null, 'costo_real' => $t['costos'][PlanillaHoras::cargo($h->descripcion)] ?? $t['costos'][PlanillaHoras::cargo($x['descripcion'])] ?? null,
                    'detalle' => $detalle, 'costo' => $detalle === null ? $costo : $this->costos[$x['tipo'].'|'.HorasTym::clave($detalle)] ?? $costo]);
            });
            $cuesta = fn (Collection $hs) => $conOrden ? '0.00' : Apu::redondear($hs->whereNull('orden')->reduce(fn ($s, $h) => bcadd($s, bcmul($h->horas, $h->costo_real ?? $h->costo ?? '0', 10), 10), '0'), 2);
            [$conPlanilla, $sinCubrir] = $suyas->partition('cubierto');
            $gastoPlanilla = $cuesta($conPlanilla);
            $gasto = bcadd($gastoPlanilla, $cuesta($sinCubrir), 2);
            $conReal = $suyas->whereNotNull('costo_real');
            $saldo = bcsub($x['saldo'], $gasto, 2);

            return array_merge($x, ['gastado' => bcadd($x['gastado'], $gasto, 2), 'saldo' => $saldo, 'pasa_costo' => ! ($x['detalle'] ?? false) && bccomp($saldo, '0', 2) < 0,
                'horas' => ['reales' => $reales, 'gasto' => $gasto, 'pasa' => ! ($x['detalle'] ?? false) && bccomp($reales, $x['cantidad'], 2) > 0, 'costo' => $costo, 'cambiado' => $cambiado !== null, 'con_orden' => $conOrden || ($suyas->isNotEmpty() && $suyas->every(fn ($h) => $h->orden !== null)),
                    'gasto_planilla' => $gastoPlanilla, 'horas_pagadas' => $conReal->reduce(fn ($s, $h) => bcadd($s, $h->horas, 2), '0.00'),
                    'dias' => $suyas->map(fn ($h) => ['fecha' => $h->fecha, 'detalle' => $h->detalle, 'horas' => $h->horas, 'cubierto' => $h->cubierto, 'real' => $h->costo_real !== null, 'orden' => $h->orden, 'costo' => $h->orden !== null || ($c = $h->costo_real ?? $h->costo) === null ? null : Apu::redondear($c, 2), 'cuadrilla' => $h->cuadrilla, 'cuadrilla_apu' => $h->cuadrilla_apu,
                        'refuerzo' => ReportesDiarios::refuerzo($h->cuadrilla, $h->cuadrilla_apu), 'motivo' => $h->motivo,
                        'personal' => $gente->where('fecha', $h->fecha)->where('clave', $h->clave)->map(fn ($g) => ['nombre' => $g->nombre, 'horas' => $g->horas])->values()])->values(),
                    // Cada persona con todas sus horas en esta partida.
                    'personal' => $gente->groupBy('trabajador_id')->map(fn (Collection $g) => ['nombre' => $g->last()->nombre, 'horas' => $g->reduce(fn ($s, $y) => bcadd($s, $y->horas, 2), '0.00')])->values()]]);
        })->values()->all();
    }

    private function conCompras(array $x): array
    {
        return array_merge($x, ['compras' => $x['compras']->map(fn ($l) => $this->lineaVista($l))->values()]);
    }

    private static function esFuera(object $l): bool
    {
        return $l->insumo_clave === null && $l->recurso_clave === null;
    }

    /** En qué grupo del costo directo se cuenta. Lo que no está en el APU: un servicio, en subcontratos; lo demás, en materiales. */
    private static function grupoDe(object $l): string
    {
        return $l->recurso_clave !== null ? strtok($l->recurso_clave, '|') : (self::esFuera($l) && $l->clase === Requerimiento::CLASE_SERVICIO ? 'subcontrato' : 'material');
    }

    /**
     * Los demás recursos del APU con sus pedidos y órdenes y, al final, los
     * pedidos cuyo recurso ya no está en él.
     */
    private function recursosDe(PresupuestoPartida $p, string $materiales, Collection $lineas): array
    {
        $detalles = PedidoPorPartida::detalles($p);
        $porClave = $lineas->whereNotNull('recurso_clave')->each(fn ($l) => $l->detalle = $detalles->has($l->recurso_clave) ? $l->recurso : null)
            ->groupBy(fn ($l) => $detalles[$l->recurso_clave]['de'] ?? $l->recurso_clave);
        $enApu = ($p->apu?->recursos ?? collect())->keyBy(fn (ApuRecurso $r) => PedidoPorPartida::claveRecurso($r));
        $filas = collect($this->otrosRecursos($p, $materiales))->keyBy('clave');
        $filas = $filas->union($porClave->diffKeys($filas)->map(fn ($ls, string $clave) => ['clave' => $clave, 'tipo' => strtok($clave, '|'), 'descripcion' => $enApu->get($clave)?->descripcion ?? $ls[0]->recurso, 'unidad' => $enApu->get($clave)?->unidad ?? $ls[0]->recurso_unidad ?? null,
            'porcentaje' => null, 'cantidad' => '0.0000', 'precio' => null, 'presupuestado' => '0.00']));

        return $filas->map(function (array $x, string $clave) use ($porClave, $enApu, $detalles) {
            $compras = $porClave[$clave] ?? collect();
            $saldo = $this->saldo($x['presupuestado'], $compras);

            // El detalle que no es de ningún recurso no tiene tope: se compara en el total de su grupo.
            // El alquilado que se agregó en el reporte diario nunca estuvo en el APU.
            $agregado = ! $enApu->has($clave) && $compras->isNotEmpty() && $compras->every(fn ($l) => isset($l->valorizacion));

            return $x + $saldo + ['quitado' => ! $enApu->has($clave) && ! $agregado, 'agregado' => $agregado, 'detalle' => $detalles->has($clave), 'pasa_costo' => ! $detalles->has($clave) && bccomp($saldo['saldo'], '0', 2) < 0, 'compras' => $compras];
        })->values()->all();
    }

    /**
     * La mano de obra, las herramientas, los equipos y los subcontratos del APU,
     * para toda la partida. El precio de la partida se redondea: los céntimos de
     * diferencia van al recurso mayor, para que todo sume lo del presupuesto.
     *
     * @return list<array<string, mixed>>
     */
    private function otrosRecursos(PresupuestoPartida $p, string $materiales): array
    {
        if (! $p->valoriza || ! $p->apu) {
            return [];
        }
        $metrado = $p->metrado ?? '0';
        $detalles = PedidoPorPartida::detalles($p)->groupBy('de');
        $filas = $p->apu->recursos->where('tipo', '<>', 'material')->where('detalle', false)->groupBy(fn (ApuRecurso $r) => PedidoPorPartida::claveRecurso($r))->map(function (Collection $rs, string $clave) use ($metrado, $detalles) {
            $suma = fn (string $c) => $rs->reduce(fn (string $s, ApuRecurso $r) => bcadd($s, $r->$c, 8), '0');

            return [
                'clave' => $clave, 'tipo' => $rs[0]->tipo, 'descripcion' => $rs[0]->descripcion, 'unidad' => $rs[0]->unidad,
                'cuadrilla' => $rs->whereNotNull('cuadrilla')->isEmpty() ? null : $suma('cuadrilla'),
                'porcentaje' => Apu::esPorcentaje($rs[0]->unidad) ? bcmul($suma('cantidad'), '100', 4) : null,
                'cantidad' => Apu::redondear(bcmul($suma('cantidad'), $metrado, 12), 4), 'precio' => $rs[0]->precio,
                'presupuestado' => Apu::redondear(bcmul($suma('parcial'), $metrado, 12), 2),
                'detalles' => ($detalles[$clave] ?? collect())->pluck('descripcion')->all(), // sus nombres
            ];
        })->values()->all();
        if ($filas) {
            $falta = bcsub($p->parcial ?? '0', bcadd($materiales, $this->sumar($filas, 'presupuestado'), 2), 2);
            // Hasta lo que puede causar el redondeo (4 decimales en el precio y 2 en cada recurso); más que eso no es redondeo.
            $tope = bcadd(bcmul($metrado, '0.0001', 6), bcmul('0.01', (string) ($p->apu->recursos->count() + 1), 2), 6);
            if (bccomp(ltrim($falta, '-'), $tope, 6) <= 0) {
                $mayor = array_search(max($montos = array_map('floatval', array_column($filas, 'presupuestado'))), $montos, true);
                $filas[$mayor]['presupuestado'] = bcadd($filas[$mayor]['presupuestado'], $falta, 2);
            }
        }

        return $filas;
    }

    /**
     * Los insumos del APU y, al final, los pedidos que ya no están en él. Si la
     * partida no se valoriza, no hay nada presupuestado.
     */
    private function insumosDe(PresupuestoPartida $p, Collection $complementos, Collection $lineas): array
    {
        $porClave = $lineas->whereNotNull('insumo_clave')->groupBy('insumo_clave');
        $insumos = ApuComplemento::dePartida($p, $complementos)->whereNotNull('necesita')->keyBy(fn ($x) => ApuComplemento::clave($x['insumo'], $x['unidad']));
        if (! $p->valoriza) {
            $insumos = $insumos->intersectByKeys($porClave);
        }
        $quitados = $porClave->diffKeys($insumos)->map(fn ($ls) => ['insumo' => $ls[0]->insumo, 'unidad' => $ls[0]->insumo_unidad, 'necesita' => '0.0000', 'costo_apu' => '0.00',
            'cubre' => '0.0000', 'costo' => '0.00', 'items' => [], 'quitado' => true]);

        return $insumos->union($quitados)->map(function (array $x, string $clave) use ($p, $porClave) {
            $compras = $porClave[$clave] ?? collect();
            $necesita = $p->valoriza ? $x['necesita'] : '0.0000';
            $costo = $p->valoriza ? $x['costo_apu'] : '0.00';
            $pedido = $compras->reduce(fn ($s, $l) => bcadd($s, $this->enApu($l), 4), '0.0000');
            // Lo que ya tiene precio de una orden aprobada, para comparar cada unidad del APU.
            $con = $compras->filter(fn ($l) => in_array($l->orden_estado, self::GASTADO, true) && $l->monto !== null);
            $cantidad = $con->reduce(fn ($s, $l) => bcadd($s, bcmul($l->orden_cantidad, $l->equivale, 6), 6), '0');
            $saldo = $this->saldo($costo, $compras);

            return [
                'insumo' => $x['insumo'], 'unidad' => $x['unidad'], 'quitado' => $x['quitado'] ?? false,
                'necesita' => $necesita, 'costo_apu' => $costo,
                'precio_apu' => bccomp($necesita, '0', 4) > 0 ? bcdiv($costo, $necesita, 4) : null,
                'complemento' => $x['items'], 'complemento_costo' => $x['items'] ? $x['costo'] : null,
                'pedido' => $pedido,
                'detalle' => $x['detalle'] ?? false,
                'detalle_de' => $x['detalle_de'] ?? null,
                // Lo que es solo detalle no tiene tope propio: se compara en el total de la partida.
                'pasa_cantidad' => ! ($x['detalle'] ?? false) && bccomp(bcsub($pedido, $p->valoriza ? PedidoPorPartida::previsto($x) : '0', 4), '0.001', 4) >= 0,
                'precio_compra' => bccomp($cantidad, '0', 6) > 0 ? bcdiv($con->reduce(fn ($s, $l) => bcadd($s, $l->monto, 2), '0'), $cantidad, 4) : null,
                'pasa_costo' => ! ($x['detalle'] ?? false) && bccomp($saldo['saldo'], '0', 2) < 0,
                'compras' => $compras,
            ] + $saldo;
        })->values()->all();
    }

    /** @return array{presupuestado: string, gastado: string, en_tramite: string, saldo: string, sin_cambio: int} */
    private function saldo(string $presupuestado, Collection $lineas): array
    {
        [$gastado, $tramite] = $lineas->whereNotNull('monto')->partition(fn ($l) => in_array($l->orden_estado, self::GASTADO, true))
            ->map(fn (Collection $ls) => $ls->reduce(fn ($s, $l) => bcadd($s, $l->monto, 2), '0.00'))->all();

        return ['presupuestado' => $presupuestado, 'gastado' => $gastado, 'en_tramite' => $tramite,
            'saldo' => bcsub($presupuestado, bcadd($gastado, $tramite, 2), 2),
            // Órdenes que no se pudieron pasar a la moneda del presupuesto.
            'sin_cambio' => $lineas->filter(fn ($l) => ($l->orden_id !== null || $l->recibido !== null) && $l->monto === null)->count()];
    }

    /** Las órdenes de alimentación y de hospedaje del personal, juntas; en $servicios, cada una con su línea. */
    private function servicios(): Collection
    {
        $this->servicios ??= array_map(fn ($de) => ['linea' => $linea = ServicioPersonalGasto::linea($this->presupuesto, $de), 'ordenes' => ServicioPersonalGasto::ordenes($this->proyecto, $de, $linea['gasto_id'], $this->monto(...))], array_combine($k = array_keys(ServicioPersonalGasto::SERVICIOS), $k));

        return collect($this->servicios)->flatMap(fn ($s) => $s['ordenes'])->values();
    }

    /** A qué gasto general va la alimentación o el hospedaje del personal. */
    public function elegirServicio(string $de, int $gastoId, string $quien): void
    {
        ServicioPersonalGasto::elegir($this->presupuesto, $de, $gastoId, $quien);
        $this->servicios = null;
    }

    /** Las órdenes de servicio de las valorizaciones de equipos, por partida y sin partida. */
    private function alquileres(): array
    {
        return $this->alquileres ??= AlquileresValorizados::de($this->proyecto,
            fn () => $this->esTym() ? collect() : ($this->reportadas ??= HorasApu::deLosReportes($this->proyecto))->only($this->presupuesto->partidas()->where('es_titulo', false)->pluck('id')->all())->flatten(2),
            function (string $nombre) {
                $this->recursoDeAlquilado ??= $this->esTym() ? collect() : collect(HorasApu::ver($this->proyecto, $this->presupuesto, $this->recursosDeLaObra(), collect())['hm']['filas'])->flatMap(fn ($f) => $f['quienes'])->where('alquilado', true)->pluck('recurso_clave', 'nombre');

                return $this->recursoDeAlquilado->get($nombre);
            }, $this->monto(...));
    }

    /** Lo pedido (menos lo rechazado y anulado) con su orden vigente o lo recibido que la espera, si ya tiene. */
    private function lineas(callable $filtro): Collection
    {
        $filas = DB::query()->fromSub(RequerimientoItemReparto::cargas(), 'c')->join('requerimiento_items as i', 'i.id', '=', 'c.requerimiento_item_id')->join('requerimientos as r', 'r.id', '=', 'i.requerimiento_id')
            ->leftJoin('unidades_medida as u', 'u.id', '=', 'i.unidad_medida_id')
            ->leftJoin('orden_items as oi', fn ($j) => $j->on('oi.requerimiento_item_id', '=', 'i.id')->where('oi.vigente', true))
            ->leftJoin('ordenes as o', 'o.id', '=', 'oi.orden_id')->leftJoin('tipos_orden as t', 't.id', '=', 'o.tipo_orden_id')
            ->leftJoin('monedas as m', 'm.id', '=', 'o.moneda_id')->leftJoin('proveedores as pr', 'pr.id', '=', 'o.proveedor_id')
            ->leftJoin('fuera_presupuesto_decisiones as d', 'd.id', '=', 'c.decision_id')->leftJoin('presupuesto_centros as ce', 'ce.id', '=', DB::raw('COALESCE(d.presupuesto_centro_id, i.centro_adicional_id)'))->leftJoin('presupuesto_partidas as dp', 'dp.id', '=', 'd.presupuesto_partida_id')->leftJoin('presupuesto_gastos as dg', 'dg.id', '=', 'd.presupuesto_gasto_id')
            ->where('r.empresa_id', $this->proyecto->empresa_id)->whereNotIn('r.estado', PedidoPorPartida::NO_CUENTAN)->where($filtro)
            ->orderBy('r.fecha')->orderBy('i.id')->orderBy('c.reparto_id')->orderBy('oi.id')
            ->get(['i.id', 'c.reparto_id', 'c.presupuesto_partida_id', 'c.presupuesto_gasto_id', 'c.insumo_clave', 'c.insumo', 'c.insumo_unidad', 'c.equivale', 'c.recurso_clave', 'c.recurso', 'r.clase', 'i.descripcion', DB::raw("ce.item || ' ' || ce.descripcion AS centro"), 'ce.id as centro_id', 'i.centro_adicional_id', 'c.decision_id', 'd.destino', 'd.nota as decision_nota', 'd.por_centro', 'd.decidido_nombre', 'd.created_at as decidido_en', 'd.presupuesto_partida_id as destino_partida_id', 'd.presupuesto_gasto_id as destino_gasto_id',
                DB::raw("dp.item || ' ' || dp.descripcion AS destino_partida"), DB::raw("dg.item || ' ' || dg.descripcion AS destino_gasto"), 'c.cantidad', 'c.necesita', 'c.antes', 'i.cantidad as item_cantidad', 'u.abreviatura as unidad',
                'r.correlativo', 'r.codigo_area', 'r.anio', 'r.fecha', 'r.area_nombre', 'r.solicitante_nombre',
                'oi.cantidad as orden_cantidad', 'oi.precio', 'oi.total', 'o.id as orden_id', 'o.correlativo as orden_correlativo', 'o.anio as orden_anio', 'o.fecha as orden_fecha',
                'o.estado as orden_estado', 'o.incluye_igv', 't.abreviatura as orden_tipo', 'm.codigo as moneda', 'pr.razon_social as proveedor'])
            ->each(fn ($l) => $l->recibido = null);
        $recibidos = $this->recibidos ??= OrdenDesdeRecepcion::sinOrden($this->proyecto->empresa_id);

        // Lo que llegó en varias guías puede tener varias órdenes: sale una línea por orden y por guía sin orden, y lo pedido se cuenta en la primera.
        return $filas->groupBy(fn ($l) => $l->id.'|'.$l->reparto_id)->flatMap(function (Collection $suyas) use ($recibidos) {
            $deGuias = ($recibidos[$suyas[0]->id] ?? collect())->map(fn (EnvioAlmacenItem $i) => self::lineaRecibida($suyas[0], $i));

            return $suyas->when($deGuias->isNotEmpty(), fn ($c) => $c->whereNotNull('orden_id'))->concat($deGuias)->values()->each(function ($l, $k) {
                $l->de = $l->reparto_id === null ? null : $l->item_cantidad; // el ítem completo, si se repartió
                $l->monto = null;
                if ($l->orden_id !== null || $l->recibido !== null) {
                    $monto = $this->monto($l); // del ítem completo
                    $l->monto = $monto === null ? null : RequerimientoItemReparto::parte($l, $monto, 2);
                    $l->de = $l->reparto_id === null ? null : $l->orden_cantidad;
                    $l->total = RequerimientoItemReparto::parte($l, $l->total, 2);
                    $l->orden_cantidad = RequerimientoItemReparto::parte($l, $l->orden_cantidad, 3);
                }
                $l->pedida = $k === 0 ? $l->necesita : '0';
            });
        })->values();
    }

    /** Un producto recibido que todavía no tiene orden, como si fuera una línea de orden. */
    private static function lineaRecibida(object $pedido, EnvioAlmacenItem $i): object
    {
        $l = clone $pedido;
        foreach (['orden_id', 'orden_correlativo', 'orden_anio', 'orden_estado', 'orden_tipo'] as $campo) {
            $l->$campo = null;
        }
        $l->recibido = $i->envio->guia;
        $l->orden_cantidad = $i->cantidadParaOrden();
        $l->orden_fecha = $i->listoDesde()->copy()->setTimezone(Requerimiento::ZONA)->toDateString();
        $l->precio = $i->precio;
        $l->total = Apu::redondear(bcmul($l->orden_cantidad, $i->precio, 8), 2);
        $l->incluye_igv = $i->envio->incluye_igv;
        $l->moneda = $i->envio->moneda->codigo;
        $l->proveedor = $i->envio->proveedor?->razon_social;

        return $l;
    }

    /** Lo de la orden sin IGV y en la moneda del presupuesto; null si no hay cómo convertirlo. */
    private function monto(object $l): ?string
    {
        $monto = $l->incluye_igv ? bcdiv($l->total, bcadd('1', (string) Orden::IGV, 2), 8) : $l->total;
        $de = trim($l->moneda);
        $a = $this->presupuesto->moneda;
        if ($de !== $a) {
            if (! in_array($de, ['PEN', 'USD'], true)) {
                return null;
            }
            $valor = $this->cambios[$l->orden_fecha] ??= TipoCambio::vigente($this->proyecto->empresa_id, $l->orden_fecha)?->valor;
            if ($valor === null || bccomp($valor, '0', 3) <= 0) {
                return null;
            }
            $monto = $a === 'PEN' ? bcmul($monto, $valor, 8) : bcdiv($monto, $valor, 8);
        }

        return Apu::redondear($monto, 2);
    }

    /** Lo pedido en la unidad del APU. */
    private function enApu(object $l): string
    {
        return bcmul($l->pedida, $l->equivale, 4);
    }

    /** 0001-05-2026, de una fila con correlativo, codigo_area y anio. */
    public static function numeroRequerimiento(object $l): string
    {
        return str_pad((string) $l->correlativo, 4, '0', STR_PAD_LEFT).'-'.Area::formatoCodigo((int) $l->codigo_area).'-'.$l->anio;
    }

    private function lineaVista(object $l): array
    {
        return [
            'requerimiento' => $l->valorizacion ?? self::numeroRequerimiento($l),
            'fecha' => $l->fecha, 'area' => $l->area_nombre, 'solicitante' => $l->solicitante_nombre,
            'descripcion' => $l->descripcion, 'unidad' => $l->unidad, 'cantidad' => $l->orden_cantidad ?? $l->cantidad,
            'detalle' => $l->detalle ?? null, // con qué detalle del APU se pidió
            'centro' => $l->centro, // el adicional, si no estaba en el presupuesto
            'sale_de' => $this->decision($l)['texto'] ?? null, // lo que decidió el administrador corporativo
            // Si es para varias partidas, `cantidad` y `monto` son solo lo de esta, de tantos.
            'de' => $l->de,
            'orden' => $l->orden_id === null ? null : [
                'numero' => $l->orden_tipo.' '.Orden::formatoNumero($l->orden_correlativo, $l->orden_anio), 'fecha' => $l->orden_fecha,
                'estado' => $l->orden_estado, 'estado_texto' => Orden::ESTADOS[$l->orden_estado], 'proveedor' => $l->proveedor,
                'moneda' => trim($l->moneda), 'incluye_igv' => (bool) $l->incluye_igv, 'precio' => $l->precio, 'total' => $l->total,
            ],
            // Llegó al almacén y todavía no tiene orden: cuenta con el precio acordado.
            'recibido' => $l->recibido === null ? null : ['guia' => $l->recibido, 'proveedor' => $l->proveedor, 'moneda' => trim($l->moneda), 'incluye_igv' => (bool) $l->incluye_igv, 'precio' => $l->precio],
            'monto' => $l->monto, // sin IGV, en la moneda del presupuesto
        ];
    }

    private function filaPartida(PresupuestoPartida $p): array
    {
        return $p->only(['id', 'item', 'descripcion', 'unidad', 'metrado', 'valoriza']);
    }

    private function sumar(iterable $filas, string $campo): string
    {
        return collect($filas)->reduce(fn ($s, $f) => bcadd($s, $f[$campo], 2), '0.00');
    }
}
