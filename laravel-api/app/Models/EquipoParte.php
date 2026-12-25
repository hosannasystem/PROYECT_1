<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Parte de equipo diario: uno por equipo, fecha y turno. Reglas en PartesEquipos. */
class EquipoParte extends Model
{
    use PerteneceAEmpresa;

    public const SITUACIONES = [
        'sin_terminar' => 'Sin terminar', 'por_aceptar' => 'Por aceptar', 'observado' => 'Observado', 'por_aprobar' => 'Por aprobar', 'aprobado' => 'Aprobado',
    ];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'lectura_inicial' => 'float', 'lectura_final' => 'float', 'realizado_en' => 'datetime',
            'digitado_en' => 'datetime', 'aprobado_en' => 'datetime', 'observado' => 'boolean', 'paso' => 'integer', 'version' => 'integer'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(EquipoAsignacion::class, 'equipo_asignacion_id');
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

    public function situacion(): string
    {
        return match (true) {
            $this->aprobado_en !== null => 'aprobado',
            $this->realizado_en !== null => 'por_aprobar',
            $this->digitado_en !== null => 'por_aceptar',
            $this->observado => 'observado',
            default => 'sin_terminar',
        };
    }

    /** Los que aprueban, en orden: los de su opción o, si nadie aprobó aún, los que valen hoy en el proyecto. */
    public function pasos(?array $delProyecto = null): array
    {
        return $this->opcion ? EquipoFlujo::OPCIONES[$this->opcion] : ($delProyecto ?? EquipoFlujo::pasos($this->proyecto));
    }

    /** A quién le toca aprobar ahora; null si a nadie (o si el gerente no lo configuró). */
    public function esperaA(?array $delProyecto = null): ?string
    {
        return $this->situacion() === 'por_aprobar' ? ($this->pasos($delProyecto)[$this->paso] ?? null) : null;
    }

    public function exigirVersion(mixed $version): void
    {
        if (! is_numeric($version) || (int) $version !== $this->version) {
            throw ValidationException::withMessages(['parte' => 'Otra persona cambió este parte mientras lo tenías abierto. Recarga la página.']);
        }
    }

    public function scopeDeCuenta(Builder $q, CuentaTrabajador $cuenta): Builder
    {
        return $q->where('empresa_id', $cuenta->empresa_id)->whereHas('asignacion', fn ($a) => $a->deCuenta($cuenta));
    }

    /** Km (u horas) que marcó en el turno. */
    public function total(): ?float
    {
        return $this->lectura_inicial === null || $this->lectura_final === null ? null : round($this->lectura_final - $this->lectura_inicial, 2);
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
        $espera = $this->esperaA($pasos);

        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'tipo' => $this->tipo,
            'fecha' => $this->fecha->toDateString(),
            'turno' => EquipoAsignacion::TURNOS[$this->turno],
            'equipo' => $this->equipo_nombre,
            'codigo' => $this->equipo_codigo,
            'total' => $this->total(),
            'terminado' => $this->realizado_en !== null,
            'operador' => $this->operador,
            'proyecto' => ['codigo' => $this->proyecto->codigo, 'nombre' => $this->proyecto->nombre],
            'estado' => $this->estado,
            'situacion' => $this->situacion(),
            'situacion_texto' => self::SITUACIONES[$this->situacion()],
            'espera_a' => $espera ? EquipoFlujo::APRUEBAN[$espera] : null,
        ];
    }

    /** La hoja completa. */
    public function hoja(): array
    {
        $anterior = self::anterior($this->equipo_id, $this->fecha->toDateString(), $this->turno);

        return $this->resumen() + [
            'version' => $this->version,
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
            'tiempos' => $this->tiempos->map(fn ($t) => ['id' => $t->equipo_tiempo_id] + $t->only(['grupo', 'codigo', 'nombre', 'minutos'])),
            'estado_nombre' => $this->estado === EquipoTiempo::TRABAJANDO ? 'TRABAJANDO' : $this->tiempos->firstWhere('codigo', $this->estado)?->nombre,
            'observaciones' => $this->observaciones,
            'realizado' => $this->realizado_en ? ['nombre' => $this->realizado_nombre, 'cargo' => $this->realizado_cargo, 'en' => $this->realizado_en->toIso8601String()] : null,
            'digitado' => $this->digitado_nombre ? ['nombre' => $this->digitado_nombre, 'en' => $this->digitado_en?->toIso8601String()] : null,
            'aceptado_nombre' => $this->aceptado_nombre,
            'corregible' => $this->paso === 0,
            'firmas' => $this->firmas(),
            // Las devoluciones, la última primero.
            'devoluciones' => $this->aprobaciones->where('decision', 'observado')->reverse()->values()
                ->map(fn ($x) => ['rol' => EquipoFlujo::APRUEBAN[$x->rol], 'nombre' => $x->nombre, 'motivo' => $x->motivo, 'en' => $x->created_at->toIso8601String()]),
        ];
    }

    /** Quiénes aprueban y quiénes ya lo hicieron. */
    private function firmas(): array
    {
        $hechas = $this->aprobaciones->where('decision', 'aprobado')->where('anulada', false)->keyBy('rol');

        return array_map(fn ($rol) => [
            'rol' => EquipoFlujo::APRUEBAN[$rol],
            'nombre' => $hechas->get($rol)?->nombre,
            'en' => $hechas->get($rol)?->created_at->toIso8601String(),
        ], $this->pasos());
    }
}
