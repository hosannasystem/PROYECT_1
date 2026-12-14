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

        // Gerente de cada empresa. Solo se crea si falta: sus permisos los
        // decide el Super Admin desde "Roles y permisos", y volver a correr
        // este seeder no debe pisar lo que él configuró.
        Role::firstOrCreate(['name' => User::ROL_GERENTE, 'guard_name' => 'sanctum_staff']);

        // El rol de ejemplo "editor" de la plantilla ya no aplica: el
        // Super Admin no crea usuarios sueltos. Se borra si nadie lo usa.
        $editor = Role::where('name', 'editor')->where('guard_name', 'sanctum_staff')->first();
        if ($editor && ! User::role('editor')->exists()) {
            $editor->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
