<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Rooster (régimen de días) de la empresa: 14x7 = 14 días de trabajo y 7
 * libres; 5x2 = 5 y 2. Día de salida y de retorno (1 = lunes … 7 =
 * domingo) son informativos. A cada trabajador se le asigna uno con el día
 * en que empezó su ciclo (primer día de trabajo): con eso el tareo propone
 * los «DL» (días libres).
 */
class RrhhRooster extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_roosters';

    protected $fillable = [];

    public const DIAS_SEMANA = [1 => 'LUNES', 2 => 'MARTES', 3 => 'MIÉRCOLES', 4 => 'JUEVES', 5 => 'VIERNES', 6 => 'SÁBADO', 7 => 'DOMINGO'];

    /** Del modelo del usuario: [nombre, días de trabajo, días libres, día de salida, día de retorno]. */
    public const INICIALES = [
        ['14X7', 14, 7, 2, 4],
        ['5X2', 5, 2, 5, 1],
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'dias_trabajo' => 'integer', 'dias_libres' => 'integer', 'dia_salida' => 'integer', 'dia_retorno' => 'integer'];
    }

    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => [$nombre, $trabajo, $libres, $salida, $retorno]) {
            $r = new static;
            $r->empresa_id = $empresaId;
            $r->orden = $i + 1;
            $r->nombre = $nombre;
            $r->dias_trabajo = $trabajo;
            $r->dias_libres = $libres;
            $r->dia_salida = $salida;
            $r->dia_retorno = $retorno;
            $r->activo = true;
            $r->save();
        }
    }

    /**
     * ¿Ese día le toca libre? El ciclo empieza en $inicio (primer día de
     * trabajo): los primeros dias_trabajo se trabaja y los dias_libres
     * siguientes son libres; luego se repite. Antes de $inicio: no se sabe.
     */
    public function esLibre(\DateTimeInterface|string $inicio, \DateTimeInterface|string $dia): bool
    {
        // Solo cuenta la fecha (sin hora ni zona): así no se corre un día.
        $fecha = fn ($v) => CarbonImmutable::parse($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : substr((string) $v, 0, 10), 'UTC');
        $inicio = $fecha($inicio);
        $dia = $fecha($dia);
        if ($this->dias_libres < 1 || $dia->lt($inicio)) {
            return false;
        }
        $ciclo = $this->dias_trabajo + $this->dias_libres;

        return ((int) $inicio->diffInDays($dia)) % $ciclo >= $this->dias_trabajo;
    }

    /** ¿Algún trabajador lo tiene? Entonces no se borra: se desactiva. */
    public function enUso(): bool
    {
        return Trabajador::where('rrhh_rooster_id', $this->id)->exists();
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'dias_trabajo' => $this->dias_trabajo,
            'dias_libres' => $this->dias_libres,
            'dia_salida' => $this->dia_salida,
            'dia_retorno' => $this->dia_retorno,
            'activo' => $this->activo,
        ];
    }
}
