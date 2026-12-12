<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cada usuario de staff pertenece a una empresa, salvo el Super Admin
 * (empresa_id vacío = está por encima de todas las empresas).
 * `debe_cambiar_password`: el gerente nace con contraseña temporal y el
 * sistema lo obliga a cambiarla en su primer ingreso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('empresa_id')->nullable()->after('id')
                ->constrained('empresas')->restrictOnDelete();
            $table->boolean('debe_cambiar_password')->default(false)->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('empresa_id');
            $table->dropColumn('debe_cambiar_password');
        });
    }
};
