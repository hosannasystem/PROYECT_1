<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fila del detalle de un requerimiento. Si viene del catálogo guarda el
 * material; si se escribió a mano, material_id es null. La descripción
 * siempre se guarda (copia), así el formato no cambia si el catálogo cambia.
 */
class RequerimientoItem extends Model
{
    protected $table = 'requerimiento_items';

    protected $fillable = [
        'item', 'material_id', 'descripcion', 'unidad_medida_id', 'cantidad',
        'centro_costo', 'observaciones', 'fase_proyecto_id',
        // De qué partida e insumo del presupuesto es (App\Services\PedidoPorPartida).
        'presupuesto_partida_id', 'presupuesto_gasto_id', 'insumo_clave', 'insumo', 'insumo_unidad', 'compra_clave', 'equivale', 'excede', 'fuera_presupuesto', 'recurso_clave', 'recurso',
        // No está en ese presupuesto: va a uno de sus centros de costo adicionales.
        'sin_presupuesto_id', 'centro_adicional_id',
        // Para la oficina central: la partida del presupuesto corporativo (App\Services\PedidoCorporativo).
        'corporativo_partida_id', 'corporativo_excede',
    ];

    protected function casts(): array
    {
        return [
            'item' => 'integer',
            'material_id' => 'integer',
            'unidad_medida_id' => 'integer',
            'fase_proyecto_id' => 'integer',
            'cantidad' => 'decimal:3',
            'presupuesto_partida_id' => 'integer',
            'presupuesto_gasto_id' => 'integer',
            'sin_presupuesto_id' => 'integer',
            'centro_adicional_id' => 'integer',
            'corporativo_partida_id' => 'integer',
            'corporativo_excede' => 'float',
            'equivale' => 'decimal:6',
            'excede' => 'decimal:4',
            'fuera_presupuesto' => 'boolean',
        ];
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function fase(): BelongsTo
    {
        return $this->belongsTo(FaseProyecto::class, 'fase_proyecto_id');
    }

    /** Partida del presupuesto para la que se pide (Producción y Residente). */
    public function gasto(): BelongsTo
    {
        return $this->belongsTo(PresupuestoGasto::class, 'presupuesto_gasto_id');
    }

    /** El centro de costo adicional, si no está en el presupuesto. */
    public function centroAdicional(): BelongsTo
    {
        return $this->belongsTo(PresupuestoCentro::class, 'centro_adicional_id');
    }

    public function partidaCorporativa(): BelongsTo
    {
        return $this->belongsTo(PresupuestoCorporativoPartida::class, 'corporativo_partida_id');
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(PresupuestoPartida::class, 'presupuesto_partida_id');
    }

    /** Cuánto va a cada partida, si se pide para varias (entonces el ítem no tiene partida propia). */
    public function repartos(): HasMany
    {
        return $this->hasMany(RequerimientoItemReparto::class)->orderBy('id');
    }

    /** Las de esa lista que ya tienen requerimientos (también los anulados) o compras de fuera del presupuesto. @return Collection<int, int> ids */
    public static function partidasUsadas(iterable $partidas): Collection
    {
        return self::whereIn('presupuesto_partida_id', $partidas)->distinct()->pluck('presupuesto_partida_id')
            ->merge(RequerimientoItemReparto::whereIn('presupuesto_partida_id', $partidas)->distinct()->pluck('presupuesto_partida_id'))
            ->merge(DB::table('fuera_presupuesto_decisiones')->whereIn('presupuesto_partida_id', $partidas)->distinct()->pluck('presupuesto_partida_id'))->unique()->values();
    }

    /**
     * Lo que va en CENTRO DE COSTO, una línea por dato: lo escrito a mano y la
     * partida, el gasto general, el centro adicional o la partida corporativa. El código del proyecto se agrega en la
     * partida solo si el requerimiento no es de un proyecto. Si se reparte entre
     * varias, solo sus números: también lo lee el proveedor. Con $cantidades
     * (nunca para él), cuánto va a cada una.
     *
     * @return list<string>
     */
    public function lineasCentroCosto(bool $deProyecto, bool $cantidades = false): array
    {
        $lineas = $this->centro_costo ? [$this->centro_costo] : [];
        if ($p = $this->partida) {
            $insumo = $this->insumo ?? $this->recurso;
            $insumo = $insumo && mb_strtoupper($insumo) !== $this->descripcion ? $insumo : null;
            $lineas[] = implode(' · ', array_filter(["Partida {$p->item} {$p->descripcion}", $insumo, $deProyecto ? null : $p->presupuesto?->proyecto?->codigo]));
        }
        if ($this->repartos->isNotEmpty()) {
            if ($cantidades) {
                foreach ($this->repartos as $r) {
                    $lineas[] = implode(' · ', array_filter(["Partida {$r->partida->item}: ".rtrim(rtrim($r->cantidad, '0'), '.'), $r->centro_costo, $deProyecto ? null : $r->partida->presupuesto?->proyecto?->codigo]));
                }

                return $lineas;
            }
            if ($centros = $this->repartos->pluck('centro_costo')->filter()->unique()->implode(', ')) {
                $lineas[] = $centros;
            }
            foreach ($this->repartos->pluck('partida')->groupBy(fn ($p) => $deProyecto ? '' : (string) $p->presupuesto?->proyecto?->codigo) as $codigo => $partidas) {
                $lineas[] = implode(' · ', array_filter(['Partidas '.$partidas->pluck('item')->unique()->sort(SORT_NATURAL)->implode(', '), $codigo]));
            }
        }
        if ($g = $this->gasto) {
            $lineas[] = implode(' · ', array_filter(["Gasto general {$g->item} {$g->descripcion}", $g->presupuesto?->proyecto?->codigo]));
        }
        if ($c = $this->centroAdicional) {
            $lineas[] = implode(' · ', array_filter(["Centro {$c->item} {$c->descripcion}", $deProyecto ? null : $c->presupuesto?->proyecto?->codigo]));
        }
        if ($x = $this->partidaCorporativa) {
            $lineas[] = "Presupuesto {$x->presupuesto->codigo} · {$x->item} {$x->descripcion}";
        }

        return $lineas;
    }

    /** Todas las asignaciones a proveedores, también las retiradas. */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(RequerimientoItemAsignacion::class)->orderBy('id');
    }

    /** El proveedor que hoy atiende este producto (null = aún no se envía). */
    public function asignacionVigente(): HasOne
    {
        return $this->hasOne(RequerimientoItemAsignacion::class)->where('estado', '<>', RequerimientoItemAsignacion::RETIRADO);
    }
}
