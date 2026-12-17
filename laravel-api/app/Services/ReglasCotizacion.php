<?php

namespace App\Services;

use App\Models\Material;
use App\Models\UnidadMedida;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de los ítems de una lista para cotizar (pantalla y Excel):
 * - del catálogo (material_id): la descripción y la unidad salen del catálogo;
 * - a mano: descripción y unidad obligatorias.
 * Cantidad > 0 (hasta 3 decimales); comentario opcional. Textos en MAYÚSCULAS.
 */
class ReglasCotizacion
{
    public const MAXIMO_ITEMS = 200;

    public const MAXIMO_PROVEEDORES = 100;

    /** Reglas de Laravel para `items` (la revisión fina la hace validarItems). */
    public static function reglasItems(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO_ITEMS],
            'items.*' => ['array'],
            'items.*.material_id' => ['nullable', 'integer'],
            'items.*.descripcion' => ['nullable', 'string', 'max:300'],
            'items.*.unidad_medida_id' => ['nullable', 'integer'],
            // «> 0» lo revisa validarItems, así salen los errores de todas las filas juntos.
            'items.*.cantidad' => ['required', 'numeric', 'max:99999999999'],
            'items.*.comentario' => ['nullable', 'string', 'max:300'],
        ];
    }

    public static function mensajesItems(): array
    {
        return [
            'items.required' => 'Agrega al menos un ítem.',
            'items.min' => 'Agrega al menos un ítem.',
            'items.max' => 'Puede haber como máximo '.self::MAXIMO_ITEMS.' ítems.',
            'items.*.cantidad.required' => 'Escribe la cantidad.',
            'items.*.cantidad.numeric' => 'La cantidad debe ser un número.',
            'items.*.cantidad.max' => 'La cantidad es demasiado grande.',
            'items.*.descripcion.max' => 'La descripción puede tener como máximo 300 letras.',
            'items.*.comentario.max' => 'El comentario puede tener como máximo 300 letras.',
        ];
    }

    /**
     * Revisa los ítems y los deja listos para guardar (en orden, sin el número de ítem).
     * Errores con claves `items.N.campo`.
     */
    public static function validarItems(int $empresaId, array $items): array
    {
        // Lo validado por Laravel puede venir con las filas en otro orden: se ordena por su número.
        ksort($items);
        $materiales = Material::where('empresa_id', $empresaId)
            ->whereIn('id', collect($items)->pluck('material_id')->filter()->map(fn ($v) => (int) $v)->all())->get()->keyBy('id');
        $unidades = UnidadMedida::where('empresa_id', $empresaId)->get()->keyBy('id');

        $errores = [];
        $limpios = [];
        foreach (array_values($items) as $i => $item) {
            $fila = [
                'material_id' => null,
                'cantidad' => round((float) $item['cantidad'], 3),
                'comentario' => self::texto($item['comentario'] ?? null),
            ];
            if ($fila['cantidad'] <= 0) {
                $errores["items.$i.cantidad"] = ['La cantidad debe ser mayor que 0 (hasta 3 decimales).'];
            }
            if (! empty($item['material_id'])) {
                $material = $materiales->get((int) $item['material_id']);
                if (! $material || ! $material->activo) {
                    $errores["items.$i.material_id"] = ['Ese material no existe en el catálogo o está inactivo.'];
                } else {
                    $fila['material_id'] = $material->id;
                    $fila['descripcion'] = BuscadorMateriales::descripcionDe($material);
                    $fila['unidad_medida_id'] = $material->unidad_medida_id;
                }
            } else {
                $fila['descripcion'] = self::texto($item['descripcion'] ?? null);
                if ($fila['descripcion'] === null) {
                    $errores["items.$i.descripcion"] = ['Elige un material del catálogo o escribe la descripción.'];
                }
                $unidad = $unidades->get((int) ($item['unidad_medida_id'] ?? 0));
                if (! $unidad || ! $unidad->activo) {
                    $errores["items.$i.unidad_medida_id"] = ['Elige la unidad de medida.'];
                } else {
                    $fila['unidad_medida_id'] = $unidad->id;
                }
            }
            $limpios[] = $fila;
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $limpios;
    }

    /** MAYÚSCULAS sin espacios de más; vacío → null. */
    public static function texto(?string $valor): ?string
    {
        $valor = $valor === null ? '' : mb_strtoupper(preg_replace('/\s+/u', ' ', trim($valor)));

        return $valor === '' ? null : $valor;
    }
}
