<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Requerimiento que un DIGITADOR guardó y que todavía no se envía. Lo ve y
 * lo envía (corrigiéndolo si hace falta) un JEFE: cualquier empleado activo
 * de la misma área y el mismo lugar (proyecto o corporativo) que NO es
 * digitador. Al enviarlo se crea el requerimiento normal (solicitante = el
 * jefe, «digitado por» = el digitador). El jefe también lo puede descartar
 * con motivo. El digitador lo corrige o lo borra mientras siga en borrador.
 */
class RequerimientoBorrador extends Model
{
    use PerteneceAEmpresa;

    public const BORRADOR = 'borrador';

    public const ENVIADO = 'enviado';

    public const DESCARTADO = 'descartado';

    public const ESTADOS = [
        self::BORRADOR => 'Por revisar',
        self::ENVIADO => 'Enviado',
        self::DESCARTADO => 'Descartado',
    ];

    /** Lo que se guarda de cada ítem (tal como lo dejó el digitador). */
    public const CAMPOS_ITEM = ['material_id', 'descripcion', 'unidad_medida_id', 'cantidad', 'centro_costo', 'observaciones', 'fase_proyecto_id', 'presupuesto_partida_id', 'presupuesto_gasto_id', 'insumo_clave', 'compra_clave', 'recurso_clave', 'centro_adicional_id', 'corporativo_partida_id'];

    /** Lo que se guarda de cada partida de un ítem que se pide para varias («partes»). */
    public const CAMPOS_PARTE = ['cantidad', 'centro_costo', 'presupuesto_partida_id', 'insumo_clave', 'compra_clave', 'recurso_clave'];

    private const ENTEROS = ['material_id', 'unidad_medida_id', 'fase_proyecto_id', 'presupuesto_partida_id', 'presupuesto_gasto_id', 'centro_adicional_id', 'corporativo_partida_id'];

    protected $table = 'requerimiento_borradores';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['items' => 'array', 'revisado_en' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function tipoRequerimiento(): BelongsTo
    {
        return $this->belongsTo(TipoRequerimiento::class);
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    /** Los jefes (activos, no digitadores) de la misma área y lugar que ese empleado. */
    public static function jefesDe(Empleado $e): Collection
    {
        return Empleado::where('empresa_id', $e->empresa_id)->where('activo', true)->where('digitador', false)
            ->where('area_id', $e->area_id)
            ->where(fn ($q) => $e->proyecto_id === null ? $q->whereNull('proyecto_id') : $q->where('proyecto_id', $e->proyecto_id))
            ->orderBy('nombre_completo')->get();
    }

    /** Los lugares activos de esa cuenta desde los que revisa a digitadores (no es digitador ahí). */
    public static function lugaresDeJefe(CuentaEmpleado $cuenta): Collection
    {
        return $cuenta->empleadosActivos()->where('digitador', false)->get();
    }

    /** Borradores que esa cuenta puede revisar como jefe (de sus áreas y lugares). */
    public static function paraRevisar(CuentaEmpleado $cuenta): Builder
    {
        $lugares = self::lugaresDeJefe($cuenta);
        $q = self::where('empresa_id', $cuenta->empresa_id);
        if ($lugares->isEmpty()) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where(function ($q) use ($lugares) {
            foreach ($lugares as $l) {
                $q->orWhere(fn ($w) => $w->where('area_id', $l->area_id)
                    ->where(fn ($x) => $l->proyecto_id === null ? $x->whereNull('proyecto_id') : $x->where('proyecto_id', $l->proyecto_id)));
            }
        });
    }

    /** El lugar (registro de empleado) con el que esa cuenta es jefe de este borrador, o null. */
    public function jefe(CuentaEmpleado $cuenta): ?Empleado
    {
        return self::lugaresDeJefe($cuenta)->first(fn (Empleado $l) => $l->area_id === $this->area_id && $l->proyecto_id === $this->proyecto_id);
    }

    /**
     * Guarda (nuevo o corregido) lo que dejó el digitador o el jefe, sin
     * revisar: solo limpia la forma de los ítems.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function guardar(?self $borrador, Empleado $lugar, ?int $tipoId, array $items, ?Empleado $jefe = null): self
    {
        if ($borrador && $borrador->estado !== self::BORRADOR) {
            throw ValidationException::withMessages(['borrador' => 'Este requerimiento ya fue '.($borrador->estado === self::ENVIADO ? 'enviado' : 'descartado').': no se puede cambiar.']);
        }
        if ($tipoId !== null && ! TipoRequerimiento::where('empresa_id', $lugar->empresa_id)->whereKey($tipoId)->exists()) {
            throw ValidationException::withMessages(['tipo_requerimiento_id' => 'Ese tipo de requerimiento no existe.']);
        }
        $limpios = [];
        foreach (array_values($items) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $f = self::limpiar($item, self::CAMPOS_ITEM);
            if (is_array($item['partes'] ?? null)) {
                $f['partes'] = array_map(fn (array $p) => self::limpiar($p, self::CAMPOS_PARTE), array_slice(array_values(array_filter($item['partes'], 'is_array')), 0, 100)) ?: null;
            }
            if (array_filter($f, fn ($v) => $v !== null)) {
                $limpios[] = $f;
            }
        }
        $b = $borrador ?? new self;
        if (! $borrador) {
            $b->empresa_id = $lugar->empresa_id;
            $b->empleado_id = $lugar->id;
            $b->empleado_nombre = mb_strtoupper($lugar->nombre_completo);
            $b->area_id = $lugar->area_id;
            $b->proyecto_id = $lugar->proyecto_id;
        }
        $b->tipo_requerimiento_id = $tipoId;
        $b->items = $limpios;
        if ($jefe) {
            $b->revisado_nombre = mb_strtoupper($jefe->nombre_completo); // última corrección
        }
        $b->save();

        return $b;
    }

    private static function limpiar(array $de, array $campos): array
    {
        $f = [];
        foreach ($campos as $c) {
            $v = $de[$c] ?? null;
            $v = is_scalar($v) ? (in_array($c, self::ENTEROS, true) ? (int) $v ?: null : mb_substr(trim((string) $v), 0, str_ends_with($c, '_clave') ? 345 : 300)) : null;
            $f[$c] = $v === '' ? null : $v;
        }

        return $f;
    }

    public function descartar(Empleado $jefe, ?string $motivo): void
    {
        $motivo = mb_strtoupper(trim((string) $motivo));
        if ($motivo === '') {
            throw ValidationException::withMessages(['motivo' => 'Escribe por qué lo descartas.']);
        }
        $n = self::whereKey($this->id)->where('estado', self::BORRADOR)->update([
            'estado' => self::DESCARTADO,
            'motivo_descarte' => mb_substr($motivo, 0, 300),
            'revisado_por' => $jefe->id,
            'revisado_nombre' => mb_strtoupper($jefe->nombre_completo),
            'revisado_en' => now(),
            'updated_at' => now(),
        ]);
        if ($n === 0) {
            throw ValidationException::withMessages(['borrador' => 'Este requerimiento ya no está por revisar.']);
        }
    }
}
