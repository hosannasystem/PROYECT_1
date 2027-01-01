<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quién pide la comida de todo el personal de una obra (uno por obra, lo designa el gerente). */
class ResponsableAlimentacion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'responsables_alimentacion';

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
