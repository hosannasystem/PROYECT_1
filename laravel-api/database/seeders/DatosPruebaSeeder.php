<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatosPruebaSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@proyecto1.local'],
            ['name' => 'Super Admin', 'password' => 'Admin1234!', 'activo' => true]
        );
        $admin->syncRoles([User::ROL_SUPER_ADMIN]);

        // Los empleados ya no se siembran: los registra el gerente de cada
        // empresa desde la pantalla Empleados.
    }
}
