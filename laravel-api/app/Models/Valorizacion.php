<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Una valorización de una obra: las fechas cuyos reportes diarios aprobados
 * entran en ella. Van una tras otra, sin huecos ni cruces: cada una empieza al
 * día siguiente de la anterior. Solo la última se puede cambiar o quitar, y
 * mientras no esté cerrada: ver App\Services\CierreValorizacion.
 */
class Valorizacion extends Model
{
    use PerteneceAEmpresa;

    public const MAX_DIAS = 366;

    protected $table = 'valorizaciones';

    /** Todo lo fijan guardar() y CierreValorizacion. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['numero' => 'integer', 'dia_corte' => 'integer', 'desde' => 'date', 'hasta' => 'date',
            'otros_costos' => 'decimal:2', 'costo_directo' => 'decimal:2', 'gastos_generales' => 'decimal:2', 'utilidad' => 'decimal:2', 'igv' => 'decimal:2',
            'descuento_directo' => 'decimal:2', 'descuento_materiales' => 'decimal:2', 'deductivos' => 'decimal:2', 'reajustes' => 'decimal:2',
            'amortizacion_directo' => 'decimal:2', 'amortizacion_materiales' => 'decimal:2', 'retencion_porcentaje' => 'decimal:2',
            'cambios' => 'integer', 'cerrado_en' => 'datetime', 'conforme_en' => 'datetime', 'observado_en' => 'datetime'];
    }

    /** abierta | observada | cerrada | conforme */
    public function estado(): string
    {
        return $this->conforme_en ? 'conforme' : ($this->cerrado_en ? 'cerrada' : ($this->observacion !== null ? 'observada' : 'abierta'));
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /**
     * Crea la que sigue o, con $id, cambia las fechas de la última.
     *
     * @param  array{desde: string, hasta: string, dia_corte: ?int}  $x
     */
    public static function guardar(Empleado $quien, Proyecto $proyecto, array $x, ?int $id = null): self
    {
        return DB::transaction(function () use ($quien, $proyecto, $x, $id) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->firstOrFail();
            $todas = self::where('proyecto_id', $proyecto->id)->orderByDesc('numero')->get();
            if ($id !== null) {
                self::exigirUltima($todas->first(), $id);
            }
            $v = $id === null ? new self : $todas->shift();
            $anterior = $todas->first();
            $desde = $anterior ? $anterior->hasta->copy()->addDay()->toDateString() : $x['desde'];
            if ($x['desde'] !== $desde) {
                throw ValidationException::withMessages(['desde' => ["Empieza el {$anterior->hasta->copy()->addDay()->format('d/m/Y')}, al día siguiente de la valorización {$anterior->numero}. Si acabas de verlo distinto, vuelve a cargar la página."]]);
            }
            if ($x['hasta'] < $desde) {
                throw ValidationException::withMessages(['hasta' => ['La fecha de cierre es antes que la de inicio.']]);
            }
            if (Carbon::parse($desde)->diffInDays(Carbon::parse($x['hasta'])) >= self::MAX_DIAS) {
                throw ValidationException::withMessages(['hasta' => ['Una valorización puede tener hasta un año. Revisa las fechas.']]);
            }
            $v->forceFill(['desde' => $desde, 'hasta' => $x['hasta'], 'dia_corte' => $x['dia_corte'], 'cambios' => ($v->cambios ?? 0) + 1]);
            if (! $v->exists) {
                $v->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'numero' => ($anterior->numero ?? 0) + 1, 'creado_por' => $quien->id, 'creado_nombre' => $quien->nombre_completo]);
            }
            $v->save();

            return $v;
        });
    }

    public static function quitar(Proyecto $proyecto, int $id): void
    {
        DB::transaction(function () use ($proyecto, $id) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->firstOrFail();
            $ultima = self::where('proyecto_id', $proyecto->id)->orderByDesc('numero')->first();
            self::exigirUltima($ultima, $id);
            $ultima->delete();
        });
    }

    private static function exigirUltima(?self $ultima, int $id): void
    {
        if ($ultima?->id !== $id) {
            throw ValidationException::withMessages(['valorizacion' => ['Solo se cambia o se quita la última valorización. Vuelve a cargar la página.']]);
        }
        if ($ultima->cerrado_en) {
            throw ValidationException::withMessages(['valorizacion' => ["La valorización {$ultima->numero} ya está cerrada: no se cambia ni se quita."]]);
        }
    }
}
