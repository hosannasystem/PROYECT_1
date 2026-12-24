<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Estado de personal»: una PARADA de un operador de maquinaria pesada o de
 * un conductor de equipo liviano (sin frente de trabajo, sin equipo…). Quien
 * no tiene una parada abierta está TRABAJANDO: eso no se guarda.
 *
 * El trabajador ESCRIBE la fecha y la hora (a veces no hay internet y lo
 * anota después). Puede terminar el mismo rato o durar varios días:
 * - Si no avisó que son varios días y se olvida de terminarla, se cierra sola
 *   a la hora de salida de su turno (cerrado_por_sistema) y él todavía puede
 *   poner la hora real.
 * - Si marcó «varios días», queda abierta hasta que él la termine.
 *
 * Lo demás solo lo corrige o anula Recursos Humanos, y queda quién. No
 * cambia las horas del tareo.
 *
 * Las horas se guardan en UTC y se leen y calculan en hora de Lima.
 */
class EstadoPersonal extends Model
{
    use PerteneceAEmpresa;

    public const ZONA = 'America/Lima';

    /** Quiénes usan esta pantalla (trabajadores.operador_tipo). */
    public const TIPOS_OPERADOR = [
        'maquinaria_pesada' => 'Operador de maquinaria pesada',
        'equipo_liviano' => 'Conductor de equipo liviano',
    ];

    public const MAX_MOTIVO = 300;

    /** Hasta cuántos días atrás puede anotar el trabajador una parada. */
    public const DIAS_ATRAS = 30;

    /** Minutos que se perdonan si el reloj del celular está adelantado. */
    private const TOLERANCIA = 5;

    /** Salida para quien no tiene turno (la del modelo de tareo). */
    private const TURNO_SIN_ASIGNAR = ['07:00', '18:00'];

    protected $table = 'estados_personal';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'inicio' => 'immutable_datetime', 'fin' => 'immutable_datetime', 'corregido_en' => 'datetime', 'anulado_en' => 'datetime',
            'varios_dias' => 'boolean', 'cerrado_por_sistema' => 'boolean', 'minutos' => 'integer', 'dias' => 'integer',
        ];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(RrhhLeyendaEstado::class, 'rrhh_leyenda_estado_id');
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(EstadoPersonalCambio::class)->orderByDesc('id');
    }

    // ── Quién ──

    /**
     * El trabajador activo de esta cuenta que es operador o conductor (null =
     * no usa esta pantalla). Si está en varias obras, la de su cuenta primero.
     */
    public static function operadorDe(CuentaTrabajador $cuenta): ?Trabajador
    {
        return Trabajador::where('empresa_id', $cuenta->empresa_id)->where('dni', $cuenta->numero_documento)
            ->where('activo', true)->whereNotNull('operador_tipo')
            ->orderByRaw('(proyecto_id = ?) DESC', [$cuenta->proyecto_id ?? 0])->orderByDesc('id')->first();
    }

    /** La parada que tiene abierta (null = está trabajando). */
    public static function abierta(int $empresaId, string $dni): ?self
    {
        self::cerrarVencidas($empresaId, $dni);

        return self::where('empresa_id', $empresaId)->where('dni', $dni)->whereNull('fin')->whereNull('anulado_en')->first();
    }

    // ── El trabajador ──

    /**
     * Anota una parada: {rrhh_leyenda_estado_id, inicio «2026-12-24 10:30»,
     * fin? (si ya terminó), motivo, varios_dias?}.
     *
     * @param  array<string, mixed>  $d
     */
    public static function registrar(CuentaTrabajador $cuenta, array $d): self
    {
        $t = self::operadorDe($cuenta);
        abort_unless($t, 403, 'Esta opción es solo para operadores de maquinaria pesada y conductores de equipo liviano. Si eres uno, pide a Recursos Humanos que te marque en su lista.');

        return DB::transaction(function () use ($t, $d) {
            self::bloquear($t->empresa_id, $t->dni);
            $abierta = self::abierta($t->empresa_id, $t->dni);
            if ($abierta) {
                throw ValidationException::withMessages(['inicio' => "Ya tienes una parada abierta desde el {$abierta->texto('inicio')}: primero ponle la hora en que terminó."]);
            }
            $l = self::limpiar($d, $t->empresa_id, null);
            if ($l['inicio']->lt(CarbonImmutable::now(self::ZONA)->startOfDay()->subDays(self::DIAS_ATRAS))) {
                throw ValidationException::withMessages(['inicio' => 'Solo puedes anotar paradas de los últimos '.self::DIAS_ATRAS.' días. Si es más antigua, avisa a Recursos Humanos.']);
            }
            $e = new self;
            $e->empresa_id = $t->empresa_id;
            $e->proyecto_id = $t->proyecto_id;
            $e->trabajador_id = $t->id;
            $e->dni = $t->dni;
            $e->nombre_completo = $t->nombre_completo;
            $e->cargo = $t->cargo;
            $e->operador_tipo = $t->operador_tipo;
            $e->varios_dias = filter_var($d['varios_dias'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $e->poner($l);
            $e->save();

            return $e;
        });
    }

    /**
     * El trabajador pone la hora en que terminó: en la que tiene abierta o en
     * la que el sistema cerró porque se olvidó.
     */
    public function finalizar(CuentaTrabajador $cuenta, $fin): self
    {
        abort_unless($this->empresa_id === $cuenta->empresa_id && $this->dni === $cuenta->numero_documento, 404);

        return $this->conBloqueo(function (self $e) use ($fin) {
            abort_if($e->fin && ! $e->cerrado_por_sistema, 409, 'Esta parada ya tiene su hora de fin. Si está mal, avisa a Recursos Humanos.');
            $e->poner(self::limpiar(['rrhh_leyenda_estado_id' => $e->rrhh_leyenda_estado_id, 'inicio' => $e->texto('inicio', 'Y-m-d H:i'), 'fin' => $fin, 'motivo' => $e->motivo], $e->empresa_id, $e, true));
            $e->cerrado_por_sistema = false;
            $e->save();
        });
    }

    /** El trabajador avisa que seguirá parado varios días (o que ya no): solo en la que tiene abierta. */
    public function marcarVariosDias(CuentaTrabajador $cuenta, bool $varios): self
    {
        abort_unless($this->empresa_id === $cuenta->empresa_id && $this->dni === $cuenta->numero_documento, 404);

        return $this->conBloqueo(function (self $e) use ($varios) {
            abort_if($e->fin !== null, 409, 'Esta parada ya terminó.');
            $e->varios_dias = $varios;
            $e->save();
        });
    }

    // ── Recursos Humanos ──

    /** Corrige estado, inicio, fin o motivo (solo lo que viene) y anota cada cambio. */
    public function corregir(CuentaEmpleado $cuenta, array $d): self
    {
        $quien = $this->quienCorrige($cuenta);

        return $this->conBloqueo(function (self $e) use ($quien, $d) {
            $antes = $e->valores();
            $l = self::limpiar($d + ['rrhh_leyenda_estado_id' => $e->rrhh_leyenda_estado_id, 'inicio' => $e->texto('inicio', 'Y-m-d H:i'), 'fin' => $e->texto('fin', 'Y-m-d H:i'), 'motivo' => $e->motivo],
                $e->empresa_id, $e, $e->fin !== null);
            $e->poner($l);
            $e->unsetRelation('estado');
            $despues = $e->valores();
            if ($antes === $despues) {
                return;
            }
            if ($antes['fin'] !== $despues['fin']) {
                $e->cerrado_por_sistema = false;
            }
            $e->corregido_nombre = $quien;
            $e->corregido_en = now();
            $e->save();
            foreach ($despues as $campo => $v) {
                if ($antes[$campo] !== $v) {
                    $e->anotar($campo, $antes[$campo], $v, $quien);
                }
            }
        });
    }

    /** Anula una parada mal puesta: ya no cuenta, pero queda quién y por qué. */
    public function anular(CuentaEmpleado $cuenta, $motivo): self
    {
        $quien = $this->quienCorrige($cuenta);
        $motivo = self::textoLimpio($motivo);
        if ($motivo === '' || mb_strlen($motivo) > self::MAX_MOTIVO) {
            throw ValidationException::withMessages(['motivo' => 'Escribe por qué la anulas (hasta '.self::MAX_MOTIVO.' letras).']);
        }

        return $this->conBloqueo(function (self $e) use ($quien, $motivo) {
            $e->anulado_nombre = $quien;
            $e->anulado_en = now();
            $e->save();
            $e->anotar('anulado', null, $motivo, $quien);
        });
    }

    /**
     * Antes de corregir el DNI de un trabajador: sus paradas lo siguen, y una
     * persona no puede quedar con dos abiertas (la suya y la de otra ficha).
     */
    public static function revisarCambioDni(Trabajador $t): void
    {
        self::cerrarVencidas($t->empresa_id);
        $abiertas = self::where('empresa_id', $t->empresa_id)->whereNull('fin')->whereNull('anulado_en');
        if ((clone $abiertas)->where('trabajador_id', $t->id)->exists()
            && $abiertas->where('dni', $t->dni)->where('trabajador_id', '!=', $t->id)->exists()) {
            throw ValidationException::withMessages(['dni' => "El DNI {$t->dni} ya tiene otra parada abierta en «Estado de personal»: primero termina o anula una de las dos."]);
        }
    }

    // ── Cierre automático ──

    /**
     * Cierra a la hora de salida del turno las paradas que quedaron abiertas
     * sin avisar que eran de varios días. Se llama antes de leer o guardar.
     */
    public static function cerrarVencidas(int $empresaId, ?string $dni = null): int
    {
        $n = 0;
        $abiertas = self::where('empresa_id', $empresaId)->when($dni, fn ($q) => $q->where('dni', $dni))
            ->whereNull('fin')->whereNull('anulado_en')->where('varios_dias', false)->pluck('id');
        foreach ($abiertas as $id) {
            $n += DB::transaction(function () use ($id) {
                $e = self::whereKey($id)->lockForUpdate()->first();
                if (! $e || $e->fin || $e->anulado_en || $e->varios_dias) {
                    return 0;
                }
                $salida = self::salidaDelTurno(self::turnoDe($e->trabajador_id), $e->enLima('inicio'));
                if ($salida->gt(CarbonImmutable::now(self::ZONA))) {
                    return 0;
                }
                $e->ponerFin($salida);
                $e->cerrado_por_sistema = true;
                $e->save();

                return 1;
            });
        }

        return $n;
    }

    // ── Cálculos ──

    /**
     * Minutos y días de una parada (hora de Lima):
     * - Dentro de un turno: los minutos corridos (10:30 a 10:50 = 20) y 1 día.
     * - De varios días: cuenta los días del calendario, con el primero y el
     *   último, y solo los minutos que caen dentro de su turno.
     *
     * @return array{minutos: int, dias: int, varios_dias: bool}
     */
    public static function calcular(CarbonImmutable $inicio, CarbonImmutable $fin, ?RrhhTurno $turno): array
    {
        $varios = ! $inicio->isSameDay($fin) && $fin->gt(self::salidaDelTurno($turno, $inicio));
        if (! $varios) {
            return ['minutos' => self::entre($inicio, $fin), 'dias' => 1, 'varios_dias' => false];
        }

        return ['minutos' => self::minutosDeTurno($inicio, $fin, $turno), 'dias' => self::diasEntre($inicio, $fin), 'varios_dias' => true];
    }

    /** Días del calendario, con el primero y el último. */
    private static function diasEntre(CarbonImmutable $inicio, CarbonImmutable $fin): int
    {
        return intdiv(self::entre($inicio->startOfDay(), $fin->startOfDay()), 1440) + 1;
    }

    /** Minutos entre dos momentos que caen dentro de su turno, sin sus pausas. */
    private static function minutosDeTurno(CarbonImmutable $inicio, CarbonImmutable $fin, ?RrhhTurno $turno): int
    {
        $minutos = 0;
        for ($d = $inicio->startOfDay()->subDay(); $d->lte($fin); $d = $d->addDay()) {
            [$a, $b] = self::jornada($turno, $d);
            $minutos += self::cruce($inicio, $fin, $a, $b);
            foreach ([['refrigerio_inicio', 'refrigerio_fin'], ['almuerzo_inicio', 'almuerzo_fin']] as [$i, $f]) {
                $x = RrhhTurno::minutos($turno?->$i);
                $y = RrhhTurno::minutos($turno?->$f);
                if ($x === null || $y === null) {
                    continue;
                }
                // En los turnos de noche la pausa puede caer pasada la medianoche.
                $p = $d->addMinutes($x);
                $p = $p->lt($a) ? $p->addDay() : $p;
                $q = $p->addMinutes(($y - $x + 1440) % 1440);
                $minutos -= self::cruce($inicio, $fin, $p->max($a), $q->min($b));
            }
        }

        return max(0, $minutos);
    }

    /**
     * Lo que de esta parada cae entre dos fechas (incluidas), en hora de Lima.
     * Una de varios días se corta en los bordes; una dentro de un turno va
     * entera al día en que empezó (aunque pase la medianoche). Null = nada.
     *
     * @return array{minutos: int, fechas: array<int, string>}|null
     */
    public function enRango(CarbonImmutable $desde, CarbonImmutable $hasta, ?RrhhTurno $turno): ?array
    {
        $inicio = $this->enLima('inicio');
        $fin = $this->enLima('fin') ?? CarbonImmutable::now(self::ZONA)->max($inicio);
        $total = $this->fin ? ['minutos' => $this->minutos, 'varios_dias' => $this->varios_dias] : self::calcular($inicio, $fin, $turno);
        $a = $desde->startOfDay();
        $b = $hasta->startOfDay()->addDay();
        if (! $total['varios_dias']) {
            return $inicio->gte($a) && $inicio->lt($b) ? ['minutos' => $total['minutos'], 'fechas' => [$inicio->toDateString()]] : null;
        }
        if ($inicio->gte($b) || $fin->lt($a)) {
            return null;
        }
        $corta = $inicio->lt($a) || $fin->gte($b);
        $i = $inicio->max($a);
        $f = $fin->min($b->subMinute());
        $fechas = [];
        for ($d = $i->startOfDay(); $d->lte($f); $d = $d->addDay()) {
            $fechas[] = $d->toDateString();
        }

        return ['minutos' => $corta ? self::minutosDeTurno($i, $fin->min($b), $turno) : $total['minutos'], 'fechas' => $fechas];
    }

    /** A qué hora termina el turno en que cayó $inicio (fuera de su horario: a las 23:59 de ese día). */
    public static function salidaDelTurno(?RrhhTurno $turno, CarbonImmutable $inicio): CarbonImmutable
    {
        foreach ([$inicio->startOfDay()->subDay(), $inicio->startOfDay()] as $d) {
            [$a, $b] = self::jornada($turno, $d);
            if ($b->gt($inicio) && $a->lte($inicio->addHours(2))) {
                return $b;
            }
        }

        return $inicio->setTime(23, 59)->max($inicio->addMinute());
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} ingreso y salida del turno que empieza el día $dia */
    private static function jornada(?RrhhTurno $turno, CarbonImmutable $dia): array
    {
        [$i, $s] = $turno ? [$turno->ingreso, $turno->salida] : self::TURNO_SIN_ASIGNAR;
        $i = RrhhTurno::minutos($i);
        $s = RrhhTurno::minutos($s);

        return [$dia->addMinutes($i), $dia->addMinutes($s <= $i ? $s + 1440 : $s)];
    }

    private static function cruce(CarbonImmutable $a1, CarbonImmutable $a2, CarbonImmutable $b1, CarbonImmutable $b2): int
    {
        return max(0, self::entre($a1->max($b1), $a2->min($b2)));
    }

    private static function entre(CarbonImmutable $a, CarbonImmutable $b): int
    {
        return intdiv($b->getTimestamp() - $a->getTimestamp(), 60);
    }

    // ── Ayudas ──

    /**
     * @return array{estado: RrhhLeyendaEstado, inicio: CarbonImmutable, fin: ?CarbonImmutable, motivo: string}
     */
    private static function limpiar(array $d, int $empresaId, ?self $actual, bool $conFin = false): array
    {
        $err = [];
        $ahora = CarbonImmutable::now(self::ZONA);
        $id = $d['rrhh_leyenda_estado_id'] ?? null;
        $estado = is_numeric($id) ? RrhhLeyendaEstado::where('empresa_id', $empresaId)->find((int) $id) : null;
        if (! $estado) {
            $err['rrhh_leyenda_estado_id'] = 'Elige el estado de la leyenda.';
        } elseif ($estado->trabajando) {
            $err['rrhh_leyenda_estado_id'] = "«{$estado->nombre}» es el estado normal: no se anota. Elige por qué está parado.";
        } elseif (! $estado->activo && $actual?->rrhh_leyenda_estado_id !== $estado->id) {
            $err['rrhh_leyenda_estado_id'] = "«{$estado->nombre}» está desactivado.";
        }
        $motivo = self::textoLimpio($d['motivo'] ?? '');
        if ($motivo === '') {
            $err['motivo'] = 'Escribe el motivo (por ejemplo: no hay carro).';
        } elseif (mb_strlen($motivo) > self::MAX_MOTIVO) {
            $err['motivo'] = 'El motivo es muy largo (hasta '.self::MAX_MOTIVO.' letras).';
        }
        $inicio = self::leerHora($d['inicio'] ?? null);
        $finVacio = in_array($d['fin'] ?? null, [null, ''], true);
        $fin = $finVacio ? null : self::leerHora($d['fin']);
        if (! $inicio) {
            $err['inicio'] = 'Escribe la fecha y la hora en que empezó.';
        } elseif ($inicio->gt($ahora->addMinutes(self::TOLERANCIA))) {
            $err['inicio'] = 'La hora de inicio todavía no llega.';
        }
        if ($finVacio && $conFin) {
            $err['fin'] = 'Escribe la fecha y la hora en que terminó.';
        } elseif (! $finVacio && ! $fin) {
            $err['fin'] = 'La fecha u hora de fin no es válida.';
        } elseif ($fin && $fin->gt($ahora->addMinutes(self::TOLERANCIA))) {
            $err['fin'] = 'La hora de fin todavía no llega.';
        } elseif ($fin && $inicio && $fin->lte($inicio)) {
            $err['fin'] = 'El fin debe ser después del inicio.';
        }
        if (! $err) {
            $dni = $actual?->dni;
            $choca = $dni === null ? null : self::cruceCon($empresaId, $dni, $inicio, $fin, $actual->id);
            if ($choca) {
                $err['inicio'] = $choca;
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['estado' => $estado, 'inicio' => $inicio, 'fin' => $fin, 'motivo' => $motivo];
    }

    /** Mensaje si se cruza con otra parada de la misma persona (sin fin = hasta siempre). */
    private static function cruceCon(int $empresaId, string $dni, CarbonImmutable $inicio, ?CarbonImmutable $fin, ?int $ignorarId): ?string
    {
        $otra = self::where('empresa_id', $empresaId)->where('dni', $dni)->whereNull('anulado_en')
            ->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId))
            ->where(fn ($q) => $q->whereNull('fin')->orWhere('fin', '>', $inicio->utc()))
            ->when($fin, fn ($q) => $q->where('inicio', '<', $fin->utc()))->orderBy('inicio')->first();

        return $otra ? 'Se cruza con otra parada: del '.$otra->texto('inicio').($otra->fin ? ' al '.$otra->texto('fin') : ', que sigue abierta').'.' : null;
    }

    /** «2026-12-24 10:30» (también con T o con segundos), en hora de Lima. */
    private static function leerHora($v): ?CarbonImmutable
    {
        if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(:\d{2})?$/', trim($v), $m)
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000 || (int) $m[4] > 23 || (int) $m[5] > 59) {
            return null;
        }

        return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], 0, self::ZONA);
    }

    private static function textoLimpio($v): string
    {
        return trim(preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : ''));
    }

    private static function turnoDe(int $trabajadorId): ?RrhhTurno
    {
        $id = Trabajador::whereKey($trabajadorId)->value('rrhh_turno_id');

        return $id ? RrhhTurno::find($id) : null;
    }

    private function poner(array $l): void
    {
        if (! $this->exists && ($choca = self::cruceCon($this->empresa_id, $this->dni, $l['inicio'], $l['fin'], null))) {
            throw ValidationException::withMessages(['inicio' => $choca]);
        }
        $this->rrhh_leyenda_estado_id = $l['estado']->id;
        $this->inicio = $l['inicio']->utc();
        $this->motivo = $l['motivo'];
        if ($l['fin']) {
            $this->ponerFin($l['fin']);
        }
    }

    private function ponerFin(CarbonImmutable $fin): void
    {
        $c = self::calcular($this->enLima('inicio'), $fin, self::turnoDe($this->trabajador_id));
        $this->fin = $fin->utc();
        $this->minutos = $c['minutos'];
        $this->dias = $c['dias'];
        $this->varios_dias = $c['varios_dias'];
    }

    /** Una sola operación a la vez por persona (registrar, terminar, corregir). */
    private static function bloquear(int $empresaId, string $dni): void
    {
        Trabajador::where('empresa_id', $empresaId)->where('dni', $dni)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    private function conBloqueo(callable $f): self
    {
        return DB::transaction(function () use ($f) {
            self::bloquear($this->empresa_id, $this->dni);
            self::cerrarVencidas($this->empresa_id, $this->dni);
            $e = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            abort_if($e->anulado_en, 409, 'Este registro está anulado.');
            $f($e);

            return $e;
        });
    }

    /** Nombre de quien corrige: Recursos Humanos de esa obra (los demás solo miran). */
    private function quienCorrige(CuentaEmpleado $cuenta): string
    {
        abort_unless($cuenta->empresa_id === $this->empresa_id, 404);
        abort_unless(Trabajador::maneja($cuenta, $this->proyecto), 403, 'Solo Recursos Humanos de esta obra corrige el estado del personal.');

        return $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', Trabajador::MODULO))->orderBy('id')->value('nombre_completo') ?? $cuenta->email;
    }

    private function anotar(string $campo, ?string $antes, ?string $despues, string $quien): void
    {
        $c = new EstadoPersonalCambio;
        $c->estado_personal_id = $this->id;
        $c->campo = $campo;
        $c->antes = $antes;
        $c->despues = $despues;
        $c->nombre = $quien;
        $c->save();
    }

    /** @return array<string, ?string> los datos que se pueden corregir, como texto */
    private function valores(): array
    {
        return ['estado' => $this->estado?->nombre, 'inicio' => $this->texto('inicio'), 'fin' => $this->texto('fin'), 'motivo' => $this->motivo];
    }

    private function enLima(string $campo): ?CarbonImmutable
    {
        return $this->$campo?->setTimezone(self::ZONA);
    }

    private function texto(string $campo, string $formato = 'd/m/Y H:i'): ?string
    {
        return $this->enLima($campo)?->format($formato);
    }

    /** Para las pantallas. Si sigue abierta, el total va hasta este momento. */
    public function paraLista(): array
    {
        $inicio = $this->enLima('inicio');
        $total = $this->fin
            ? ['minutos' => $this->minutos, 'dias' => $this->dias]
            : self::calcular($inicio, CarbonImmutable::now(self::ZONA)->max($inicio), self::turnoDe($this->trabajador_id));

        return [
            'id' => $this->id,
            'estado' => $this->estado?->paraLista(),
            'inicio' => $this->texto('inicio', 'Y-m-d H:i'),
            'fin' => $this->texto('fin', 'Y-m-d H:i'),
            'motivo' => $this->motivo,
            'minutos' => $total['minutos'],
            'dias' => $total['dias'],
            'abierta' => $this->fin === null && $this->anulado_en === null,
            'varios_dias' => $this->varios_dias,
            'cerrado_por_sistema' => $this->cerrado_por_sistema,
            'corregido_nombre' => $this->corregido_nombre,
            'corregido_en' => $this->corregido_en?->toIso8601String(),
            'anulado_nombre' => $this->anulado_nombre,
            'anulado_en' => $this->anulado_en?->toIso8601String(),
        ];
    }
}
