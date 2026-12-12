<?php

namespace App\Http\Controllers;

use App\Models\User;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    /**
     * Lista de permisos; `solo_super_admin` indica los que no se pueden
     * marcar en ningún otro rol (la pantalla los muestra bloqueados).
     */
    public function index()
    {
        $permisos = Permission::where('guard_name', 'sanctum_staff')->orderBy('name')->pluck('name')
            ->map(fn ($nombre) => [
                'name' => $nombre,
                'solo_super_admin' => in_array($nombre, User::PERMISOS_SOLO_SUPER_ADMIN, true),
            ]);

        return response()->json(['data' => $permisos]);
    }
}
