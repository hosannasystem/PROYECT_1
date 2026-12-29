<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reporte diario de una obra. Reglas en App\Services\ReportesDiarios. */
class ReporteDiario extends Model
{
    use PerteneceAEmpresa;

    public const BORRADOR = 'borrador';

    public const ENVIADO = 'enviado';

    public const OBSERVADO = 'observado';

    public const APROBADO = 'aprobado';

    protected $table = 'reportes_diarios';

    /** Todo lo fija ReportesDiarios. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'cambios' => 'integer', 'enviado_en' => 'datetime', 'revisado_en' => 'datetime', 'correo_en' => 'datetime'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /** ¿Producción lo puede cambiar? */
    public function estaAbierto(): bool
    {
        return in_array($this->estado, [self::BORRADOR, self::OBSERVADO], true);
    }
}
