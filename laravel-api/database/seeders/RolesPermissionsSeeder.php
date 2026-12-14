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

        // Permisos de administración del sistema (los tiene el Super Admin).
        $permisos = [
            'usuarios.administrar',
            'roles.administrar',
            'empresas.administrar',
        ];

        // Los de empresa que nacen ahora se le dan al gerente (abajo).
        $nuevosDeEmpresa = [];
        foreach ([...$permisos, ...User::PERMISOS_DE_EMPRESA] as $permiso) {
            $creado = Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'sanctum_staff']);
            if ($creado->wasRecentlyCreated && in_array($permiso, User::PERMISOS_DE_EMPRESA, true)) {
                $nuevosDeEmpresa[] = $permiso;
            }
        }

        // Bases creadas con la plantilla original tienen el rol "admin":
        // se renombra (conservando a quién estaba asignado) en vez de crear otro.
        Role::where('name', 'admin')
            ->where('guard_name', 'sanctum_staff')
            ->update(['name' => User::ROL_SUPER_ADMIN]);

        // Regla fija del proyecto: super_admin SIEMPRE tiene todos los
        // permisos del sistema. Cada permiso nuevo de $permisos lo recibe
        // solo. Los de empresa no: él no pertenece a ninguna empresa.
        $superAdmin = Role::firstOrCreate(['name' => User::ROL_SUPER_ADMIN, 'guard_name' => 'sanctum_staff']);
        $superAdmin->syncPermissions($permisos);

        // Gerente de cada empresa. Sus permisos los decide el Super Admin
        // desde "Roles y permisos", y volver a correr este seeder no debe
        // pisar lo que él configuró. Solo recibe, una única vez, los
        // permisos de empresa recién creados (si después el Super Admin
        // se los quita, no vuelven).
        $gerente = Role::firstOrCreate(['name' => User::ROL_GERENTE, 'guard_name' => 'sanctum_staff']);
        $gerente->givePermissionTo($nuevosDeEmpresa);

        // El rol de ejemplo "editor" de la plantilla ya no aplica: el
        // Super Admin no crea usuarios sueltos. Se borra si nadie lo usa.
        $editor = Role::where('name', 'editor')->where('guard_name', 'sanctum_staff')->first();
        if ($editor && ! User::role('editor')->exists()) {
            $editor->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
