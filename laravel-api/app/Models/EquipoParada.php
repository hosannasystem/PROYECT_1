<?php

namespace App\Models;

use App\Models\Concerns\HojaAprobable;
use App\Models\Concerns\PerteneceAEmpresa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hoja de parada de equipo. Sin fin = el equipo sigue parado. Reglas en ParadasEquipos. */
class EquipoParada extends Model
{
    use HojaAprobable, PerteneceAEmpresa;

    public const SITUACIONES = [
        'sin_terminar' => 'Sin terminar', 'por_aceptar' => 'Por aceptar', 'observado' => 'Observada', 'por_aprobar' => 'Por aprobar', 'aprobado' => 'Aprobada',
    ];

    public const LLAVE = 'parada';

    public const ESTE = 'Esta hoja';

    public const O = 'a';

    public const MOTIVOS = ['mecanica' => 'MECÁNICA', 'seguridad' => 'SEGURIDAD', 'combustible' => 'COMBUSTIBLE', 'otro' => 'OTRO'];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'dia' => 'date:Y-m-d', 'inicio' => 'datetime', 'fin' => 'datetime', 'realizado_en' => 'datetime',
            'digitado_en' => 'datetime', 'aprobado_en' => 'datetime', 'observado' => 'boolean', 'paso' => 'integer', 'version' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(EquipoParadaItem::class)->orderBy('orden');
    }

    public function accesorios(): HasMany
    {
        return $this->hasMany(EquipoParadaAccesorio::class)->orderBy('orden');
    }

    public function aprobaciones(): HasMany
    {
        return $this->hasMany(EquipoParadaAprobacion::class)->orderBy('id');
    }

    /** @return list<string> */
    public function motivos(): array
    {
        return array_values(array_filter(array_keys(self::MOTIVOS), fn ($m) => $this->{"motivo_$m"}));
    }

    /** «MECÁNICA, OTRO: LLUVIA» */
    public function motivosTexto(): string
    {
        return implode(', ', array_map(fn ($m) => self::MOTIVOS[$m].($m === 'otro' ? ": {$this->motivo_detalle}" : ''), $this->motivos()));
    }

    /** Hora de Lima: «2026-12-25 06:03». */
    public static function hora(?CarbonInterface $t): ?string
    {
        return $t?->copy()->setTimezone(EstadoPersonal::ZONA)->format('Y-m-d H:i');
    }

    /** Para avisar que el equipo está parado. */
    public function aviso(): array
    {
        return ['id' => $this->id, 'numero' => $this->numero, 'inicio' => self::hora($this->inicio), 'motivos' => $this->motivosTexto()];
    }

    /** Fila de la lista. */
    public function resumen(?array $pasos = null): array
    {
        return $this->aviso() + [
            'fecha' => $this->fecha->toDateString(),
            'tipo' => $this->tipo,
            'equipo' => $this->equipo_nombre,
            'codigo' => $this->equipo_codigo,
            'operador' => $this->operador,
            'proyecto' => ['codigo' => $this->proyecto->codigo, 'nombre' => $this->proyecto->nombre],
            'fin' => self::hora($this->fin),
            'minutos' => $this->fin ? (int) $this->inicio->diffInMinutes($this->fin) : null,
            'items_total' => $this->items->count(),
            'items_solucionados' => $this->items->whereNotNull('solucion')->count(),
        ] + $this->resumenAprobacion($pasos);
    }

    /** La hoja completa. */
    public function hoja(): array
    {
        return $this->resumen() + $this->hojaAprobacion() + [
            'motivos_lista' => $this->motivos(),
            'motivo_detalle' => $this->motivo_detalle,
            'comentario' => $this->comentario,
            'items' => $this->items->map(fn ($i) => $i->only(['id', 'descripcion', 'salida', 'entrada', 'solucion', 'solucion_nombre']) + ['solucion_en' => $i->solucion_en?->toIso8601String()]),
            'accesorios' => $this->accesorios->map->only(['id', 'descripcion', 'cantidad', 'sale']),
            'ahora' => self::hora(now()),
        ];
    }
}
