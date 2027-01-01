<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una cuota de un préstamo: se paga monto + interés. Está pagada si tiene un movimiento de cuenta sin anular. */
class PrestamoCuota extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['vencimiento' => 'date:Y-m-d', 'monto' => 'decimal:2', 'interes' => 'decimal:2'];
    }

    public function total(): string
    {
        return number_format($this->monto + $this->interes, 2, '.', '');
    }
}
