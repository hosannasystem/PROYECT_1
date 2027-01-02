<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quién pide el hospedaje del personal de una obra (uno por obra, lo designa el gerente). */
class ResponsableHospedaje extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'responsables_hospedaje';

    protected $guarded = ['*'];

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }
}
