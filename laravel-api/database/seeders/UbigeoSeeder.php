<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga el ubigeo oficial del INEI (25 departamentos, 196 provincias,
 * 1892 distritos) desde database/data/ubigeo_peru.csv.
 *
 * Origen de los datos: github.com/jmcastagnetto/ubigeo-peru-aumentado
 * (columnas inei, departamento, provincia, distrito). Se puede correr
 * varias veces: actualiza lo que ya existe sin duplicar.
 */
class UbigeoSeeder extends Seeder
{
    public function run(): void
    {
        $ruta = database_path('data/ubigeo_peru.csv');
        $archivo = fopen($ruta, 'r') ?: throw new RuntimeException("No se pudo abrir $ruta");

        fgetcsv($archivo, null, ',', '"', ''); // encabezado

        $departamentos = [];
        $provincias = [];
        $distritos = [];

        while (($fila = fgetcsv($archivo, null, ',', '"', '')) !== false) {
            [$codigo, $departamento, $provincia, $distrito] = $fila;

            $departamentos[substr($codigo, 0, 2)] = ['id' => substr($codigo, 0, 2), 'nombre' => $departamento];
            $provincias[substr($codigo, 0, 4)] = ['id' => substr($codigo, 0, 4), 'departamento_id' => substr($codigo, 0, 2), 'nombre' => $provincia];
            $distritos[] = ['id' => $codigo, 'provincia_id' => substr($codigo, 0, 4), 'nombre' => $distrito];
        }

        fclose($archivo);

        DB::transaction(function () use ($departamentos, $provincias, $distritos) {
            DB::table('departamentos')->upsert(array_values($departamentos), ['id'], ['nombre']);
            DB::table('provincias')->upsert(array_values($provincias), ['id'], ['departamento_id', 'nombre']);

            foreach (array_chunk($distritos, 500) as $lote) {
                DB::table('distritos')->upsert($lote, ['id'], ['provincia_id', 'nombre']);
            }
        });
    }
}
