<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Actas de inspección, segunda parte: envío por correo y aprobación del jefe.
 * «fotos» solo tiene el nombre y el comentario de cada campo: las imágenes no
 * se guardan, viajan en el PDF del correo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipo_actas', function (Blueprint $table) {
            $table->jsonb('fotos')->default('[]');
            $table->timestamp('enviado_en')->nullable();
            $table->string('enviado_nombre', 200)->nullable();
            $table->string('enviado_cargo', 120)->nullable();
            $table->string('enviado_correo', 150)->nullable();
            $table->unsignedInteger('envios')->default(0);
            $table->timestamp('aprobado_en')->nullable();
            $table->string('aprobado_nombre', 200)->nullable();
            $table->string('aprobado_cargo', 120)->nullable();
            $table->string('devuelto_motivo', 500)->nullable();
            $table->string('devuelto_nombre', 200)->nullable();
        });
        DB::statement('ALTER TABLE equipo_actas ADD CONSTRAINT equipo_actas_envio_ok CHECK (
            (enviado_en IS NULL) = (enviado_nombre IS NULL) AND (enviado_en IS NULL) = (enviado_correo IS NULL)
            AND (aprobado_en IS NULL) = (aprobado_nombre IS NULL) AND (aprobado_en IS NULL OR enviado_en IS NOT NULL)
            AND (devuelto_motivo IS NULL) = (devuelto_nombre IS NULL) AND (devuelto_motivo IS NULL OR enviado_en IS NULL))');
        DB::statement('CREATE INDEX equipo_actas_por_aprobar ON equipo_actas (proyecto_id) WHERE aprobado_en IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS equipo_actas_por_aprobar');
        DB::statement('ALTER TABLE equipo_actas DROP CONSTRAINT IF EXISTS equipo_actas_envio_ok');
        Schema::table('equipo_actas', fn (Blueprint $table) => $table->dropColumn([
            'fotos', 'enviado_en', 'enviado_nombre', 'enviado_cargo', 'enviado_correo', 'envios',
            'aprobado_en', 'aprobado_nombre', 'aprobado_cargo', 'devuelto_motivo', 'devuelto_nombre',
        ]));
    }
};
