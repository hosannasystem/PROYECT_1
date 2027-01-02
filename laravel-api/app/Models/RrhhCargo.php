<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Cargo que se elige en «Trabajadores de obra» y al aprobar un registro
 * (OPERARIO, PEÓN, SOLDADOR…). La lista la edita Recursos Humanos. El
 * trabajador guarda el NOMBRE del cargo (así lo copian tareos y planillas);
 * si se corrige en la lista, se corrige en sus trabajadores.
 *
 * No es la categoría (RrhhCategoria), que solo usa construcción civil.
 */
class RrhhCargo extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_cargos';

    protected $fillable = [];

    public const INICIALES = ['OPERARIO', 'OFICIAL', 'PEÓN', 'SOLDADOR'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Carga los primeros cargos si la empresa todavía no tiene ninguno. */
    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => $nombre) {
            $c = new static;
            $c->empresa_id = $empresaId;
            $c->orden = $i + 1;
            $c->nombre = $nombre;
            $c->activo = true;
            $c->save();
        }
    }

    /** Para comparar: «Peón» y «PEON» son el mismo cargo. */
    public static function clave(?string $nombre): string
    {
        return mb_strtoupper(Str::ascii(trim(preg_replace('/\s+/u', ' ', (string) $nombre))));
    }

    /** El cargo de la lista que corresponde a lo escrito (sin mirar tildes), activo o no. */
    public static function buscar(int $empresaId, string $nombre): ?self
    {
        return static::where('empresa_id', $empresaId)->get()->first(fn (self $c) => self::clave($c->nombre) === self::clave($nombre));
    }

    /** ¿Algún trabajador lo tiene? Entonces no se borra: se desactiva. */
    public function enUso(): bool
    {
        return Trabajador::where('empresa_id', $this->empresa_id)->where('cargo', $this->nombre)->exists();
    }

    public function paraLista(): array
    {
        return ['id' => $this->id, 'nombre' => $this->nombre, 'activo' => $this->activo];
    }
}
