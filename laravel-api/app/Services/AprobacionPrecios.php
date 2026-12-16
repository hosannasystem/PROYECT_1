<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CotizacionPrecioEnvio;
use App\Models\Empleado;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quién aprueba los precios de los proveedores. Lo configura el gerente:
 * solo el gerente, solo el administrador corporativo, o los dos (primero
 * el administrador corporativo y luego el gerente).
 *
 * «Administrador corporativo» = empleado activo, con acceso al sistema,
 * de un área CORPORATIVA que usa el módulo Administración (el área inicial
 * «Administrador corporativo» lo tiene). El administrador de obra (área de
 * proyecto) no aprueba precios.
 */
class AprobacionPrecios
{
    public static function modo(int $empresaId): string
    {
        return Empresa::whereKey($empresaId)->value('aprobacion_precios') ?? CotizacionPrecioEnvio::MODO_GERENTE;
    }

    /** ¿El modo necesita al administrador corporativo? */
    public static function usaAdministrador(string $modo): bool
    {
        return in_array($modo, [CotizacionPrecioEnvio::MODO_ADMINISTRADOR, CotizacionPrecioEnvio::MODO_AMBOS], true);
    }

    /** ¿El modo necesita al gerente? */
    public static function usaGerente(string $modo): bool
    {
        return in_array($modo, [CotizacionPrecioEnvio::MODO_GERENTE, CotizacionPrecioEnvio::MODO_AMBOS], true);
    }

    /** Empleados que hoy cuentan como administrador corporativo de la empresa. */
    public static function administradoresCorporativos(int $empresaId): Builder
    {
        return Empleado::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->whereNotNull('cuenta_empleado_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_CORPORATIVO)
                ->where('activo', true)
                ->whereJsonContains('modulos', 'administracion'));
    }

    public static function esAdministradorCorporativo(Empleado $empleado): bool
    {
        return static::administradoresCorporativos($empleado->empresa_id)->whereKey($empleado->id)->exists();
    }
}
