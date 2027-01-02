<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Rubros de proveedores»: a qué se dedica cada uno (hospedaje, ferretería...).
 * Logística los elige al crear el link y quien se registra con él los recibe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rubros_proveedor', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('nombre', 100);
            $t->string('clave', 20)->nullable(); // los que usan los pedidos: no se desactivan
            $t->boolean('activo')->default(true);
            $t->timestamps();
            $t->unique(['empresa_id', 'nombre']);
            $t->unique(['empresa_id', 'clave']);
        });
        DB::statement("ALTER TABLE rubros_proveedor ADD CONSTRAINT rubros_proveedor_nombre_mayusculas CHECK (nombre = upper(nombre) AND nombre = btrim(nombre) AND nombre <> ''),
            ADD CONSTRAINT rubros_proveedor_clave_valida CHECK (clave IS NULL OR (clave IN ('hospedaje', 'alimentacion') AND activo))");

        Schema::create('enlace_proveedor_rubro', function (Blueprint $t) {
            $t->foreignId('enlace_proveedor_id')->constrained('enlaces_proveedor')->cascadeOnDelete();
            $t->foreignId('rubro_id')->constrained('rubros_proveedor')->restrictOnDelete();
            $t->primary(['enlace_proveedor_id', 'rubro_id']);
        });
        Schema::create('proveedor_rubro', function (Blueprint $t) {
            $t->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $t->foreignId('rubro_id')->constrained('rubros_proveedor')->restrictOnDelete();
            $t->primary(['proveedor_id', 'rubro_id']);
            $t->index('rubro_id');
        });

        foreach (['HOSPEDAJE' => 'hospedaje', 'ALIMENTACION' => 'alimentacion', 'FERRETERIA Y MATERIALES' => null, 'ALQUILER DE EQUIPOS' => null, 'SERVICIOS GENERALES' => null] as $nombre => $clave) {
            DB::statement('INSERT INTO rubros_proveedor (empresa_id, nombre, clave, created_at, updated_at) SELECT id, ?, ?, now(), now() FROM empresas', [$nombre, $clave]);
        }
        // Los que ya dan hospedaje o alimentación: tienen pedidos, precios o un requerimiento de ese tipo.
        foreach (['hospedaje' => ['pedidos_hospedaje'], 'alimentacion' => ['pedidos_alimentacion', 'precios_alimentacion']] as $clave => $tablas) {
            $con = implode(' OR ', array_map(fn ($x) => "EXISTS (SELECT 1 FROM $x x WHERE x.proveedor_id = p.id)", $tablas));
            DB::statement("INSERT INTO proveedor_rubro (proveedor_id, rubro_id) SELECT p.id, r.id FROM proveedores p JOIN rubros_proveedor r ON r.empresa_id = p.empresa_id AND r.clave = ?
                WHERE $con OR EXISTS (SELECT 1 FROM requerimiento_envios e JOIN requerimientos q ON q.id = e.requerimiento_id JOIN tipos_requerimiento t ON t.id = q.tipo_requerimiento_id
                    WHERE e.proveedor_id = p.id AND t.clase = 'restringido' AND t.nombre LIKE ?)", [$clave, $clave === 'hospedaje' ? '%HOSPED%' : '%ALIMENT%']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedor_rubro');
        Schema::dropIfExists('enlace_proveedor_rubro');
        Schema::dropIfExists('rubros_proveedor');
    }
};
