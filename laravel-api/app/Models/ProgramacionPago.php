<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuándo se pagará un comprobante aprobado. La hace Logística en «Programar pagos»; una por comprobante. */
class ProgramacionPago extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'programaciones_pago';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['correlativo' => 'integer', 'anio' => 'integer', 'fecha' => 'date:Y-m-d', 'vencimiento' => 'date:Y-m-d'];
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    /** «00001-2026». */
    public function getNumeroAttribute(): string
    {
        return str_pad((string) $this->correlativo, 5, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    /** Llamar dentro de una transacción: bloquea la empresa. */
    public static function siguienteCorrelativo(int $empresaId, int $anio): int
    {
        Empresa::whereKey($empresaId)->lockForUpdate()->firstOrFail();

        return ((int) static::where('empresa_id', $empresaId)->where('anio', $anio)->max('correlativo')) + 1;
    }
}
