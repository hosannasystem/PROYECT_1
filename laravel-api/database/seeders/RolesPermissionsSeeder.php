<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permisos = [
            'usuarios.administrar',
            'roles.administrar',
        ];

        foreach ($permisos as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'sanctum_staff']);
        }

        // Regla fija del proyecto: admin SIEMPRE tiene todos los permisos.
        // Cada vez que se agregue un permiso nuevo al array de arriba,
        // sumarlo también acá.
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'sanctum_staff']);
        $admin->syncPermissions($permisos);

        // Rol de ejemplo para mostrar el patrón de "no todo es admin" —
        // ajustar/renombrar/borrar al armar el dominio real del proyecto.
        $editor = Role::firstOrCreate(['name' => 'editor', 'guard_name' => 'sanctum_staff']);
        $editor->syncPermissions([]);
    }
}
