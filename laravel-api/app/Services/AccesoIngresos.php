<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Quién registra los ingresos de la empresa: clientes, ventas, préstamos y
 * cobros. Una sola configuración para todo, que elige el gerente. Ver, los
 * ven siempre el gerente, el administrador corporativo y Tesorería.
 */
class AccesoIngresos
{
    /** empresas.ingresos_por => quiénes. En el orden del usuario: A, B, C, D, E y F. */
    public const OPCIONES = [
        'gerente' => ['gerente'],
        'gerente_tesorero' => ['gerente', 'tesorero'],
        'tesorero' => ['tesorero'],
        'todos' => ['gerente', 'administrador', 'tesorero'],
        'gerente_administrador' => ['gerente', 'administrador'],
        'administrador' => ['administrador'],
    ];

    public static function quien(int $empresaId): string
    {
        return DB::table('empresas')->where('id', $empresaId)->value('ingresos_por');
    }

    public static function ve(User|CuentaEmpleado $u): bool
    {
        return CuentasEmpresa::ve($u);
    }

    public static function realiza(User|CuentaEmpleado $u): bool
    {
        if ($u->empresa_id === null) {
            return false;
        }
        $quienes = self::OPCIONES[self::quien($u->empresa_id)];

        return $u instanceof User ? in_array('gerente', $quienes)
            : (in_array('tesorero', $quienes) && CuentasEmpresa::edita($u)) || (in_array('administrador', $quienes) && CuentasEmpresa::administra($u));
    }

    /** El nombre que queda registrado. */
    public static function nombre(User|CuentaEmpleado $u): string
    {
        return $u instanceof User ? $u->name : $u->nombreCompleto();
    }
}
