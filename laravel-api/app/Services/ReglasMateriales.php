<?php

namespace App\Services;

use App\Models\GrupoMaterial;
use App\Models\Material;
use App\Models\UnidadMedida;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del catálogo de materiales, las mismas para la tabla (guardar por
 * lote) y para «Subir desde Excel»: cómo se limpia cada fila, qué errores
 * tiene y cómo se guardan todas juntas (todo o nada).
 */
class ReglasMateriales
{
    /** Mayúsculas y sin espacios de más; vacío → null. Sin estado: no se toca. */
    public static function normalizar(array $fila): array
    {
        $texto = fn ($v) => ($v = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $v)))) === '' ? null : $v;

        $fila['codigo'] = $texto($fila['codigo'] ?? null);
        $fila['descripcion'] = $texto($fila['descripcion'] ?? null);
        $fila['subcodigo'] = $texto($fila['subcodigo'] ?? null);
        $fila['descripcion_especifica'] = $texto($fila['descripcion_especifica'] ?? null);
        $fila['marca'] = $texto($fila['marca'] ?? null);
        if (! array_key_exists('activo', $fila) || $fila['activo'] === null) {
            unset($fila['activo']);
        } else {
            $fila['activo'] = (bool) $fila['activo'];
        }

        return $fila;
    }

    /** Las filas corregidas (con `id`) que son de la empresa, por id. */
    public function existentes(int $empresaId, Collection $filas): Collection
    {
        return Material::where('empresa_id', $empresaId)
            ->whereIn('id', $filas->pluck('id')->filter()->all())
            ->get()->keyBy('id');
    }

    /**
     * Errores de cada fila, con clave «índice.campo» => mensaje: formato de
     * los códigos, obligatorios y largos, subcódigo y descripción específica
     * juntos, código + subcódigo sin repetir (en la lista y en la empresa),
     * unidad y grupo de la empresa y activos (salvo que la fila ya los
     * tuviera).
     */
    public function errores(int $empresaId, Collection $filas, Collection $existentes): array
    {
        $ids = $filas->pluck('id')->filter()->all();
        $unidades = UnidadMedida::where('empresa_id', $empresaId)->get()->keyBy('id');
        $grupos = GrupoMaterial::where('empresa_id', $empresaId)->get()->keyBy('id');
        $clave = fn ($f) => $f['codigo'].'|'.($f['subcodigo'] ?? '');
        $nombre = fn ($f) => $f['codigo'].($f['subcodigo'] ? " / {$f['subcodigo']}" : '');

        // Otros materiales de la empresa que usan los mismos códigos (y no están en la lista).
        $otros = Material::where('empresa_id', $empresaId)->whereNotIn('id', $ids)
            ->whereIn('codigo', $filas->pluck('codigo')->filter()->unique()->values()->all())
            ->get()->keyBy(fn ($m) => $m->codigo.'|'.($m->subcodigo ?? ''));

        $errores = [];
        $vistos = [];
        foreach ($filas as $i => $fila) {
            $previo = isset($fila['id']) ? $existentes->get($fila['id']) : null;
            if (isset($fila['id']) && ! $previo) {
                $errores["$i.id"] = 'Este ítem no existe o no pertenece a tu empresa.';
            }

            if ($fila['codigo'] === null) {
                $errores["$i.codigo"] = 'Escribe el código.';
            }
            foreach (['codigo' => ['El código', 20], 'subcodigo' => ['El subcódigo', 20]] as $campo => [$txt, $largo]) {
                if ($fila[$campo] === null) {
                    continue;
                }
                if (mb_strlen($fila[$campo]) > $largo) {
                    $errores["$i.$campo"] = "$txt puede tener como máximo $largo caracteres.";
                } elseif (! preg_match(Material::PATRON_CODIGO, $fila[$campo])) {
                    $errores["$i.$campo"] = "$txt solo puede tener letras y números, sin espacios (ej.: CE001).";
                }
            }
            if ($fila['descripcion'] === null) {
                $errores["$i.descripcion"] = 'Escribe la descripción principal.';
            }
            foreach (['descripcion' => ['La descripción principal', 200], 'descripcion_especifica' => ['La descripción específica', 200], 'marca' => ['La marca', 100]] as $campo => [$txt, $largo]) {
                if ($fila[$campo] !== null && mb_strlen($fila[$campo]) > $largo) {
                    $errores["$i.$campo"] = "$txt puede tener como máximo $largo caracteres.";
                }
            }
            if ($fila['subcodigo'] !== null && $fila['descripcion_especifica'] === null) {
                $errores["$i.descripcion_especifica"] = 'Con subcódigo, escribe también la descripción específica.';
            }
            if ($fila['subcodigo'] === null && $fila['descripcion_especifica'] !== null) {
                $errores["$i.subcodigo"] = 'Con descripción específica, escribe también el subcódigo.';
            }

            if ($fila['codigo'] !== null && ! isset($errores["$i.codigo"])) {
                $k = $clave($fila);
                if (isset($vistos[$k])) {
                    $errores["$i.codigo"] = 'Este código'.($fila['subcodigo'] ? ' y subcódigo están repetidos' : ' está repetido').' en la lista.';
                } elseif ($otro = $otros->get($k)) {
                    $errores["$i.codigo"] = "El código {$nombre($fila)} ya existe ({$otro->descripcion}".($otro->activo ? ').' : ', inactivo: actívalo en vez de crearlo de nuevo).');
                }
                $vistos[$k] = true;
            }

            $unidad = $unidades->get($fila['unidad_medida_id'] ?? null);
            if (! $unidad) {
                $errores["$i.unidad_medida_id"] = 'Elige una unidad de medida de la lista.';
            } elseif (! $unidad->activo && $previo?->unidad_medida_id !== $unidad->id) {
                $errores["$i.unidad_medida_id"] = "La unidad {$unidad->nombre} está inactiva: elige otra o actívala en «Unidades de medida».";
            }
            $grupo = $grupos->get($fila['grupo_material_id'] ?? null);
            if (! $grupo) {
                $errores["$i.grupo_material_id"] = 'Elige un grupo de material de la lista.';
            } elseif (! $grupo->activo && $previo?->grupo_material_id !== $grupo->id) {
                $errores["$i.grupo_material_id"] = "El grupo {$grupo->nombre} está inactivo: elige otro o actívalo en «Grupos de material».";
            }
        }

        return $errores;
    }

    /**
     * Guarda todas las filas juntas (todo o nada) y devuelve sus ids, en el
     * mismo orden. Las filas ya deben venir sin errores.
     */
    public function guardar(int $empresaId, Collection $filas, Collection $existentes): Collection
    {
        try {
            return DB::transaction(function () use ($filas, $existentes, $empresaId) {
                // Si dos filas intercambian código, la regla de «no repetir»
                // chocaría a mitad de camino: primero un código provisional.
                foreach ($filas as $fila) {
                    if (isset($fila['id'])) {
                        $existentes->get($fila['id'])->forceFill(['codigo' => "TMP{$fila['id']}", 'subcodigo' => null])->saveQuietly();
                    }
                }

                return $filas->map(function ($fila) use ($existentes, $empresaId) {
                    $material = isset($fila['id']) ? $existentes->get($fila['id']) : new Material;
                    $material->fill(collect($fila)->except('id')->all());
                    $material->empresa_id = $empresaId;
                    $material->save();

                    return $material->id;
                })->values();
            });
        } catch (QueryException $e) {
            // Choque de último momento con otro guardado simultáneo.
            if (str_contains($e->getMessage(), 'materiales_empresa_id_codigo_subcodigo_unique')) {
                throw ValidationException::withMessages(['filas' => ['Un código quedó repetido. Vuelve a cargar la lista e inténtalo de nuevo.']]);
            }
            throw $e;
        }
    }
}
