<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\User;
use App\Services\AccesoKardexEpp;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * «Ver kardex de EPP» (/empleado/ver-kardex-epp y /staff/ver-kardex-epp):
 * SOLO VER lo que llena el almacenero. Residente, Producción (solo
 * construcción civil) y Recursos Humanos de la obra; Recursos Humanos y
 * administrador corporativos y el gerente, todas (ver AccesoKardexEpp).
 */
class VerKardexEppController extends KardexEppController
{
    protected function obras(Request $request): Collection
    {
        $obras = AccesoKardexEpp::proyectos($request->user());
        // El gerente siempre entra, aunque todavía no haya proyectos.
        abort_if($obras->isEmpty() && ! $request->user() instanceof User, 403, 'No tienes acceso al kardex de EPP de ninguna obra.');

        return $obras;
    }

    protected function obraParaVer(Request $request): Proyecto
    {
        $obra = AccesoKardexEpp::proyectos($request->user())->firstWhere('id', (int) $request->input('proyecto_id'));
        abort_unless($obra, 403, 'No tienes acceso al kardex de EPP de esa obra.');

        return $obra;
    }
}
