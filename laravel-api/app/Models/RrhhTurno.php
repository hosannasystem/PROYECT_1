<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Horario de trabajo (turno) de un PROYECTO: DÍA 07:00–18:00 con refrigerio
 * y almuerzo… Cada trabajador tiene su turno. Con él se calculan las horas
 * de un día cuando RRHH cambia la hora de entrada o de salida:
 * salida − entrada − (la parte del refrigerio y del almuerzo que cae dentro).
 * Si la salida es menor que el ingreso, el turno pasa la medianoche.
 */
class RrhhTurno extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_turnos';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /** «07:00:00» → minutos desde la medianoche. */
    public static function minutos(?string $hora): ?int
    {
        if ($hora === null || ! preg_match('/^(\d{1,2}):(\d{2})/', $hora, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /**
     * Horas trabajadas entre $entrada y $salida («HH:MM»), restando el
     * refrigerio y el almuerzo de $turno (solo lo que cae dentro), redondeado
     * a 2 decimales. Sin turno, solo la diferencia. Si la salida es menor o
     * igual que la entrada, se entiende que pasó la medianoche.
     */
    public static function horasEntre(string $entrada, string $salida, ?self $turno = null): float
    {
        $e = self::minutos($entrada);
        $s = self::minutos($salida);
        if ($s <= $e) {
            $s += 24 * 60;
        }
        $total = $s - $e;
        if ($turno) {
            foreach ([['refrigerio_inicio', 'refrigerio_fin'], ['almuerzo_inicio', 'almuerzo_fin']] as [$ini, $fin]) {
                $a = self::minutos($turno->$ini);
                $b = self::minutos($turno->$fin);
                if ($a === null || $b === null) {
                    continue;
                }
                if ($b <= $a) {
                    $b += 24 * 60;
                }
                // La pausa puede caer el mismo día o, en turnos de noche, después de la medianoche.
                foreach ([0, 24 * 60] as $corrimiento) {
                    $cruce = min($s, $b + $corrimiento) - max($e, $a + $corrimiento);
                    if ($cruce > 0) {
                        $total -= $cruce;
                    }
                }
            }
        }

        return round(max(0, $total) / 60, 2);
    }

    /** Horas de un día completo del turno (ingreso a salida sin las pausas). */
    public function horasDelTurno(): float
    {
        return self::horasEntre(substr($this->ingreso, 0, 5), substr($this->salida, 0, 5), $this);
    }

    /** ¿Algún trabajador lo tiene? Entonces no se borra: se desactiva. */
    public function enUso(): bool
    {
        return Trabajador::where('rrhh_turno_id', $this->id)->exists();
    }

    public function paraLista(): array
    {
        $h = fn ($v) => $v ? substr($v, 0, 5) : null;

        return [
            'id' => $this->id,
            'proyecto_id' => $this->proyecto_id,
            'nombre' => $this->nombre,
            'ingreso' => $h($this->ingreso),
            'salida' => $h($this->salida),
            'refrigerio_inicio' => $h($this->refrigerio_inicio),
            'refrigerio_fin' => $h($this->refrigerio_fin),
            'almuerzo_inicio' => $h($this->almuerzo_inicio),
            'almuerzo_fin' => $h($this->almuerzo_fin),
            'horas' => $this->horasDelTurno(),
            'activo' => $this->activo,
        ];
    }
}
