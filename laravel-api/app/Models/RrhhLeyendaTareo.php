<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/**
 * Un ítem de la «Leyenda de tareo» de la empresa (Asistiendo, Falta,
 * Descanso médico…): con qué se marca cada día del tareo y cuántas horas
 * cuenta según el régimen del trabajador. La arma RrhhConfiguracion.
 */
class RrhhLeyendaTareo extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_leyenda_tareo';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'codigo' => 'integer', 'horas_comun' => 'float', 'horas_rcc' => 'float'];
    }

    /**
     * Los 9 ítems del modelo del usuario: [descripción, abreviatura, código,
     * horas régimen común, horas régimen construcción civil]. En el modelo
     * «Ausente» tenía «A» igual que «Asistiendo»: viene con «AU» (RRHH la
     * puede cambiar; no se permiten repetidas).
     */
    public const INICIALES = [
        ['SELECCIÓN', 'S', 1, 0, 0],
        ['INDUCCIÓN', 'I', 2, 8, 10],
        ['ASISTIENDO', 'A', 3, 8, 10],
        ['PERMISO', 'P', 4, 8, 10],
        ['AUSENTE', 'AU', 5, 0, 0],
        ['DESCANSO MÉDICO', 'DM', 6, 8, 10],
        ['FALTA', 'F', 7, 0, 0],
        ['DÍA LIBRE', 'DL', 8, 8, 10],
        ['LIQUIDADO', 'L', 9, 0, 0],
    ];

    /** Horas proyectadas al mes cuando RRHH aún no las cambió. */
    public const HORAS_MES_COMUN = 240;

    public const HORAS_MES_RCC = 300;

    /** Carga los 9 ítems si la empresa todavía no tiene ninguno (no repone los que RRHH quitó). */
    public static function crearIniciales(int $empresaId): void
    {
        if (static::where('empresa_id', $empresaId)->exists()) {
            return;
        }
        foreach (self::INICIALES as $i => [$descripcion, $abreviatura, $codigo, $comun, $rcc]) {
            $item = new static;
            $item->empresa_id = $empresaId;
            $item->orden = $i + 1;
            $item->descripcion = $descripcion;
            $item->abreviatura = $abreviatura;
            $item->codigo = $codigo;
            $item->horas_comun = $comun;
            $item->horas_rcc = $rcc;
            $item->activo = true;
            $item->save();
        }
    }

    /**
     * ¿Ya se usó en algún tareo? Entonces no se borra, se desactiva. El
     * tareo todavía no existe (llega con la fuerza laboral): por ahora
     * ningún ítem está en uso.
     */
    public function enUso(): bool
    {
        return false;
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id,
            'item' => $this->orden,
            'descripcion' => $this->descripcion,
            'abreviatura' => $this->abreviatura,
            'codigo' => $this->codigo,
            'horas_comun' => $this->horas_comun,
            'horas_rcc' => $this->horas_rcc,
            'activo' => $this->activo,
        ];
    }
}
