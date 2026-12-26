<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chats (solo texto; los mensajes no se borran ni se corrigen).
 *
 * - chats: una conversación entre dos áreas (cada una en su obra o en la
 *   oficina central) o entre Logística y un proveedor. Nace con el primer mensaje.
 * - chat_mensajes: «lado» dice cuál de los dos escribió. En los de proveedores,
 *   a = Logística y b = el proveedor.
 * - chat_lecturas: hasta dónde leyó cada persona.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('clave', 60); // los dos lados, en orden: así no se repite
            foreach (['a', 'b'] as $x) {
                $table->foreignId("area_{$x}_id")->nullable()->constrained('areas')->restrictOnDelete();
                $table->foreignId("obra_{$x}_id")->nullable()->constrained('proyectos')->restrictOnDelete(); // null = oficina central
                $table->index(["area_{$x}_id", "obra_{$x}_id"]);
            }
            $table->foreignId('proveedor_id')->nullable()->unique()->constrained('proveedores')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['empresa_id', 'clave']);
        });
        DB::statement('ALTER TABLE chats ADD CONSTRAINT chats_ok CHECK ((proveedor_id IS NULL AND area_a_id IS NOT NULL AND area_b_id IS NOT NULL) OR (proveedor_id IS NOT NULL AND area_a_id IS NULL AND area_b_id IS NULL AND obra_a_id IS NULL AND obra_b_id IS NULL))');

        Schema::create('chat_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('chats')->cascadeOnDelete();
            $table->char('lado', 1);
            $table->string('autor', 30); // empleado:12, staff:3, proveedor:7
            $table->string('autor_nombre', 200);
            $table->text('texto');
            $table->timestamp('created_at');
            $table->index(['chat_id', 'id']);
        });
        DB::statement("ALTER TABLE chat_mensajes ADD CONSTRAINT chat_mensajes_ok CHECK (lado IN ('a', 'b') AND btrim(texto) <> '' AND char_length(texto) <= 2000)");

        Schema::create('chat_lecturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained('chats')->cascadeOnDelete();
            $table->char('lado', 1);
            $table->string('lector', 30);
            $table->unsignedBigInteger('hasta'); // id del último mensaje leído
            $table->timestamps();
            $table->unique(['chat_id', 'lector', 'lado']);
        });
    }

    public function down(): void
    {
        foreach (['chat_lecturas', 'chat_mensajes', 'chats'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
