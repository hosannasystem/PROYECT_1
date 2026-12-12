<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Patrón reusable de import masivo por CSV: detección de delimitador,
 * normalización de encoding/NULL y parseo de fechas en formato D/M/Y.
 * `empleados()` queda como ejemplo mínimo (upsert por DNI) — copiá el
 * mismo patrón para importar cualquier otra entidad del dominio real.
 */
class ImportController extends Controller
{
    public function empleados(Request $request)
    {
        set_time_limit(300);

        $request->validate(['archivo' => ['required', 'file', 'mimes:csv,txt']]);

        $creados = 0;
        $actualizados = 0;
        $errores = [];

        DB::transaction(function () use ($request, &$creados, &$actualizados, &$errores) {
            foreach ($this->leerFilas($request->file('archivo')) as $numero => $fila) {
                try {
                    $dni = trim($fila['dni'] ?? '');
                    $nombreCompleto = trim($fila['nombre_completo'] ?? '');
                    $email = trim($fila['email'] ?? '') ?: null;

                    if ($dni === '' || $nombreCompleto === '') {
                        throw new \RuntimeException('Faltan dni o nombre_completo.');
                    }

                    $camposComunes = [
                        'nombre_completo' => $nombreCompleto,
                        'email' => $email,
                        'cargo' => trim($fila['cargo'] ?? '') ?: null,
                        'activo' => $this->aBooleano($fila['activo'] ?? '1'),
                    ];

                    $empleado = Empleado::where('dni', $dni)->first();

                    if ($empleado) {
                        $empleado->update($camposComunes);
                        $actualizados++;
                    } else {
                        Empleado::create([
                            ...$camposComunes,
                            'dni' => $dni,
                            'password' => Hash::make($dni),
                        ]);
                        $creados++;
                    }
                } catch (\Throwable $e) {
                    $errores[] = ['fila' => $numero, 'mensaje' => $e->getMessage()];
                }
            }
        });

        return response()->json(['data' => compact('creados', 'actualizados', 'errores')]);
    }

    private function leerFilas($archivo): \Generator
    {
        $handle = fopen($archivo->getRealPath(), 'r');

        // Descarta el BOM de UTF-8 que suelen dejar los exports de Excel/SSMS.
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // Excel en configuración regional español suele exportar CSV con
        // ";" en vez de ",". Se detecta mirando la primera línea (headers).
        $inicio = ftell($handle);
        $primeraLinea = (string) fgets($handle);
        fseek($handle, $inicio);
        $delimitador = substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',') ? ';' : ',';

        $headers = fgetcsv($handle, 0, $delimitador);

        if (! $headers) {
            fclose($handle);

            return;
        }

        $headers = array_map(fn ($h) => strtolower(trim($this->normalizarValor($h) ?? '')), $headers);

        $numero = 1;
        while (($valores = fgetcsv($handle, 0, $delimitador)) !== false) {
            $numero++;

            if ($valores === [null] || $valores === false) {
                continue;
            }

            $valores = array_map(fn ($v) => $this->normalizarValor($v), $valores);
            $valores = array_slice(array_pad($valores, count($headers), null), 0, count($headers));

            yield $numero => array_combine($headers, $valores);
        }

        fclose($handle);
    }

    /**
     * Los CSV exportados desde Excel/SSMS en Windows en español suelen
     * venir en Windows-1252, no UTF-8 — sin esto, un nombre con tilde o
     * Ñ puede romper el json_encode() de toda la respuesta del import.
     * Además, un export de SQL Server suele escribir el texto literal
     * "NULL" en vez de dejar la celda vacía — se normaliza a null real.
     */
    private function normalizarValor(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $valor = mb_check_encoding($valor, 'UTF-8') ? $valor : mb_convert_encoding($valor, 'UTF-8', 'Windows-1252');

        return strtoupper(trim($valor)) === 'NULL' ? null : $valor;
    }

    private function aBooleano(?string $valor): bool
    {
        return in_array(strtolower(trim((string) $valor)), ['1', 'true', 'si', 'sí'], true);
    }

    private function aFecha(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        // Muchos sistemas legados exportan fechas en formato D/M/Y (ej.
        // "13/10/2014"). Carbon::parse() asume M/D/Y por defecto y, peor
        // que fallar, invierte día/mes en silencio cuando el día es ≤12
        // — por eso se fuerza el formato exacto antes de cualquier otro intento.
        foreach (['j/n/Y', 'Y-m-d'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat($formato, $valor);
                if ($fecha !== false) {
                    return $fecha->toDateString();
                }
            } catch (\Throwable) {
                // probar el siguiente formato
            }
        }

        try {
            return Carbon::parse($valor)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
