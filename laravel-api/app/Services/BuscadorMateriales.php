<?php

namespace App\Services;

use App\Models\Material;

/**
 * Buscar en el catálogo de materiales (activos) para elegir un ítem:
 * lo usan «Nuevo requerimiento» y las listas para cotizar de Logística.
 */
class BuscadorMateriales
{
    public const LIMITE = 30;

    public static function buscar(int $empresaId, string $buscar): array
    {
        $buscar = trim($buscar);

        return Material::where('empresa_id', $empresaId)->where('activo', true)
            ->when($buscar !== '', function ($q) use ($buscar) {
                foreach (preg_split('/\s+/u', mb_strtoupper($buscar)) as $palabra) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $palabra).'%';
                    $q->where(fn ($w) => $w->where('codigo', 'like', $like)->orWhere('descripcion', 'like', $like)
                        ->orWhere('descripcion_especifica', 'like', $like)->orWhere('marca', 'like', $like)
                        ->orWhere('subcodigo', 'like', $like));
                }
            })
            ->with('unidadMedida:id,nombre,abreviatura')
            ->orderBy('descripcion')->orderBy('codigo')
            ->limit(self::LIMITE)
            ->get(['id', 'codigo', 'subcodigo', 'descripcion', 'descripcion_especifica', 'marca', 'unidad_medida_id'])
            ->map(fn (Material $m) => [
                'id' => $m->id,
                'codigo' => $m->subcodigo ?: $m->codigo,
                'descripcion' => self::descripcionDe($m),
                'unidad_medida_id' => $m->unidad_medida_id,
                'unidad' => $m->unidadMedida?->abreviatura,
            ])->all();
    }

    /** «CEMENTO - CEMENTO SOL TIPO I» (descripción + descripción específica), hasta 300 letras. */
    public static function descripcionDe(Material $m): string
    {
        $texto = $m->descripcion_especifica ? "{$m->descripcion} - {$m->descripcion_especifica}" : $m->descripcion;

        return mb_substr($texto, 0, 300);
    }
}
