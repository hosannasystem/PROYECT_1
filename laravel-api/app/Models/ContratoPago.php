<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;

/** Lo que dice el contrato de una obra sobre sus pagos: retención y adelantos recibidos (sin IGV). Reglas en App\Services\PagoValorizacion. */
class ContratoPago extends Model
{
    use PerteneceAEmpresa;

    /** La que vale mientras no se escriba otra: 10 % de la base imponible. */
    public const RETENCION = '10.00';

    protected $table = 'contratos_pago';

    /** Todo lo fija PagoValorizacion. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['retencion' => 'decimal:2', 'adelanto_directo' => 'decimal:2', 'adelanto_materiales' => 'decimal:2'];
    }

    public static function de(Proyecto $proyecto): self
    {
        return self::where('proyecto_id', $proyecto->id)->first()
            ?? (new self)->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'retencion' => self::RETENCION, 'adelanto_directo' => '0.00', 'adelanto_materiales' => '0.00']);
    }
}
