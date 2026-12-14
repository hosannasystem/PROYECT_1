<?php

namespace Database\Seeders;

use App\Models\Empleado;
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

        Empleado::firstOrCreate(
            ['email' => 'empleado@proyecto1.local'],
            [
                'dni' => '00000001',
                'nombre_completo' => 'Empleado de Prueba',
                'password' => 'Empleado1234!',
                'cargo' => 'Asistente administrativo',
                'activo' => true,
            ]
        );
    }
}
