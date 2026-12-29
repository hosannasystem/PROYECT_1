<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Las fotos y los comentarios del «Reporte diario».
 *
 * - Fotos: las sube Producción mientras el reporte está abierto, ya achicadas
 *   por la pantalla. Están en el disco privado solo hasta que el reporte se
 *   aprueba: ahí viajan en el PDF por correo y del servidor se borran (queda el
 *   título, con «ruta» en NULL).
 * - Comentarios: uno por área y día. Cada área escribe el suyo, también antes de
 *   que Producción empiece, hasta que el reporte se aprueba. El de supervisión
 *   (el cliente) se llena a mano en el PDF.
 */
class PanelReporteDiario
{
    public const MAX_FOTOS = 9;

    private const DISCO = 'local';

    /** Las áreas que comentan, en el orden del formato: clave => cómo sale. */
    public const COMENTAN = ['residente' => 'Residente de obra', 'calidad' => 'Control de calidad', 'ssoma' => 'Supervisor SSOMA', 'control' => 'Control de proyectos'];

    /** Áreas de obra que entran al reporte solo para comentar: clave => nombre del área. */
    public const AREAS = ['calidad' => 'Control de calidad', 'ssoma' => 'SSOMA'];

    // ───────────────────────── Fotos ─────────────────────────

    /** @return list<array{id: int, titulo: ?string, enviada: bool}> «enviada»: ya no está aquí, viajó en el correo */
    public static function fotos(?ReporteDiario $r): array
    {
        return $r ? DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->orderBy('id')->get(['id', 'titulo', 'ruta'])->map(fn ($f) => ['id' => $f->id, 'titulo' => $f->titulo, 'enviada' => $f->ruta === null])->all() : [];
    }

    /** El JPEG de una foto de ese día. */
    public static function foto(Proyecto $proyecto, string $fecha, int $foto): string
    {
        $ruta = DB::table('reporte_diario_fotos as f')->join('reportes_diarios as r', 'r.id', '=', 'f.reporte_diario_id')
            ->where('r.proyecto_id', $proyecto->id)->whereDate('r.fecha', $fecha)->where('f.id', $foto)->value('f.ruta');
        abort_unless($ruta && Storage::disk(self::DISCO)->exists($ruta), 404, 'Esa foto ya no está.');

        return Storage::disk(self::DISCO)->get($ruta);
    }

    /** Agrega una foto; si el día todavía no tenía reporte, empieza el borrador. */
    public static function subir(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios, UploadedFile $archivo): void
    {
        $datos = @getimagesize($archivo->getRealPath());
        if ($archivo->getSize() > 1024 * 1024 || ! $datos || $datos[2] !== IMAGETYPE_JPEG || $datos[0] * $datos[1] > 4_000_000) {
            throw ValidationException::withMessages(['foto' => 'Esta foto no sirve: vuelve a subirla.']);
        }
        $ruta = "reportes-diarios/{$proyecto->id}/$fecha-".Str::uuid().'.jpg';
        try {
            ReportesDiarios::conAbierto($quien, $proyecto, $fecha, $cambios, function (ReporteDiario $r) use ($ruta, $archivo) {
                if (DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->count() >= self::MAX_FOTOS) {
                    throw ValidationException::withMessages(['foto' => 'Ya hay '.self::MAX_FOTOS.' fotos: elimina una para subir otra.']);
                }
                if (! Storage::disk(self::DISCO)->put($ruta, $archivo->getContent())) {
                    throw ValidationException::withMessages(['foto' => 'No se pudo guardar la foto. Inténtalo otra vez.']);
                }
                DB::table('reporte_diario_fotos')->insert(['reporte_diario_id' => $r->id, 'ruta' => $ruta, 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISCO)->delete($ruta);
            throw $e;
        }
    }

    public static function titular(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios, int $foto, ?string $titulo): void
    {
        $titulo = trim((string) preg_replace('/\s+/u', ' ', (string) $titulo));
        if (mb_strlen($titulo) > 200) {
            throw ValidationException::withMessages(['titulo' => 'El título es muy largo (máximo 200 letras).']);
        }
        ReportesDiarios::conAbierto($quien, $proyecto, $fecha, $cambios, function (ReporteDiario $r) use ($foto, $titulo) {
            $n = DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->where('id', $foto)->update(['titulo' => $titulo === '' ? null : $titulo, 'updated_at' => now()]);
            abort_unless($n, 404, 'Esa foto ya no está.');
        });
    }

    public static function quitar(Empleado $quien, Proyecto $proyecto, string $fecha, int $cambios, int $foto): void
    {
        $ruta = null;
        ReportesDiarios::conAbierto($quien, $proyecto, $fecha, $cambios, function (ReporteDiario $r) use ($foto, &$ruta) {
            $q = DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->where('id', $foto);
            $ruta = $q->value('ruta');
            abort_unless($ruta, 404, 'Esa foto ya no está.');
            $q->delete();
        });
        Storage::disk(self::DISCO)->delete($ruta);
    }

    /** @return list<string> los archivos de un reporte, para borrarlos cuando se borre */
    public static function archivos(ReporteDiario $r): array
    {
        return DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->whereNotNull('ruta')->pluck('ruta')->all();
    }

    /** @param  list<string>  $rutas */
    public static function faltaArchivo(array $rutas): bool
    {
        return collect($rutas)->contains(fn ($r) => ! Storage::disk(self::DISCO)->exists($r));
    }

    /** Las fotos ya viajaron en el correo: queda su título. */
    public static function soloTitulos(ReporteDiario $r): void
    {
        DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->update(['ruta' => null, 'updated_at' => now()]);
    }

    /** Se va a corregir un reporte ya enviado por correo: Producción sube sus fotos otra vez. */
    public static function quitarEnviadas(ReporteDiario $r): void
    {
        DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->whereNull('ruta')->delete();
    }

    /** @param  list<string>  $rutas */
    public static function borrarArchivos(array $rutas): void
    {
        Storage::disk(self::DISCO)->delete($rutas);
    }

    /** Al enviar, cada foto lleva su título. */
    public static function exigirTitulos(?ReporteDiario $r): void
    {
        $faltan = $r ? DB::table('reporte_diario_fotos')->where('reporte_diario_id', $r->id)->whereNull('titulo')->count() : 0;
        if ($faltan) {
            throw ValidationException::withMessages(['fotos' => $faltan === 1 ? 'Falta el título de una foto.' : "Falta el título de $faltan fotos."]);
        }
    }

    // ───────────────────────── Comentarios ─────────────────────────

    /** Con qué registro comenta esa cuenta por esa área, o null. */
    public static function comenta(CuentaEmpleado $cuenta, Proyecto $proyecto, string $area): ?Empleado
    {
        return match ($area) {
            'residente' => Presupuesto::residente($cuenta, $proyecto),
            'control' => Presupuesto::editor($cuenta, $proyecto),
            default => $cuenta->empresa_id !== $proyecto->empresa_id ? null : ReportesDiarios::deArea($cuenta, [self::AREAS[$area]])
                ->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->first(),
        };
    }

    /** Los de ese día, todas las áreas. $cuenta: para saber cuál puede escribir (null = ninguno). */
    public static function comentarios(Proyecto $proyecto, string $fecha, ?CuentaEmpleado $cuenta): array
    {
        $hechos = DB::table('reporte_diario_comentarios')->where('proyecto_id', $proyecto->id)->whereDate('fecha', $fecha)->get()->keyBy('area');
        $fijo = self::fijo($proyecto, $fecha);

        return collect(self::COMENTAN)->map(fn ($titulo, $area) => [
            'area' => $area, 'titulo' => $titulo, 'texto' => $hechos[$area]->texto ?? null, 'autor' => $hechos[$area]->autor_nombre ?? null,
            'puede' => ! $fijo && $cuenta !== null && self::comenta($cuenta, $proyecto, $area) !== null,
        ])->values()->all();
    }

    /** Vacío = se quita. */
    public static function comentar(Empleado $quien, Proyecto $proyecto, string $fecha, string $area, ?string $texto): void
    {
        $texto = trim(str_replace("\r\n", "\n", (string) $texto));
        if (mb_strlen($texto) > 3000) {
            throw ValidationException::withMessages(['texto' => 'El comentario es muy largo (máximo 3000 letras).']);
        }
        ReportesDiarios::cronograma($proyecto, $fecha);
        DB::transaction(function () use ($quien, $proyecto, $fecha, $area, $texto) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first(); // que no lo aprueben mientras tanto
            if (self::fijo($proyecto, $fecha)) {
                throw ValidationException::withMessages(['texto' => 'Este reporte ya quedó aprobado o cerrado: los comentarios no se cambian.']);
            }
            $clave = ['proyecto_id' => $proyecto->id, 'fecha' => $fecha, 'area' => $area];
            if ($texto === '') {
                DB::table('reporte_diario_comentarios')->where($clave)->delete();

                return;
            }
            DB::table('reporte_diario_comentarios')->upsert([$clave + ['texto' => $texto, 'autor_id' => $quien->id, 'autor_nombre' => mb_strtoupper($quien->nombre_completo), 'created_at' => now(), 'updated_at' => now()]],
                ['proyecto_id', 'fecha', 'area'], ['texto', 'autor_id', 'autor_nombre', 'updated_at']);
        });
    }

    private static function fijo(Proyecto $proyecto, string $fecha): bool
    {
        return ReporteDiario::where('proyecto_id', $proyecto->id)->whereDate('fecha', '>=', $fecha)->where('estado', ReporteDiario::APROBADO)->exists();
    }
}
