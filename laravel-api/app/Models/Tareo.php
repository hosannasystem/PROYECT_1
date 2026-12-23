<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tareo del mes: UNO por proyecto (principal) + mes + régimen (común o
 * construcción civil). En el común va también el staff del proyecto (sus
 * empleados). Lo llena Recursos Humanos casilla por casilla con la
 * leyenda de tareo.
 *
 * CORPORATIVO (sin proyecto): uno por empresa y mes, régimen común, con los
 * empleados de la oficina central. Lo llena y lo cierra el administrador
 * corporativo (abierto → cerrado, sin residente ni rooster).
 *
 * Estados: abierto (RRHH lo llena) → enviado (al Residente) → cerrado
 * (aprobado: ya nadie edita, pasa a Planillas) o devuelto (con motivo:
 * RRHH corrige y vuelve a enviar).
 *
 * Horas de cada casilla: las de la leyenda según el régimen; si RRHH pone
 * hora de entrada y salida, se calculan con el turno del trabajador; RRHH
 * también puede escribirlas a mano.
 */
class Tareo extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'tareos';

    protected $fillable = [];

    public const REGIMENES = FichaTrabajador::REGIMENES;

    public const ESTADOS = ['abierto' => 'Abierto', 'enviado' => 'Enviado al residente', 'devuelto' => 'Devuelto', 'cerrado' => 'Aprobado y cerrado'];

    public const ZONA = 'America/Lima';

    /** Más días seguidos que se pueden marcar de una vez (un mes). */
    public const MAX_DIAS = 31;

    protected function casts(): array
    {
        return [
            'anio' => 'integer', 'mes' => 'integer', 'horas_mes' => 'float',
            'elaborado_en' => 'datetime', 'aprobado_en' => 'datetime', 'devuelto_en' => 'datetime',
        ];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function trabajadores(): HasMany
    {
        return $this->hasMany(TareoTrabajador::class)->orderBy('orden')->orderBy('codigo');
    }

    public static function hoy(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONA)->startOfDay();
    }

    public function esCorporativo(): bool
    {
        return $this->proyecto_id === null;
    }

    public function estadoTexto(): string
    {
        return $this->esCorporativo() && $this->estado === 'cerrado' ? 'Cerrado' : self::ESTADOS[$this->estado];
    }

    /** Quién responde las justificaciones de faltas de este tareo. */
    public function quienResponde(): string
    {
        return $this->esCorporativo() ? 'el administrador corporativo' : 'Recursos Humanos';
    }

    /** De dónde es: su proyecto o la oficina central. @return array{id: ?int, codigo: string, nombre: string, texto: string} */
    public function lugar(): array
    {
        if ($this->esCorporativo()) {
            return ['id' => null, 'codigo' => 'OFICINA', 'nombre' => 'OFICINA CENTRAL', 'texto' => 'OFICINA CENTRAL'];
        }
        $p = $this->proyecto;

        return ['id' => $p->id, 'codigo' => $p->codigo, 'nombre' => $p->nombre, 'texto' => "{$p->codigo} — {$p->nombre}"];
    }

    public function primerDia(): CarbonImmutable
    {
        return CarbonImmutable::create($this->anio, $this->mes, 1, 0, 0, 0, self::ZONA);
    }

    public function ultimoDia(): CarbonImmutable
    {
        return $this->primerDia()->endOfMonth()->startOfDay();
    }

    public function editable(): bool
    {
        return in_array($this->estado, ['abierto', 'devuelto'], true);
    }

    /** Horas proyectadas al mes: las guardadas al cerrar o, si no, las de la configuración. */
    public function horasMes(): float
    {
        if ($this->horas_mes !== null) {
            return (float) $this->horas_mes;
        }

        return RrhhConfiguracion::horasMes($this->empresa_id)[$this->regimen === 'construccion_civil' ? 'rcc' : 'comun'];
    }

    /** Año y mes válidos y un mes que ya empezó ($err: otros errores que se avisan juntos). */
    private static function validarMes($anio, $mes, array $err = []): void
    {
        if (! is_numeric($anio) || (int) $anio < 2000 || (int) $anio > 2100) {
            $err['anio'] = 'El año no es válido.';
        }
        if (! is_numeric($mes) || (int) $mes < 1 || (int) $mes > 12) {
            $err['mes'] = 'El mes va de 1 a 12.';
        }
        if (! $err && CarbonImmutable::create((int) $anio, (int) $mes, 1, 0, 0, 0, self::ZONA)->gt(self::hoy())) {
            $err['mes'] = 'Ese mes todavía no empieza.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }
    }

    /**
     * Abre (o devuelve, si ya existe) el tareo de ese proyecto, mes y
     * régimen. Los adicionales usan el tareo de su proyecto. No se abre un
     * mes que todavía no empezó.
     */
    public static function abrir(Proyecto $proyecto, $anio, $mes, $regimen, ?Empleado $quien): self
    {
        self::validarMes($anio, $mes, isset(self::REGIMENES[$regimen]) ? [] : ['regimen' => 'Elige el régimen: común o construcción civil.']);
        $lista = Trabajador::proyectoDeLista($proyecto);

        return self::traerOCrear($lista->empresa_id, $lista->id, (int) $anio, (int) $mes, $regimen, $quien);
    }

    /** Abre (o devuelve) el tareo de la oficina central de ese mes. */
    public static function abrirCorporativo(int $empresaId, $anio, $mes, ?Empleado $quien): self
    {
        self::validarMes($anio, $mes);

        return self::traerOCrear($empresaId, null, (int) $anio, (int) $mes, 'regimen_comun', $quien);
    }

    private static function traerOCrear(int $empresaId, ?int $proyectoId, int $anio, int $mes, string $regimen, ?Empleado $quien): self
    {
        return DB::transaction(function () use ($empresaId, $proyectoId, $anio, $mes, $regimen, $quien) {
            $t = self::where('empresa_id', $empresaId)->where('proyecto_id', $proyectoId)->where('anio', $anio)->where('mes', $mes)->where('regimen', $regimen)->lockForUpdate()->first();
            if (! $t) {
                $t = new self;
                $t->empresa_id = $empresaId;
                $t->proyecto_id = $proyectoId;
                $t->anio = $anio;
                $t->mes = $mes;
                $t->regimen = $regimen;
                $t->estado = 'abierto';
                $t->creado_por = $quien?->id;
                $t->creado_nombre = $quien?->nombre_completo;
                $t->save();
            }
            $t->sincronizar();

            return $t;
        });
    }

    /**
     * El staff de un proyecto (principal) para el tareo de régimen común: sus
     * empleados ACTIVOS y los de sus adicionales, que ya habían ingresado el
     * día $hasta. Una persona con dos lugares sale una vez (primero el del
     * principal). El que ya está activo y con régimen en «Trabajadores de
     * obra» (mismo DNI) no va aquí: se tarea como trabajador.
     *
     * @return Collection<int, Empleado> por id
     */
    public static function staffDe(int $proyectoId, CarbonImmutable $hasta): Collection
    {
        $proyectos = Proyecto::where('id', $proyectoId)->orWhere('proyecto_padre_id', $proyectoId)->pluck('id');
        $yaTrabajadores = Trabajador::where('proyecto_id', $proyectoId)->where('activo', true)->whereNotNull('regimen')->whereNotNull('dni')->pluck('dni');

        return Empleado::whereIn('proyecto_id', $proyectos)->where('activo', true)->whereNotIn('dni', $yaTrabajadores)
            ->where(fn ($q) => $q->whereNull('fecha_ingreso')->orWhereDate('fecha_ingreso', '<=', $hasta->toDateString()))
            ->with('area')->orderByRaw('proyecto_id = ? desc', [$proyectoId])->orderBy('id')->get()
            ->unique('dni')->keyBy('id')->toBase(); // toBase: except() conserva los ids
    }

    /** El personal de la oficina central: empleados corporativos ACTIVOS que ya habían ingresado el día $hasta. @return Collection<int, Empleado> por id */
    public static function staffCorporativo(int $empresaId, CarbonImmutable $hasta): Collection
    {
        return Empleado::where('empresa_id', $empresaId)->whereNull('proyecto_id')->where('activo', true)
            ->where(fn ($q) => $q->whereNull('fecha_ingreso')->orWhereDate('fecha_ingreso', '<=', $hasta->toDateString()))
            ->with('area')->orderBy('id')->get()->unique('dni')->keyBy('id')->toBase();
    }

    /**
     * Mientras se puede editar: entran los trabajadores ACTIVOS de la lista
     * del proyecto con este régimen y, en el común, el staff (ver staffDe; en
     * el corporativo, solo los empleados de la oficina central);
     * los que ya están actualizan su copia; sale el que ya no cumple solo si
     * no tiene ninguna casilla marcada. Si una persona (mismo DNI) pasa de
     * staff a trabajador o al revés, su fila sigue siendo la misma, con sus días.
     */
    public function sincronizar(): void
    {
        if (! $this->editable()) {
            return;
        }
        $activos = $this->esCorporativo() ? collect() : Trabajador::where('proyecto_id', $this->proyecto_id)->where('activo', true)->where('regimen', $this->regimen)->get()->keyBy('id')->toBase();
        $staff = match (true) {
            $this->esCorporativo() => self::staffCorporativo($this->empresa_id, $this->ultimoDia()),
            $this->regimen === 'regimen_comun' => self::staffDe($this->proyecto_id, $this->ultimoDia()),
            default => collect(),
        };
        $filas = TareoTrabajador::where('tareo_id', $this->id)->withCount('dias')->get();

        // Quién es cada fila ahora: [trabajador, empleado] (uno de los dos).
        $trabajadorDe = Trabajador::whereIn('id', $filas->pluck('trabajador_id')->filter())->get()->keyBy('id');
        $empleadoDe = Empleado::whereIn('id', $filas->pluck('empleado_id')->filter())->with('area')->get()->keyBy('id');
        $faltanT = $activos->except($filas->pluck('trabajador_id')->filter()->all());
        $faltanE = $staff->except($filas->pluck('empleado_id')->filter()->all());
        foreach ($filas as $tt) {
            $cumple = $tt->trabajador_id ? $activos->has($tt->trabajador_id) : $staff->has($tt->empleado_id);
            $nuevo = null;
            if (! $cumple) {
                // ¿La misma persona sigue, pero ahora en la otra lista (o con otro registro)?
                $mismo = fn ($x) => $tt->dni !== null && $x->dni === $tt->dni;
                $nuevo = $faltanT->first($mismo) ?? $faltanE->first($mismo);
                if (! $nuevo && $tt->dias_count === 0) {
                    $tt->delete();

                    continue;
                }
            }
            $nuevo ??= $tt->trabajador_id ? $trabajadorDe->get($tt->trabajador_id) : $empleadoDe->get($tt->empleado_id);
            unset($tt->dias_count);
            if ($nuevo instanceof Trabajador) {
                $tt->copiarDe($nuevo);
                $faltanT->forget($nuevo->id);
            } else {
                $tt->copiarDeEmpleado($nuevo);
                $faltanE->forget($nuevo->id);
            }
            $tt->save();
        }
        foreach ($faltanT->concat($faltanE) as $persona) {
            $tt = new TareoTrabajador;
            $tt->tareo_id = $this->id;
            $persona instanceof Trabajador ? $tt->copiarDe($persona) : $tt->copiarDeEmpleado($persona);
            $tt->save();
        }

        // Orden: los trabajadores por código (N01, N02…, N10 después de N09) y al final el staff por nombre.
        TareoTrabajador::where('tareo_id', $this->id)->get()
            ->sortBy(function ($tt) {
                if ($tt->empleado_id) {
                    return [1, $tt->nombre_completo, 0, $tt->codigo];
                }

                return [0, preg_match('/^([A-Z\-]*)(\d+)$/', $tt->codigo, $m) ? $m[1] : $tt->codigo, (int) ($m[2] ?? 0), $tt->codigo];
            })
            ->values()->each(function ($tt, $i) {
                if ($tt->orden !== $i + 1) {
                    $tt->orden = $i + 1;
                    $tt->save();
                }
            });
    }

    private function exigirEditable(): void
    {
        if (! $this->editable()) {
            abort(422, $this->estado === 'cerrado' ? 'El tareo ya está '.mb_strtolower($this->estadoTexto()).': no se puede cambiar.' : 'El tareo está enviado al residente: espera que lo apruebe o lo devuelva.');
        }
    }

    /**
     * Marca una casilla o varios días seguidos de un trabajador.
     *
     * $d = {fecha, dias?=1, leyenda_id, motivo?, hora_entrada?, hora_salida?, horas?}
     * - fecha: del mes del tareo y no futura; los días seguidos tampoco
     *   pueden pasar del mes ni de hoy.
     * - horas: si vienen entrada y salida, se calculan con el turno del
     *   trabajador; si viene «horas», son a mano; si no, las de la leyenda.
     * - una casilla bloqueada (falta improcedente) no se cambia.
     *
     * @return array<int, TareoDia>
     */
    public function marcar(TareoTrabajador $tt, array $d, ?Empleado $quien): array
    {
        $this->exigirEditable();
        abort_unless($tt->tareo_id === $this->id, 404);
        $err = [];
        $fecha = $this->fechaDelMes($d['fecha'] ?? null, 'fecha', $err);
        $dias = $d['dias'] ?? 1;
        if (! is_numeric($dias) || (int) $dias != $dias || (int) $dias < 1 || (int) $dias > self::MAX_DIAS) {
            $err['dias'] = 'La cantidad de días va de 1 a '.self::MAX_DIAS.'.';
            $dias = 1;
        }
        $dias = (int) $dias;
        if ($fecha && ! isset($err['dias'])) {
            $fin = $fecha->addDays($dias - 1);
            if ($fin->gt($this->ultimoDia())) {
                $err['dias'] = "Son demasiados días: pasan del fin de mes ({$this->ultimoDia()->format('d/m/Y')}).";
            } elseif ($fin->gt(self::hoy())) {
                $err['dias'] = 'Son demasiados días: llegan a una fecha que todavía no pasa.';
            }
        }
        $leyenda = RrhhLeyendaTareo::where('empresa_id', $this->empresa_id)->whereKey($d['leyenda_id'] ?? 0)->first();
        if (! $leyenda) {
            $err['leyenda_id'] = 'Elige la letra de la leyenda.';
        } elseif (! $leyenda->activo) {
            $err['leyenda_id'] = "«{$leyenda->descripcion}» está desactivado en la leyenda.";
        }
        $motivo = trim(preg_replace('/\s+/u', ' ', (string) ($d['motivo'] ?? '')));
        if (mb_strlen($motivo) > 500) {
            $err['motivo'] = 'El motivo es muy largo (hasta 500 letras).';
        }
        $entrada = $this->hora($d['hora_entrada'] ?? null, 'hora_entrada', $err);
        $salida = $this->hora($d['hora_salida'] ?? null, 'hora_salida', $err);
        if (($entrada === null) !== ($salida === null) && ! isset($err['hora_entrada'], $err['hora_salida'])) {
            $err[$entrada === null ? 'hora_entrada' : 'hora_salida'] = 'Pon la hora de entrada y la de salida (o ninguna).';
        } elseif ($entrada !== null && $entrada === $salida) {
            $err['hora_salida'] = 'La salida no puede ser igual a la entrada.';
        }
        $manual = null;
        if (array_key_exists('horas', $d) && $d['horas'] !== null && $d['horas'] !== '') {
            $h = is_string($d['horas']) ? str_replace(',', '.', trim($d['horas'])) : $d['horas'];
            if (! is_numeric($h) || (float) $h < 0 || (float) $h > 24 || round((float) $h, 2) != (float) $h) {
                $err['horas'] = 'Las horas van de 0 a 24 (hasta 2 decimales).';
            } else {
                $manual = (float) $h;
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        if ($manual !== null) {
            $horas = $manual;
        } elseif ($entrada !== null) {
            $turno = $tt->trabajador?->rrhh_turno_id ? RrhhTurno::find($tt->trabajador->rrhh_turno_id) : null;
            $horas = RrhhTurno::horasEntre($entrada, $salida, $turno);
        } else {
            $horas = $this->regimen === 'construccion_civil' ? $leyenda->horas_rcc : $leyenda->horas_comun;
        }

        return DB::transaction(function () use ($tt, $fecha, $dias, $leyenda, $motivo, $entrada, $salida, $horas, $manual, $quien) {
            $fechas = collect(range(0, $dias - 1))->map(fn ($i) => $fecha->addDays($i)->toDateString());
            $bloqueadas = TareoDia::where('tareo_trabajador_id', $tt->id)->whereIn('fecha', $fechas)->where('bloqueado', true)->pluck('fecha');
            if ($bloqueadas->isNotEmpty()) {
                throw ValidationException::withMessages(['fecha' => 'El '.$bloqueadas->first()->format('d/m/Y').' tiene una falta declarada improcedente: esa casilla ya no se cambia.']);
            }
            $hechos = [];
            foreach ($fechas as $f) {
                $dia = TareoDia::where('tareo_trabajador_id', $tt->id)->whereDate('fecha', $f)->first() ?? new TareoDia;
                $dia->tareo_trabajador_id = $tt->id;
                $dia->fecha = $f;
                $dia->rrhh_leyenda_tareo_id = $leyenda->id;
                $dia->horas = $horas;
                $dia->hora_entrada = $entrada;
                $dia->hora_salida = $salida;
                $dia->horas_manual = $manual !== null;
                $dia->motivo = $motivo !== '' ? $motivo : null;
                $dia->registrado_por = $quien?->id;
                $dia->registrado_nombre = $quien?->nombre_completo;
                $dia->save();
                $hechos[] = $dia;
            }

            return $hechos;
        });
    }

    /** Deja vacía una casilla (si no está bloqueada ni tiene justificación). */
    public function vaciar(TareoTrabajador $tt, $fecha): void
    {
        $this->exigirEditable();
        abort_unless($tt->tareo_id === $this->id, 404);
        $err = [];
        $f = $this->fechaDelMes($fecha, 'fecha', $err, false);
        if ($err) {
            throw ValidationException::withMessages($err);
        }
        $dia = TareoDia::where('tareo_trabajador_id', $tt->id)->whereDate('fecha', $f)->first();
        if (! $dia) {
            return;
        }
        if ($dia->bloqueado) {
            throw ValidationException::withMessages(['fecha' => 'Esa casilla tiene una falta declarada improcedente: ya no se cambia.']);
        }
        if ($dia->justificacion()->exists()) {
            throw ValidationException::withMessages(['fecha' => 'Esa casilla tiene una justificación del trabajador: cámbiale la letra en lugar de vaciarla.']);
        }
        $dia->delete();
    }

    /**
     * Pone la letra de «día libre» ($leyendaId) en las casillas VACÍAS de los
     * días que los roosters CERRADOS de este proyecto y régimen marcan como
     * libres (letras que «cuentan como libre»), desde el inicio del mes hasta
     * hoy. Devuelve cuántas casillas llenó.
     */
    public function aplicarRooster($leyendaId, ?Empleado $quien): int
    {
        abort_if($this->esCorporativo(), 422, 'La oficina central no tiene rooster.');
        $this->exigirEditable();
        $leyenda = RrhhLeyendaTareo::where('empresa_id', $this->empresa_id)->where('activo', true)->whereKey($leyendaId ?? 0)->first();
        if (! $leyenda) {
            throw ValidationException::withMessages(['leyenda_id' => 'Elige la letra de día libre de la leyenda.']);
        }
        $desde = $this->primerDia()->toDateString();
        $hasta = $this->ultimoDia()->min(self::hoy())->toDateString();
        if ($hasta < $desde) {
            return 0;
        }
        $libres = RrhhLeyendaRooster::where('empresa_id', $this->empresa_id)->where('cuenta', 'libre')->pluck('id');
        $dias = RoosterDia::whereIn('rrhh_leyenda_rooster_id', $libres)
            ->whereBetween('fecha', [$desde, $hasta])
            ->whereHas('trabajador.rooster', fn ($q) => $q->where('proyecto_id', $this->proyecto_id)->where('regimen', $this->regimen)->where('estado', 'cerrado'))
            ->with('trabajador.rooster')->get();
        $horas = $this->regimen === 'construccion_civil' ? $leyenda->horas_rcc : $leyenda->horas_comun;
        $n = 0;
        DB::transaction(function () use ($dias, $leyenda, $horas, $quien, &$n) {
            $tts = TareoTrabajador::where('tareo_id', $this->id)->get()->keyBy('trabajador_id');
            $ocupadas = TareoDia::whereIn('tareo_trabajador_id', $tts->pluck('id'))->get()->map(fn ($d) => $d->tareo_trabajador_id.'|'.$d->fecha->toDateString())->flip();
            foreach ($dias as $rd) {
                $tt = $tts->get($rd->trabajador->trabajador_id);
                $fecha = $rd->fecha->toDateString();
                if (! $tt || isset($ocupadas[$tt->id.'|'.$fecha])) {
                    continue;
                }
                $d = new TareoDia;
                $d->tareo_trabajador_id = $tt->id;
                $d->fecha = $fecha;
                $d->rrhh_leyenda_tareo_id = $leyenda->id;
                $d->horas = $horas;
                $d->motivo = 'ROOSTER DEL '.implode('/', array_reverse(explode('-', $rd->trabajador->rooster->desdeTexto())));
                $d->registrado_por = $quien?->id;
                $d->registrado_nombre = $quien?->nombre_completo;
                $d->save();
                $ocupadas[$tt->id.'|'.$fecha] = true;
                $n++;
            }
        });

        return $n;
    }

    /**
     * El tareo para mostrar: días del mes, leyenda y, por trabajador, sus
     * casillas (fecha => abreviatura, horas, motivo…), el conteo de días por
     * ítem de la leyenda, horas trabajadas, proyectadas y sobrantes.
     */
    public function resumen(): array
    {
        $leyenda = RrhhLeyendaTareo::where('empresa_id', $this->empresa_id)->orderBy('orden')->orderBy('id')->get()->keyBy('id');
        $horasMes = $this->horasMes();
        $filas = TareoTrabajador::where('tareo_id', $this->id)->orderBy('orden')->orderBy('codigo')
            ->with(['dias' => fn ($q) => $q->orderBy('fecha')->with('justificacion'), 'comentarios'])->get();

        return [
            'id' => $this->id,
            'proyecto_id' => $this->proyecto_id,
            'corporativo' => $this->esCorporativo(),
            'anio' => $this->anio,
            'mes' => $this->mes,
            'regimen' => $this->regimen,
            'regimen_texto' => self::REGIMENES[$this->regimen],
            'estado' => $this->estado,
            'estado_texto' => $this->estadoTexto(),
            'editable' => $this->editable(),
            'dias_mes' => $this->ultimoDia()->day,
            'horas_mes' => $horasMes,
            'leyenda' => $leyenda->values()->map(fn ($l) => $l->paraLista())->all(),
            'elaborado' => $this->elaborado_en ? ['nombre' => $this->elaborado_nombre, 'cargo' => $this->elaborado_cargo, 'en' => $this->elaborado_en->toIso8601String()] : null,
            'aprobado' => $this->aprobado_en ? ['nombre' => $this->aprobado_nombre, 'cargo' => $this->aprobado_cargo, 'en' => $this->aprobado_en->toIso8601String()] : null,
            'devuelto' => $this->devuelto_en ? ['nombre' => $this->devuelto_nombre, 'motivo' => $this->motivo_devolucion, 'en' => $this->devuelto_en->toIso8601String()] : null,
            'trabajadores' => $filas->values()->map(function ($tt, $i) use ($leyenda, $horasMes) {
                $conteo = [];
                $horas = 0.0;
                $dias = [];
                foreach ($tt->dias as $d) {
                    $conteo[$d->rrhh_leyenda_tareo_id] = ($conteo[$d->rrhh_leyenda_tareo_id] ?? 0) + 1;
                    $horas += $d->horas;
                    $dias[$d->fecha->toDateString()] = [
                        'leyenda_id' => $d->rrhh_leyenda_tareo_id,
                        'abreviatura' => $leyenda->get($d->rrhh_leyenda_tareo_id)?->abreviatura,
                        'horas' => $d->horas,
                        'hora_entrada' => $d->hora_entrada ? substr($d->hora_entrada, 0, 5) : null,
                        'hora_salida' => $d->hora_salida ? substr($d->hora_salida, 0, 5) : null,
                        'horas_manual' => $d->horas_manual,
                        'motivo' => $d->motivo,
                        'bloqueado' => $d->bloqueado,
                        'justificacion' => $d->justificacion?->estado,
                    ];
                }
                $horas = round($horas, 2);

                return [
                    'id' => $tt->id,
                    'item' => $i + 1,
                    'trabajador_id' => $tt->trabajador_id,
                    'empleado_id' => $tt->empleado_id, // staff
                    'codigo' => $tt->codigo,
                    'nombre_completo' => $tt->nombre_completo,
                    'dni' => $tt->dni,
                    'cargo' => $tt->cargo,
                    'categoria' => $tt->categoria,
                    'tipo_trabajador' => $tt->tipo_trabajador,
                    'dias' => $dias,
                    'conteo' => $conteo,
                    'horas_trabajadas' => $horas,
                    'horas_proyectadas' => $horasMes,
                    'horas_sobrantes' => round($horasMes - $horas, 2),
                    'comentarios' => $tt->comentarios->mapWithKeys(fn ($c) => [$c->tipo => ['texto' => $c->texto, 'autor' => $c->autor_nombre, 'en' => $c->updated_at?->toIso8601String()]])->all(),
                ];
            })->all(),
        ];
    }

    // ── Enviar, aprobar, devolver ──

    /** Cargo que se firma: el nombre del área del lugar (p. ej. «Recursos humanos»). */
    private static function cargoDe(?Empleado $e): ?string
    {
        return $e?->area?->nombre;
    }

    /**
     * RRHH lo envía al Residente de obra (abierto o devuelto → enviado).
     * Queda firmado como «Elaborado por» y ya no se cambia hasta que lo devuelvan.
     */
    public function enviar(?Empleado $quien): void
    {
        abort_if($this->esCorporativo(), 422, 'El tareo corporativo no se envía: lo cierra el administrador corporativo.');
        $this->exigirEditable();
        $this->exigirGente('enviar');
        $this->estado = 'enviado';
        $this->firmarElaborado($quien);
        $this->save();
    }

    /**
     * El administrador corporativo cierra el mes de la oficina central
     * (abierto → cerrado): firma como elaborado y como cerrado, se fijan las
     * horas proyectadas y ya nadie lo cambia.
     */
    public function cerrarCorporativo(Empleado $quien): void
    {
        abort_unless($this->esCorporativo(), 422, 'El tareo de un proyecto lo aprueba y cierra el Residente de obra.');
        $this->exigirEditable();
        $this->exigirGente('cerrar');
        $this->firmarElaborado($quien);
        $this->firmarCierre($quien);
        $this->save();
    }

    private function exigirGente(string $para): void
    {
        if (! TareoTrabajador::where('tareo_id', $this->id)->exists()) {
            throw ValidationException::withMessages(['tareo' => "El tareo no tiene trabajadores: no hay nada que $para."]);
        }
    }

    private function firmarElaborado(?Empleado $quien): void
    {
        $this->elaborado_por = $quien?->id;
        $this->elaborado_nombre = $quien?->nombre_completo;
        $this->elaborado_cargo = self::cargoDe($quien);
        $this->elaborado_en = now();
    }

    private function firmarCierre(Empleado $quien): void
    {
        $this->horas_mes = $this->horasMes();
        $this->estado = 'cerrado';
        $this->aprobado_por = $quien->id;
        $this->aprobado_nombre = $quien->nombre_completo;
        $this->aprobado_cargo = self::cargoDe($quien);
        $this->aprobado_en = now();
    }

    private function exigirEnviado(): void
    {
        if ($this->estado !== 'enviado') {
            abort(422, $this->estado === 'cerrado' ? 'El tareo ya está aprobado y cerrado.' : 'Recursos Humanos todavía no envía el tareo.');
        }
    }

    /**
     * El Residente lo aprueba (enviado → cerrado): queda firmado como
     * «Aprobado por», se fijan las horas proyectadas del mes y ya nadie lo cambia.
     */
    public function aprobar(Empleado $quien): void
    {
        $this->exigirEnviado();
        $this->firmarCierre($quien);
        $this->save();
    }

    /** El Residente lo devuelve con un motivo (enviado → devuelto): RRHH corrige y vuelve a enviar. */
    public function devolver(Empleado $quien, $motivo): void
    {
        $this->exigirEnviado();
        $motivo = trim(preg_replace('/\s+/u', ' ', (string) $motivo));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe por qué lo devuelves.']);
        }
        if (mb_strlen($motivo) > 500) {
            throw ValidationException::withMessages(['motivo' => 'El motivo es muy largo (hasta 500 letras).']);
        }
        $this->estado = 'devuelto';
        $this->devuelto_nombre = $quien->nombre_completo;
        $this->devuelto_en = now();
        $this->motivo_devolucion = $motivo;
        $this->save();
    }

    // ── Comentarios de Producción y del Residente ──

    /**
     * Deja (o cambia) el comentario de Producción o del Residente sobre un
     * trabajador. Texto vacío = se quita. Se puede hasta que el tareo se cierra.
     */
    public function comentar(TareoTrabajador $tt, string $tipo, $texto, Empleado $quien): ?TareoComentario
    {
        abort_unless($tt->tareo_id === $this->id, 404);
        abort_unless(isset(TareoComentario::TIPOS[$tipo]), 422, 'Tipo de comentario no válido.');
        abort_if($this->estado === 'cerrado', 422, 'El tareo ya está aprobado y cerrado: no se puede comentar.');
        $texto = trim(preg_replace('/[ \t]+/u', ' ', (string) $texto));
        if (mb_strlen($texto) > 1000) {
            throw ValidationException::withMessages(['texto' => 'El comentario es muy largo (hasta 1000 letras).']);
        }
        $c = TareoComentario::where('tareo_trabajador_id', $tt->id)->where('tipo', $tipo)->first();
        if ($texto === '') {
            $c?->delete();

            return null;
        }
        $c ??= new TareoComentario;
        $c->tareo_trabajador_id = $tt->id;
        $c->tipo = $tipo;
        $c->texto = $texto;
        $c->autor_empleado_id = $quien->id;
        $c->autor_nombre = $quien->nombre_completo;
        $c->save();

        return $c;
    }

    // ── Plazo para justificar una falta ──

    /**
     * Último día en que el trabajador puede justificar la falta del día
     * $fecha: N días hábiles (lunes a sábado, sin los feriados de la
     * empresa) contados desde el día siguiente. N = plazo de la configuración.
     */
    public static function limiteJustificacion(int $empresaId, CarbonImmutable|string $fecha): CarbonImmutable
    {
        $plazo = (int) (RrhhConfiguracion::where('empresa_id', $empresaId)->value('plazo_justificacion') ?? 3);
        $dia = CarbonImmutable::parse($fecha, self::ZONA)->startOfDay();
        $feriados = RrhhFeriado::where('empresa_id', $empresaId)->whereBetween('fecha', [$dia->toDateString(), $dia->addDays($plazo * 3 + 30)->toDateString()])
            ->pluck('fecha')->map(fn ($f) => $f->toDateString())->flip();
        $contados = 0;
        while ($contados < $plazo) {
            $dia = $dia->addDay();
            if ($dia->dayOfWeekIso !== 7 && ! isset($feriados[$dia->toDateString()])) {
                $contados++;
            }
        }

        return $dia;
    }

    /** ¿Todavía está a tiempo de justificar la falta de ese día? */
    public static function aTiempoDeJustificar(int $empresaId, CarbonImmutable|string $fecha): bool
    {
        return self::hoy()->lte(self::limiteJustificacion($empresaId, $fecha));
    }

    // ── Ayudas ──

    /** Una fecha Y-m-d dentro del mes del tareo y, si $noFutura, no posterior a hoy. */
    private function fechaDelMes($v, string $campo, array &$err, bool $noFutura = true): ?CarbonImmutable
    {
        $v = trim((string) ($v ?? ''));
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $err[$campo] = 'La fecha no es válida.';

            return null;
        }
        $f = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, self::ZONA);
        if ($f->lt($this->primerDia()) || $f->gt($this->ultimoDia())) {
            $err[$campo] = 'La fecha no es de este mes del tareo.';

            return null;
        }
        if ($noFutura && $f->gt(self::hoy())) {
            $err[$campo] = 'No se puede tarear un día que todavía no pasa.';

            return null;
        }

        return $f;
    }

    /** «7:05», «07:05» o «07:05:00» → «07:05»; vacío → null. */
    private function hora($v, string $campo, array &$err): ?string
    {
        $v = trim((string) ($v ?? ''));
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $v, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            $err[$campo] = 'La hora no es válida (ejemplo: 07:30).';

            return null;
        }

        return str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2];
    }
}
