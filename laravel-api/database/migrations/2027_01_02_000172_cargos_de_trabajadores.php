<?php

use App\Models\RrhhCargo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lista de CARGOS de cada empresa (la edita Recursos Humanos). Empieza con
 * los cuatro iniciales y los que ya tienen sus trabajadores. El mismo cargo
 * escrito sin tilde («PEON») pasa a escribirse como en la lista.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rrhh_cargos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->smallInteger('orden');
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });
        DB::statement("ALTER TABLE rrhh_cargos ADD CONSTRAINT rrhh_cargos_nombre_ok CHECK (btrim(nombre) <> '' AND nombre = upper(nombre))");

        foreach (DB::table('empresas')->orderBy('id')->pluck('id') as $empresa) {
            $lista = [];
            foreach (RrhhCargo::INICIALES as $nombre) {
                $lista[RrhhCargo::clave($nombre)] = $nombre;
            }
            $usados = DB::table('trabajadores')->where('empresa_id', $empresa)->whereNotNull('cargo')->distinct()->orderBy('cargo')->pluck('cargo');
            foreach ($usados as $cargo) {
                $bueno = $lista[RrhhCargo::clave($cargo)] ??= $cargo;
                if ($bueno !== $cargo) {
                    DB::table('trabajadores')->where('empresa_id', $empresa)->where('cargo', $cargo)->update(['cargo' => $bueno]);
                }
            }
            DB::table('rrhh_cargos')->insert(collect(array_values($lista))->map(fn ($n, $i) => [
                'empresa_id' => $empresa, 'orden' => $i + 1, 'nombre' => $n, 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
            ])->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rrhh_cargos');
    }
};
