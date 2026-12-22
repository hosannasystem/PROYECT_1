<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Un ítem de la leyenda PROPIA del rooster (Asistir, Día libre, Liquidar…):
 * abreviatura, color y cómo se cuenta (guardia, libre o no cuenta).
 */
class RrhhLeyendaRooster extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_leyenda_rooster';

    protected $fillable = [];

    public const CUENTAS = ['guardia' => 'Guardia', 'libre' => 'Libre', 'nada' => 'No cuenta'];

    /** Del modelo del usuario: [descripción, abreviatura, color, cuenta como]. */
    public const INICIALES = [
        ['ASISTIR', 'A', '#9DDCF9', 'guardia'],
        ['DÍA LIBRE', 'DL', '#F2A7E8', 'libre'],
        ['LIQUIDAR', 'L', '#C65911', 'nada'],
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Carga los 3 ítems si la empresa todavía no tiene ninguno. */
    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => [$descripcion, $abreviatura, $color, $cuenta]) {
            $item = new static;
            $item->empresa_id = $empresaId;
            $item->orden = $i + 1;
            $item->descripcion = $descripcion;
            $item->abreviatura = $abreviatura;
            $item->color = $color;
            $item->cuenta = $cuenta;
            $item->activo = true;
            $item->save();
        }
    }

    /** ¿Ya se usó en algún rooster? Entonces no se borra, se desactiva. */
    public function enUso(): bool
    {
        return RoosterDia::where('rrhh_leyenda_rooster_id', $this->id)->exists();
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id,
            'item' => $this->orden,
            'descripcion' => $this->descripcion,
            'abreviatura' => $this->abreviatura,
            'color' => $this->color,
            'cuenta' => $this->cuenta,
            'activo' => $this->activo,
        ];
    }
}
