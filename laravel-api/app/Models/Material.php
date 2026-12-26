<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Material (o pieza de un material) del catálogo de una empresa.
 * Código + descripción principal; opcional subcódigo + descripción
 * específica. Código + subcódigo no se repiten en la empresa.
 * Lo administra Logística; el gerente y Administración solo lo ven.
 */
class Material extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'materiales';

    /** Letras y números (también . _ / -), sin espacios. */
    public const PATRON_CODIGO = '/^[A-Z0-9][A-Z0-9._\/-]*$/';

    /** empresa_id no va aquí: lo fija el sistema. */
    protected $fillable = [
        'codigo', 'descripcion', 'subcodigo', 'descripcion_especifica',
        'unidad_medida_id', 'marca', 'grupo_material_id', 'activo',
    ];

    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function grupoMaterial(): BelongsTo
    {
        return $this->belongsTo(GrupoMaterial::class);
    }

    /**
     * ¿Ya lo usa algún requerimiento, cotización, orden o punto de engrase? Entonces no se
     * puede borrar, solo desactivar. Hoy: requerimientos; cuando existan
     * cotizaciones y órdenes, se revisan aquí también.
     */
    public function enUso(): bool
    {
        return RequerimientoItem::where('material_id', $this->id)->exists()
            || CotizacionItem::where('material_id', $this->id)->exists()
            || EquipoEngraseItem::where('material_id', $this->id)->exists();
    }
}
