<?php

namespace App\Models;

use App\Models\Concerns\HojaAprobable;
use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\FrentesOperadores;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Parte de equipo diario: uno por equipo, fecha y turno. Reglas en PartesEquipos. */
class EquipoParte extends Model
{
    use HojaAprobable, PerteneceAEmpresa;

    public const SITUACIONES = [
        'sin_terminar' => 'Sin terminar', 'por_aceptar' => 'Por aceptar', 'observado' => 'Observado', 'por_aprobar' => 'Por aprobar', 'aprobado' => 'Aprobado',
    ];

    public const LLAVE = 'parte';

    public const ESTE = 'Este parte';

    public const O = 'o';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'lectura_inicial' => 'float', 'lectura_final' => 'float', 'realizado_en' => 'datetime',
            'digitado_en' => 'datetime', 'aprobado_en' => 'datetime', 'observado' => 'boolean', 'paso' => 'integer', 'version' => 'integer', 'asignadas' => 'array'];
    }

    public function viajes(): HasMany
    {
        return $this->hasMany(EquipoParteViaje::class)->orderBy('orden');
    }

    public function abastecimientos(): HasMany
    {
        return $this->hasMany(EquipoParteAbastecimiento::class)->orderBy('orden');
    }

    public function actividades(): HasMany
    {
        return $this->hasMany(EquipoParteActividad::class)->orderBy('orden');
    }

    public function tiempos(): HasMany
    {
        return $this->hasMany(EquipoParteTiempo::class)->orderBy('orden');
    }

    public function aprobaciones(): HasMany
    {
        return $this->hasMany(EquipoParteAprobacion::class)->orderBy('id');
    }

    /** Km (u horas) que marcó en el turno. */
    public function total(): ?float
    {
        return $this->lectura_inicial === null || $this->lectura_final === null ? null : round($this->lectura_final - $this->lectura_inicial, 2);
    }

    /** Lo que Producción le asignó ese día; al terminar el parte queda como estaba. */
    public function horasAsignadas(): array
    {
        return $this->realizado_en || $this->digitado_en ? $this->asignadas ?? [] : FrentesOperadores::horasDe($this->asignacion, $this->fecha->toDateString());
    }

    /**
     * Horas asignadas contra trabajadas. El tiempo muerto con el motor
     * encendido se resta del horómetro; con el motor apagado no, porque el
     * horómetro no avanzó. En los livianos no hay horómetro.
     */
    public function resumenHoras(): array
    {
        $detalle = $this->horasAsignadas();
        $asignadas = $detalle === [] ? null : round(array_sum(array_column($detalle, 'horas')), 2);
        $encendido = round($this->tiempos->sum(fn ($t) => EquipoParteTiempo::encendido($t->tramos)), 2);
        $productivas = $this->tipo !== 'pesado' || $this->total() === null ? null : round($this->total() - $encendido, 2);

        return [
            'detalle' => $detalle, 'asignadas' => $asignadas, 'encendido' => $encendido,
            'apagado' => round($this->tiempos->sum(fn ($t) => $t->apagado()) / 60, 2),
            'productivas' => $productivas,
            'diferencia' => $asignadas === null || $productivas === null ? null : round($productivas - $asignadas, 2),
        ];
    }

    /** Lo último que marcó el equipo antes de esa fecha y turno. */
    public static function anterior(int $equipoId, string $fecha, string $turno): ?self
    {
        // «dia» va antes que «noche», también en orden alfabético.
        return self::where('equipo_id', $equipoId)->whereNotNull('lectura_final')->whereRaw('(fecha, turno) < (?::date, ?)', [$fecha, $turno])
            ->orderByDesc('fecha')->orderByDesc('turno')->first();
    }

    /** Fila de la lista. */
    public function resumen(?array $pasos = null): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'tipo' => $this->tipo,
            'fecha' => $this->fecha->toDateString(),
            'turno' => EquipoAsignacion::TURNOS[$this->turno],
            'equipo' => $this->equipo_nombre,
            'codigo' => $this->equipo_codigo,
            'total' => $this->total(),
            'operador' => $this->operador,
            'proyecto' => ['codigo' => $this->proyecto->codigo, 'nombre' => $this->proyecto->nombre],
            'estado' => $this->estado,
        ] + $this->resumenAprobacion($pasos);
    }

    /** La hoja completa. */
    public function hoja(): array
    {
        $anterior = self::anterior($this->equipo_id, $this->fecha->toDateString(), $this->turno);

        return $this->resumen() + $this->hojaAprobacion() + [
            'lectura_inicial' => $this->lectura_inicial,
            'lectura_final' => $this->lectura_final,
            'anterior' => $anterior ? ['numero' => $anterior->numero, 'lectura' => $anterior->lectura_final] : null,
            'combustible' => [
                'inicio_galon' => $this->combustible_inicio_galon, 'inicio_tablero' => $this->combustible_inicio_tablero,
                'final_galon' => $this->combustible_final_galon, 'final_tablero' => $this->combustible_final_tablero,
            ],
            'abastecimientos' => $this->abastecimientos->map(fn ($a) => $a->only(['unidad', 'cantidad', 'interno', 'externo', 'vale']) + ['fecha' => $a->fecha->toDateString()]),
            'viajes' => $this->viajes->map->only(['descripcion', 'origen', 'destino', 'km', 'viajes']),
            'actividades' => $this->actividades->map(fn ($a) => ['id' => $a->control_actividad_id] + $a->only(['grupo', 'codigo', 'nombre', 'minutos'])),
            'tiempos' => $this->tiempos->map(fn ($t) => ['id' => $t->equipo_tiempo_id] + $t->only(['grupo', 'codigo', 'nombre', 'minutos']) + ['tramos' => $t->tramos ?? [], 'apagado' => $t->apagado()]),
            'horas' => $this->resumenHoras(),
            'estado_nombre' => $this->estado === EquipoTiempo::TRABAJANDO ? 'TRABAJANDO' : $this->tiempos->firstWhere('codigo', $this->estado)?->nombre,
            'observaciones' => $this->observaciones,
        ];
    }
}
