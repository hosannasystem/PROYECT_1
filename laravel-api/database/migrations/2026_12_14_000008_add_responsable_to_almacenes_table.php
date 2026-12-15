<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Responsable de cada almacén: UN empleado (opcional). Una persona puede
 * estar a cargo de varios almacenes. Las reglas (lugar, activo, área con
 * el módulo Almacén) las revisa AlmacenController al guardar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('almacenes', function (Blueprint $table) {
            $table->foreignId('responsable_id')->nullable()->after('proyecto_id')->constrained('empleados')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('almacenes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('responsable_id');
        });
    }
};
