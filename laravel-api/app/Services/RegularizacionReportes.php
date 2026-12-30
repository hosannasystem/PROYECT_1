<?php

namespace App\Services;

use App\Models\Cronograma;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\RegularizacionReporte;
use App\Models\ReporteDiario;
use App\Models\Valorizacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Regularizar días anteriores»: Control de proyecto abre, con su motivo, unas
 * fechas pasadas de la obra. Mientras está abierta, en esos días:
 *
 * - Producción llena o corrige aunque ya haya reportes aprobados después, y
 *   Control de proyecto puede observar uno aprobado que no sea el último.
 * - Las horas y el consumo son opcionales: de días pasados puede no haber datos.
 * - Pasar del metrado base cuenta también lo ya reportado en días posteriores.
 * - El residente puede retirar la conformidad de una valorización que los toque
 *   (CierreValorizacion::retirar), y ninguna que los toque se cierra.
 *
 * Una abierta por obra; se termina cuando no queda ningún reporte a medias.
 */
class RegularizacionReportes
{
    public static function activa(Proyecto $proyecto): ?RegularizacionReporte
    {
        return RegularizacionReporte::where('proyecto_id', $proyecto->id)->whereNull('cerrado_en')->first();
    }

    public static function incluye(Proyecto $proyecto, string $fecha): bool
    {
        return (bool) self::activa($proyecto)?->incluye($fecha);
    }

    /** La abierta, si tiene algún día de esa valorización. */
    public static function de(Proyecto $proyecto, Valorizacion $v): ?RegularizacionReporte
    {
        $r = self::activa($proyecto);

        return $r && $r->desde->toDateString() <= $v->hasta->toDateString() && $r->hasta->toDateString() >= $v->desde->toDateString() ? $r : null;
    }

    public static function abrir(Empleado $quien, Proyecto $proyecto, string $desde, string $hasta, string $motivo): void
    {
        DB::transaction(function () use ($quien, $proyecto, $desde, $hasta, $motivo) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            if ($r = self::activa($proyecto)) {
                self::error('regularizacion', "Ya hay una regularización abierta, del {$r->fechas()}. Termínala antes de abrir otra.");
            }
            $inicio = Cronograma::vigente($proyecto)?->periodos->first()?->desde;
            if (! $inicio) {
                self::error('regularizacion', 'Esta obra todavía no tiene un cronograma conforme.');
            }
            if ($desde < $inicio->toDateString()) {
                self::error('desde', "La obra empieza el {$inicio->format('d/m/Y')} según su cronograma.");
            }
            if ($hasta >= ReportesDiarios::hoy()) {
                self::error('hasta', 'Solo se regularizan días que ya pasaron: elige hasta ayer.');
            }
            if ($hasta < $desde) {
                self::error('hasta', 'La fecha final es antes que la inicial.');
            }
            $motivo = trim((string) preg_replace('/\s+/u', ' ', $motivo));
            if ($motivo === '' || mb_strlen($motivo) > 500) {
                self::error('motivo', $motivo === '' ? 'Escribe el motivo.' : 'El motivo puede tener hasta 500 letras.');
            }
            (new RegularizacionReporte)->forceFill(['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'desde' => $desde, 'hasta' => $hasta, 'motivo' => $motivo,
                'abierto_por' => $quien->id, 'abierto_nombre' => mb_strtoupper($quien->nombre_completo)])->save();
        });
    }

    public static function terminar(Empleado $quien, Proyecto $proyecto, int $id): void
    {
        DB::transaction(function () use ($quien, $proyecto, $id) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $r = self::activa($proyecto);
            if ($r?->id !== $id) {
                self::error('regularizacion', 'Esa regularización ya se terminó. Vuelve a cargar la página.');
            }
            if ($faltan = self::pendientes($proyecto, $r)) {
                self::error('regularizacion', 'Primero falta aprobar el reporte del '.implode(', ', array_map(fn ($f) => CarbonImmutable::parse($f)->format('d/m/Y'), array_slice($faltan, 0, 5))).(count($faltan) > 5 ? '…' : '').'. Si un borrador sobra, Producción lo elimina.');
            }
            $r->forceFill(['cerrado_por' => $quien->id, 'cerrado_nombre' => mb_strtoupper($quien->nombre_completo), 'cerrado_en' => now()])->save();
        });
    }

    /**
     * Para la pantalla: la abierta con lo que falta, y las terminadas.
     *
     * @return array{activa: ?array<string, mixed>, anteriores: list<array<string, mixed>>}
     */
    public static function vista(Proyecto $proyecto): array
    {
        $datos = fn (RegularizacionReporte $r) => ['id' => $r->id, 'desde' => $r->desde->toDateString(), 'hasta' => $r->hasta->toDateString(), 'motivo' => $r->motivo,
            'abierto_nombre' => $r->abierto_nombre, 'abierto_en' => $r->created_at->toIso8601String(), 'cerrado_nombre' => $r->cerrado_nombre, 'cerrado_en' => $r->cerrado_en?->toIso8601String()];
        [$abiertas, $anteriores] = RegularizacionReporte::where('proyecto_id', $proyecto->id)->orderByDesc('id')->get()->partition(fn ($r) => $r->cerrado_en === null);
        $r = $abiertas->first();

        return ['activa' => $r ? $datos($r) + [
            'pendientes' => self::pendientes($proyecto, $r),
            // Los que esperan la revisión de Control de proyecto, en orden.
            'enviados' => ReporteDiario::where('proyecto_id', $proyecto->id)->whereBetween('fecha', [$r->desde->toDateString(), $r->hasta->toDateString()])->where('estado', ReporteDiario::ENVIADO)->orderBy('fecha')->get()
                ->map(fn ($x) => ['fecha' => $x->fecha->toDateString(), 'cambios' => $x->cambios])->all(),
            'aprobados' => ReporteDiario::where('proyecto_id', $proyecto->id)->whereBetween('fecha', [$r->desde->toDateString(), $r->hasta->toDateString()])->where('estado', ReporteDiario::APROBADO)->count(),
            // Mientras sigan cerradas, los días de sus fechas no se tocan.
            'valorizaciones' => Valorizacion::where('proyecto_id', $proyecto->id)->whereNotNull('cerrado_en')->whereDate('desde', '<=', $r->hasta)->whereDate('hasta', '>=', $r->desde)->orderBy('numero')->get()
                ->map(fn (Valorizacion $v) => ['numero' => $v->numero, 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(), 'conforme' => $v->conforme_en !== null])->all(),
            'excesos' => self::excesos($proyecto),
        ] : null, 'anteriores' => $anteriores->map($datos)->values()->all()];
    }

    /** Los días de esas fechas con el reporte a medias. @return list<string> */
    private static function pendientes(Proyecto $proyecto, RegularizacionReporte $r): array
    {
        return ReporteDiario::where('proyecto_id', $proyecto->id)->whereBetween('fecha', [$r->desde->toDateString(), $r->hasta->toDateString()])->where('estado', '<>', ReporteDiario::APROBADO)
            ->orderBy('fecha')->get()->map(fn ($x) => $x->fecha->toDateString())->all();
    }

    /** Las partidas que suman más que su metrado base en todos los reportes: puede ser algo contado dos veces. */
    private static function excesos(Proyecto $proyecto): array
    {
        return DB::table('reporte_diario_partidas as x')->join('reportes_diarios as r', 'r.id', '=', 'x.reporte_diario_id')->join('presupuesto_partidas as p', 'p.id', '=', 'x.presupuesto_partida_id')
            ->where('r.proyecto_id', $proyecto->id)->groupBy('p.id', 'p.item', 'p.descripcion', 'p.unidad', 'p.metrado', 'p.orden')->havingRaw('SUM(x.metrado) > p.metrado')->orderBy('p.orden')
            ->get(['p.item', 'p.descripcion', 'p.unidad', 'p.metrado', DB::raw('SUM(x.metrado) AS reportado')])->map(fn ($x) => (array) $x)->all();
    }

    private static function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => [$mensaje]]);
    }
}
