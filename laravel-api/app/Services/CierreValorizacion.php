<?php

namespace App\Services;

use App\Models\Cronograma;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\Proyecto;
use App\Models\ReporteDiario;
use App\Models\Valorizacion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El camino de una valorización abierta: Control de proyecto ajusta metrados
 * con su motivo y la cierra; el residente le da su conformidad o la observa y
 * vuelve a abrirse. Se cierran en orden. Al cerrar quedan fijos sus metrados,
 * precios, montos y pago (MontosValorizacion, PagoValorizacion), y los reportes diarios de sus fechas. Con la conformidad ya no hay vuelta atrás,
 * salvo que Control de proyecto esté regularizando sus fechas (RegularizacionReportes) y el residente la retire con su motivo.
 */
class CierreValorizacion
{
    /** Con metrado null quita el ajuste y vuelve a lo de los reportes. */
    public static function ajustar(Empleado $quien, Proyecto $proyecto, int $id, int $partida, ?string $metrado, ?string $motivo): void
    {
        self::con($proyecto, $id, null, function (Valorizacion $v, Presupuesto $p, Collection $todas) use ($quien, $proyecto, $partida, $metrado, $motivo) {
            self::exigirAbierta($v);
            $suyo = DB::table('valorizacion_ajustes')->where('valorizacion_id', $v->id)->where('presupuesto_partida_id', $partida);
            if ($metrado === null) {
                $suyo->delete();
            } else {
                $f = ResumenMetrados::filas($proyecto, $p, $todas)->first(fn ($f) => $f['id'] === $partida && ! $f['es_titulo']);
                if (! $f) {
                    self::error('partida_id', 'Esa partida no se valoriza en esta obra. Vuelve a cargar la página.');
                }
                $metrado = trim($metrado);
                if (! preg_match('/^\d{1,9}(\.\d{1,4})?$/D', $metrado)) {
                    self::error('metrado', 'Escribe el metrado como número, con 4 decimales como máximo. Si no se valoriza nada, escribe 0.');
                }
                $motivo = trim((string) preg_replace('/\s+/u', ' ', (string) $motivo));
                if ($motivo === '' || mb_strlen($motivo) > 500) {
                    self::error('motivo', $motivo === '' ? 'Escribe el motivo del ajuste.' : 'El motivo puede tener hasta 500 letras.');
                }
                // Lo que queda del metrado base sin lo de las demás valorizaciones, también las que siguen.
                $otras = collect((array) $f['ejecutado'])->except($v->numero);
                $libre = bcsub($f['metrado'] ?? '0', $otras->filter(fn ($m, $n) => $n < $v->numero)->reduce(fn ($t, $m) => bcadd($t, $m, 4), '0'), 4);
                $libre = bccomp($libre, '0', 4) < 0 ? '0.0000' : $libre;
                if (bccomp($metrado, $libre, 4) > 0) {
                    self::error('metrado', 'Como máximo '.self::numero($libre).': es lo que falta para llegar al metrado base. Lo que pasa se cobra como adicional.');
                }
                DB::table('valorizacion_ajustes')->upsert([['valorizacion_id' => $v->id, 'presupuesto_partida_id' => $partida, 'metrado' => $metrado, 'motivo' => $motivo,
                    'ajustado_por' => $quien->id, 'ajustado_nombre' => mb_strtoupper($quien->nombre_completo), 'created_at' => now(), 'updated_at' => now()]],
                    ['valorizacion_id', 'presupuesto_partida_id'], ['metrado', 'motivo', 'ajustado_por', 'ajustado_nombre', 'updated_at']);
            }
            $v->forceFill(['cambios' => $v->cambios + 1])->save();
        });
    }

    /** Lo que se cobra de «otros costos» del presupuesto en esa valorización. */
    public static function otros(Proyecto $proyecto, int $id, int $cambios, string $monto): void
    {
        self::con($proyecto, $id, $cambios, function (Valorizacion $v, Presupuesto $p, Collection $todas) use ($monto) {
            self::exigirAbierta($v);
            if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/D', $monto)) {
                self::error('monto', 'Escribe el monto como número, con 2 decimales como máximo. Si no se cobra nada, escribe 0.');
            }
            $libre = MontosValorizacion::otrosLibre($p, $todas, $v);
            if (bccomp($monto, $libre, 2) > 0) {
                self::error('monto', 'Como máximo '.number_format((float) $libre, 2).': es lo que falta cobrar de los otros costos del presupuesto.');
            }
            $v->forceFill(['otros_costos' => $monto, 'cambios' => $v->cambios + 1])->save();
        });
    }

    /** Descuentos y reajustes de una valorización. @param  array<string, mixed>  $x */
    public static function pago(Proyecto $proyecto, int $id, int $cambios, array $x): void
    {
        self::con($proyecto, $id, $cambios, function (Valorizacion $v, Presupuesto $p, Collection $todas) use ($proyecto, $x) {
            self::exigirAbierta($v);
            $v->forceFill(PagoValorizacion::revisar($x) + ['cambios' => $v->cambios + 1])->save();
            PagoValorizacion::exigirPosible($proyecto, $p, $todas, $v);
        });
    }

    public static function cerrar(Empleado $quien, Proyecto $proyecto, int $id, int $cambios): void
    {
        self::con($proyecto, $id, $cambios, function (Valorizacion $v, Presupuesto $p, Collection $todas) use ($quien, $proyecto) {
            self::exigirAbierta($v);
            if ($impide = self::impide($proyecto, $v, $todas, $p)) {
                self::error('valorizacion', $impide);
            }
            $cobro = MontosValorizacion::porCerrar($proyecto, $p, $todas, $v);
            $pago = PagoValorizacion::porCerrar(PagoValorizacion::todas($proyecto, $p, $todas)[$v->id]);
            $filas = ResumenMetrados::filas($proyecto, $p, $todas)->where('es_titulo', false)
                ->map(fn ($f) => ['valorizacion_id' => $v->id, 'presupuesto_partida_id' => $f['id'], 'propuesto' => $f['propuesto']->{$v->numero} ?? '0', 'metrado' => $f['ejecutado']->{$v->numero} ?? '0'] + $cobro['partidas'][$f['id']])
                ->filter(fn ($x) => (float) $x['propuesto'] > 0 || (float) $x['metrado'] > 0);
            foreach ($filas->chunk(1000) as $grupo) {
                DB::table('valorizacion_metrados')->insert($grupo->values()->all());
            }
            $v->forceFill($cobro['montos'] + $pago + ['cerrado_por' => $quien->id, 'cerrado_nombre' => mb_strtoupper($quien->nombre_completo), 'cerrado_en' => now(), 'cambios' => $v->cambios + 1,
                'observado_por' => null, 'observado_nombre' => null, 'observado_en' => null, 'observacion' => null])->save();
        });
    }

    /** Control de proyecto la vuelve a abrir antes de la conformidad. */
    public static function reabrir(Proyecto $proyecto, int $id, int $cambios): void
    {
        self::con($proyecto, $id, $cambios, function (Valorizacion $v) {
            self::exigirPorConformar($v);
            self::abrir($v);
        });
    }

    /** El residente da su conformidad o, con $observacion, la devuelve a Control de proyecto. */
    public static function revisar(Empleado $residente, Proyecto $proyecto, int $id, int $cambios, bool $conforme, ?string $observacion): void
    {
        self::con($proyecto, $id, $cambios, function (Valorizacion $v) use ($residente, $conforme, $observacion) {
            self::exigirPorConformar($v);
            $campo = $conforme ? 'conforme' : 'observado';
            $firma = ["{$campo}_por" => $residente->id, "{$campo}_nombre" => mb_strtoupper($residente->nombre_completo), "{$campo}_en" => now()];
            if ($conforme) {
                $v->forceFill($firma + ['cambios' => $v->cambios + 1])->save();

                return;
            }
            $observacion = trim((string) $observacion);
            if ($observacion === '' || mb_strlen($observacion) > 500) {
                self::error('observacion', $observacion === '' ? 'Escribe qué debe corregir Control de proyecto.' : 'La observación puede tener hasta 500 letras.');
            }
            self::abrir($v, $firma + ['observacion' => $observacion]);
        });
    }

    /** El residente retira su conformidad para regularizar reportes de esas fechas: vuelve a abrirse y queda anotado. */
    public static function retirar(Empleado $residente, Proyecto $proyecto, int $id, int $cambios, ?string $motivo): void
    {
        self::con($proyecto, $id, $cambios, function (Valorizacion $v, Presupuesto $p, Collection $todas) use ($residente, $proyecto, $motivo) {
            if ($impide = self::impideRetirar($proyecto, $v, $todas)) {
                self::error('valorizacion', $impide);
            }
            $motivo = trim((string) preg_replace('/\s+/u', ' ', (string) $motivo));
            if ($motivo === '' || mb_strlen($motivo) > 500) {
                self::error('motivo', $motivo === '' ? 'Escribe por qué retiras tu conformidad.' : 'El motivo puede tener hasta 500 letras.');
            }
            $nombre = mb_strtoupper($residente->nombre_completo);
            DB::table('valorizacion_retiros')->insert(['valorizacion_id' => $v->id, 'motivo' => $motivo, 'retirado_por' => $residente->id, 'retirado_nombre' => $nombre,
                'conforme_nombre' => $v->conforme_nombre, 'conforme_en' => $v->conforme_en, 'created_at' => now(), 'updated_at' => now()]);
            self::abrir($v, ['conforme_por' => null, 'conforme_nombre' => null, 'conforme_en' => null]);
        });
    }

    /** Por qué no se le puede retirar la conformidad, o null. */
    public static function impideRetirar(Proyecto $proyecto, Valorizacion $v, Collection $todas): ?string
    {
        if (! $v->conforme_en) {
            return "La valorización {$v->numero} no tiene conformidad.";
        }
        if (! RegularizacionReportes::de($proyecto, $v)) {
            return 'Solo se retira cuando Control de proyecto abre una regularización de sus fechas, en «Reporte diario».';
        }
        $sigue = $todas->last(fn ($x) => $x->numero > $v->numero && $x->cerrado_en);

        return $sigue ? "Primero hay que abrir la valorización {$sigue->numero}, que se cobra después." : null;
    }

    /** Por qué todavía no se puede cerrar, o null. */
    public static function impide(Proyecto $proyecto, Valorizacion $v, Collection $todas, Presupuesto $p): ?string
    {
        $antes = $todas->first(fn ($x) => $x->numero < $v->numero && ! $x->conforme_en);
        if ($antes) {
            return "Se cierran en orden: primero falta la conformidad de la valorización {$antes->numero}.";
        }
        if ($v->hasta->toDateString() > ReportesDiarios::hoy()) {
            return "Se puede cerrar desde el {$v->hasta->format('d/m/Y')}, su fecha de cierre. Si cierra antes, cambia sus fechas.";
        }
        if ($r = RegularizacionReportes::de($proyecto, $v)) {
            return "Primero hay que terminar la regularización de reportes del {$r->fechas()}, en «Reporte diario».";
        }
        $faltan = ReporteDiario::where('proyecto_id', $proyecto->id)->whereBetween('fecha', [$v->desde->toDateString(), $v->hasta->toDateString()])
            ->where('estado', '<>', ReporteDiario::APROBADO)->orderBy('fecha')->get();
        if ($faltan->isNotEmpty()) {
            return 'Primero falta aprobar el reporte diario del '.$faltan->take(5)->map(fn ($r) => $r->fecha->format('d/m/Y'))->implode(', ').($faltan->count() > 5 ? '…' : '').'.';
        }

        if (! $p->gastos_fijados_en && ($p->gastos_total !== null || (float) $p->utilidad_porcentaje > 0 || (float) $p->otros_costos > 0)) {
            return 'Primero falta la conformidad de los gastos generales, en «Presupuesto base»: de ahí salen los montos que se cobran.';
        }

        return PagoValorizacion::noAlcanza(PagoValorizacion::todas($proyecto, $p, $todas)[$v->id]);
    }

    /** La valorización cerrada que tiene ese día: sus reportes diarios ya no se cambian. */
    public static function avisoDia(Proyecto $proyecto, string $fecha): ?string
    {
        $v = Valorizacion::where('proyecto_id', $proyecto->id)->whereNotNull('cerrado_en')->whereDate('desde', '<=', $fecha)->whereDate('hasta', '>=', $fecha)->first();

        return $v ? "La valorización {$v->numero} ya está cerrada: los reportes diarios de sus fechas no se cambian.".($v->conforme_en ? '' : ' Si hay que corregir, Control de proyecto puede reabrirla.')
            .($v->conforme_en && RegularizacionReportes::incluye($proyecto, $fecha) ? ' Para regularizarlos, el residente debe retirar su conformidad en «Resumen de metrados».' : '') : null;
    }

    /** Lo que espera a esa cuenta: las cerradas sin su conformidad, como residente, y las observadas, como Control de proyecto. */
    public static function pendientes(CuentaEmpleado $cuenta): int
    {
        return Valorizacion::where('empresa_id', $cuenta->empresa_id)->whereNull('conforme_en')->where(fn ($q) => $q->whereNotNull('cerrado_en')->orWhereNotNull('observacion'))->with('proyecto')->get()
            ->filter(fn (Valorizacion $v) => ($v->cerrado_en ? Presupuesto::residente($cuenta, $v->proyecto) : Presupuesto::editor($cuenta, $v->proyecto)) !== null)->count();
    }

    private static function abrir(Valorizacion $v, array $mas = []): void
    {
        DB::table('valorizacion_metrados')->where('valorizacion_id', $v->id)->delete();
        $v->forceFill(['cerrado_por' => null, 'cerrado_nombre' => null, 'cerrado_en' => null, 'cambios' => $v->cambios + 1,
            'costo_directo' => null, 'gastos_generales' => null, 'utilidad' => null, 'igv' => null,
            'amortizacion_directo' => null, 'amortizacion_materiales' => null, 'retencion_porcentaje' => null] + $mas)->save();
    }

    /** Uno a la vez por obra; con $cambios, solo si nadie la cambió mientras se veía. */
    private static function con(Proyecto $proyecto, int $id, ?int $cambios, callable $hacer): void
    {
        DB::transaction(function () use ($proyecto, $id, $cambios, $hacer) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $p = Cronograma::presupuesto($proyecto);
            $todas = Valorizacion::where('proyecto_id', $proyecto->id)->orderBy('numero')->get();
            $v = $todas->firstWhere('id', $id);
            if (! $v || ($cambios !== null && $v->cambios !== $cambios)) {
                self::error('valorizacion', 'Otra persona cambió esta valorización mientras la veías. Vuelve a cargar la página.');
            }
            $hacer($v, $p, $todas);
        });
    }

    private static function exigirAbierta(Valorizacion $v): void
    {
        if ($v->cerrado_en) {
            self::error('valorizacion', "La valorización {$v->numero} ya está cerrada.");
        }
    }

    private static function exigirPorConformar(Valorizacion $v): void
    {
        if (! $v->cerrado_en || $v->conforme_en) {
            self::error('valorizacion', $v->conforme_en ? "La valorización {$v->numero} ya tiene la conformidad del residente: no se puede cambiar." : "La valorización {$v->numero} todavía no está cerrada.");
        }
    }

    private static function numero(string $n): string
    {
        return rtrim(rtrim($n, '0'), '.') ?: '0';
    }

    private static function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => [$mensaje]]);
    }
}
