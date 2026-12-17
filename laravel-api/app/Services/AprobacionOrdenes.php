<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Orden;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quién aprueba las órdenes de compra y servicio. Lo configura el gerente:
 * solo el gerente, solo el administrador, o los dos (primero el
 * administrador y luego el gerente).
 *
 * «Administrador» depende de la orden:
 * - orden de PROYECTO: administrador de obra de ese proyecto = empleado
 *   activo, con acceso, de un área de proyecto con el módulo Administración,
 *   asignado a ese proyecto;
 * - orden CORPORATIVA: administrador corporativo (ver AprobacionPrecios).
 */
class AprobacionOrdenes
{
    public static function modo(int $empresaId): string
    {
        return Empresa::whereKey($empresaId)->value('aprobacion_ordenes') ?? Orden::MODO_GERENTE;
    }

    public static function usaAdministrador(string $modo): bool
    {
        return in_array($modo, [Orden::MODO_ADMINISTRADOR, Orden::MODO_AMBOS], true);
    }

    public static function usaGerente(string $modo): bool
    {
        return in_array($modo, [Orden::MODO_GERENTE, Orden::MODO_AMBOS], true);
    }

    /** Administradores de obra (todos los proyectos, o solo uno). */
    public static function administradoresDeObra(int $empresaId, ?int $proyectoId = null): Builder
    {
        return Empleado::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->whereNotNull('cuenta_empleado_id')
            ->whereNotNull('proyecto_id')
            ->when($proyectoId !== null, fn ($q) => $q->where('proyecto_id', $proyectoId))
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)
                ->where('activo', true)
                ->whereJsonContains('modulos', 'administracion'));
    }

    /** Quiénes pueden decidir como administrador en una orden (por su proyecto). */
    public static function administradoresPara(int $empresaId, ?int $proyectoId): Builder
    {
        return $proyectoId === null
            ? AprobacionPrecios::administradoresCorporativos($empresaId)
            : static::administradoresDeObra($empresaId, $proyectoId);
    }

    public static function esAdministradorDe(Empleado $empleado, Orden $orden): bool
    {
        return $empleado->empresa_id === $orden->empresa_id
            && static::administradoresPara($orden->empresa_id, $orden->proyecto_id)->whereKey($empleado->id)->exists();
    }
}
