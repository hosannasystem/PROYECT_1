<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Historial de responsables de un almacén (hoja «Inventario final»:
 * RESPONSABLE 1 SARA 01/11–30/11 RENUNCIA; RESPONSABLE 2 CORONEL…).
 * Lo lleva solo el modelo Almacen al guardarse: cuando cambia el
 * responsable o el almacén se cierra, se cierra el tramo abierto (con el
 * motivo, si se dio) y se abre otro para el nuevo responsable.
 */
class ResponsableAlmacen extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'responsables_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
        ];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    /** Pone al día el historial después de guardar un almacén. */
    public static function alGuardar(Almacen $almacen): void
    {
        if (! $almacen->wasRecentlyCreated && ! $almacen->wasChanged(['responsable_id', 'estado'])) {
            return;
        }
        $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
        $debeHaber = $almacen->responsable_id !== null && $almacen->estado !== 'cerrado';
        $abierto = self::where('almacen_id', $almacen->id)->whereNull('fecha_fin')->first();

        if ($abierto && (! $debeHaber || $abierto->empleado_id !== $almacen->responsable_id)) {
            $motivo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $almacen->motivoResponsable)));
            $abierto->forceFill([
                'fecha_fin' => max($hoy, $abierto->fecha_inicio->toDateString()),
                'motivo' => $motivo === '' ? null : mb_substr($motivo, 0, 200),
            ])->save();
            $abierto = null;
        }
        if ($debeHaber && ! $abierto) {
            $nombre = Empleado::whereKey($almacen->responsable_id)->value('nombre_completo');
            (new self)->forceFill([
                'empresa_id' => $almacen->empresa_id,
                'almacen_id' => $almacen->id,
                'empleado_id' => $almacen->responsable_id,
                'empleado_nombre' => mb_strtoupper(trim((string) $nombre)),
                'fecha_inicio' => $hoy,
            ])->save();
        }
        $almacen->motivoResponsable = null;
    }
}
