<?php

namespace App\Models\Concerns;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Barrera multi-empresa para cualquier modelo con columna `empresa_id`.
 *
 * Regla: el Super Admin ve todo; cualquier otro usuario solo ve los
 * registros de SU empresa. Toda consulta que muestre datos a un usuario
 * debe pasar por `visiblesPara($usuario)`, y toda acción sobre un registro
 * puntual debe verificar `$registro->esVisiblePara($usuario)`.
 */
trait PerteneceAEmpresa
{
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function scopeVisiblesPara(Builder $query, User $usuario): Builder
    {
        if ($usuario->esSuperAdmin()) {
            return $query;
        }

        // Un usuario sin empresa que no es Super Admin no ve nada.
        if ($usuario->empresa_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($this->qualifyColumn('empresa_id'), $usuario->empresa_id);
    }

    public function esVisiblePara(User $usuario): bool
    {
        return $usuario->esSuperAdmin()
            || ($usuario->empresa_id !== null && $this->empresa_id === $usuario->empresa_id);
    }
}
