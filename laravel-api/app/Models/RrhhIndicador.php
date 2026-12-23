<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Indicador con que se evalúa la conducta del personal de obra (PROACTIVO,
 * ACTITUD…). La lista la edita Recursos Humanos (RrhhConfiguracion); lo usa
 * AccionTrabajador.
 */
class RrhhIndicador extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_indicadores';

    protected $fillable = [];

    /** De la hoja del usuario. */
    public const INICIALES = ['PROACTIVO', 'TRABAJO EN EQUIPO', 'ACTITUD', 'RESPONSABILIDAD', 'CUMPLIMIENTO', 'DESEMPEÑO'];

    /** Leyenda del puntaje. */
    public const PUNTAJES = [1 => 'Muy malo', 2 => 'Malo', 3 => 'Regular', 4 => 'Bueno', 5 => 'Excelente'];

    /** Hasta este puntaje el tipo es NEGATIVO; de ahí en adelante, POSITIVO. */
    public const MAX_NEGATIVO = 2;

    public const TIPOS = ['positivo' => 'Positivo', 'negativo' => 'Negativo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public static function tipoDe(int $puntaje): string
    {
        return $puntaje <= self::MAX_NEGATIVO ? 'negativo' : 'positivo';
    }

    /** La leyenda para las pantallas. @return array<int, array{puntaje: int, texto: string, tipo: string, tipo_texto: string}> */
    public static function leyenda(): array
    {
        return collect(self::PUNTAJES)->map(fn ($texto, $p) => [
            'puntaje' => $p, 'texto' => $texto, 'tipo' => self::tipoDe($p), 'tipo_texto' => self::TIPOS[self::tipoDe($p)],
        ])->values()->all();
    }

    /** Carga los indicadores de la hoja si la empresa todavía no tiene ninguno. */
    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => $nombre) {
            $x = new static;
            $x->empresa_id = $empresaId;
            $x->orden = $i + 1;
            $x->nombre = $nombre;
            $x->activo = true;
            $x->save();
        }
    }

    /** ¿Alguna acción lo usa (aunque esté borrada)? Entonces no se borra: se desactiva. */
    public function enUso(): bool
    {
        return AccionTrabajador::withTrashed()->where('rrhh_indicador_id', $this->id)->exists();
    }

    public function paraLista(): array
    {
        return ['id' => $this->id, 'nombre' => $this->nombre, 'activo' => $this->activo];
    }
}
