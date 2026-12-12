<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permisos = [
            'usuarios.administrar',
            'roles.administrar',
            'empresas.administrar',
        ];

        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'sanctum_staff']);
        }

        // Bases creadas con la plantilla original tienen el rol "admin":
        // se renombra (conservando a quién estaba asignado) en vez de crear otro.
        Role::where('name', 'admin')
            ->where('guard_name', 'sanctum_staff')
            ->update(['name' => User::ROL_SUPER_ADMIN]);

        // Regla fija del proyecto: super_admin SIEMPRE tiene todos los
        // permisos. Cada permiso nuevo del array de arriba lo recibe solo.
        $superAdmin = Role::firstOrCreate(['name' => User::ROL_SUPER_ADMIN, 'guard_name' => 'sanctum_staff']);
        $superAdmin->syncPermissions($permisos);

        // Rol de ejemplo para mostrar el patrón de "no todo es admin" —
        // ajustar/renombrar/borrar al armar el dominio real del proyecto.
        $editor = Role::firstOrCreate(['name' => 'editor', 'guard_name' => 'sanctum_staff']);
        $editor->syncPermissions([]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
