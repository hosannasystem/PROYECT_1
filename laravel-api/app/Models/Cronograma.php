<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cronograma valorizado de un proyecto o adicional. Control de proyecto (o el
 * administrador corporativo) lo sube desde Excel, sobre un presupuesto conforme;
 * el residente de obra le da su conformidad y desde ahí ya no se cambia: si la
 * obra lo necesita, se modifica (en pantalla o con otro Excel) y sale otra versión con su motivo. Vale la última versión
 * conforme; las anteriores quedan de historial. Lo ven los mismos que ven el
 * presupuesto.
 */
class Cronograma extends Model
{
    use PerteneceAEmpresa;

    /** Todo lo fijan guardar() y conformar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['version' => 'integer', 'dias_laborables' => 'array', 'conforme_en' => 'datetime'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function periodos(): HasMany
    {
        return $this->hasMany(CronogramaPeriodo::class)->orderBy('numero');
    }

    /** La última versión, aunque sea borrador. */
    public static function de(Proyecto $proyecto): ?self
    {
        return self::where('proyecto_id', $proyecto->id)->orderByDesc('version')->first();
    }

    /** La que vale: la última conforme. */
    public static function vigente(Proyecto $proyecto): ?self
    {
        return self::where('proyecto_id', $proyecto->id)->whereNotNull('conforme_en')->orderByDesc('version')->first();
    }

    /** El presupuesto conforme de esa obra; sin él no hay cronograma. */
    public static function presupuesto(Proyecto $proyecto): Presupuesto
    {
        $p = Presupuesto::where('proyecto_id', $proyecto->id)->first();
        if (! $p?->esConforme()) {
            throw ValidationException::withMessages(['presupuesto' => [$p ? Presupuesto::avisoBorrador([$proyecto->codigo]) : 'Primero sube el presupuesto de esta obra y dale su conformidad.']]);
        }

        return $p;
    }

    /**
     * Reemplaza el borrador por lo leído del Excel o, si el último ya está
     * conforme, crea la versión que sigue. Desde la 2 lleva motivo.
     *
     * @param  array{periodos: list<array{desde: string, hasta: string}>, filas: list<array<string, mixed>>, total: string}  $leido  de CronogramaExcel::revisar()
     * @param  list<int>  $dias
     * @param  ?int  $visto  al modificar en pantalla: el cronograma del que partió
     */
    public static function guardar(Empleado $quien, Proyecto $proyecto, array $leido, array $dias, ?string $archivo, ?string $motivo = null, ?int $visto = null): self
    {
        return DB::transaction(function () use ($quien, $proyecto, $leido, $dias, $archivo, $motivo, $visto) {
            // Uno a la vez por obra, y sin que mientras tanto le quiten la conformidad al presupuesto.
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            self::presupuesto($proyecto);
            $actual = self::de($proyecto);
            if ($visto !== null && $actual?->id !== $visto) {
                throw ValidationException::withMessages(['cronograma' => ['Otra persona cambió el cronograma mientras lo modificabas. Vuelve a cargar la página.']]);
            }
            $version = $actual ? $actual->version + ($actual->conforme_en ? 1 : 0) : 1;
            $motivo = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $motivo)));
            if ($version > 1 && $motivo === '') {
                throw ValidationException::withMessages(['motivo' => ['La obra ya tiene un cronograma conforme: escribe por qué se modifica.']]);
            }
            if ($actual && ! $actual->conforme_en) {
                $actual->delete();
            }
            $c = new self;
            $c->forceFill([
                'empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id, 'version' => $version, 'motivo' => $version > 1 ? $motivo : null, 'dias_laborables' => $dias,
                'archivo' => $archivo === null ? null : mb_substr($archivo, 0, 200), 'total' => $leido['total'],
                'subido_por' => $quien->id, 'subido_nombre' => mb_strtoupper($quien->nombre_completo),
            ])->save();
            foreach ($leido['periodos'] as $i => $x) {
                $periodo = new CronogramaPeriodo;
                $periodo->forceFill(['cronograma_id' => $c->id, 'numero' => $i + 1, 'desde' => $x['desde'], 'hasta' => $x['hasta']])->save();
                $filas = collect($leido['filas'])->filter(fn ($f) => isset($f['programado'][$i]))
                    ->map(fn ($f) => ['cronograma_periodo_id' => $periodo->id, 'presupuesto_partida_id' => $f['partida_id']] + $f['programado'][$i])->values();
                foreach ($filas->chunk(1000) as $grupo) {
                    DB::table('cronograma_partidas')->insert($grupo->all());
                }
            }

            return $c;
        });
    }

    public function exigirBorrador(): void
    {
        if ($this->conforme_en) {
            throw ValidationException::withMessages(['cronograma' => ['El cronograma ya tiene la conformidad del residente: no se puede cambiar.']]);
        }
    }

    /** El residente le da (o, si se equivocó, le quita) su conformidad. $visto: el que tenía en pantalla. */
    public static function conformar(Empleado $residente, Proyecto $proyecto, int $visto, bool $si): self
    {
        return DB::transaction(function () use ($residente, $proyecto, $visto, $si) {
            Presupuesto::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $c = self::de($proyecto);
            if ($c?->id !== $visto) {
                throw ValidationException::withMessages(['cronograma' => ['Control de proyecto subió otro cronograma mientras lo veías. Vuelve a cargar la página y revísalo.']]);
            }
            if (! $si && $c->version === 1 && ReporteDiario::where('proyecto_id', $proyecto->id)->exists()) {
                throw ValidationException::withMessages(['cronograma' => ['Ya hay reportes diarios sobre este cronograma: si cambió, que Control de proyecto lo modifique.']]);
            }
            if ($si) {
                $c->exigirBorrador();
                self::presupuesto($proyecto);
            }
            $c->forceFill(['conforme_por' => $si ? $residente->id : null, 'conforme_nombre' => $si ? mb_strtoupper($residente->nombre_completo) : null, 'conforme_en' => $si ? now() : null])->save();

            return $c;
        });
    }

    /** Cronogramas que esperan la conformidad de esa cuenta, como residente. */
    public static function porConformar(CuentaEmpleado $cuenta): int
    {
        return self::where('empresa_id', $cuenta->empresa_id)->whereNull('conforme_en')->with('proyecto')->get()
            ->filter(fn (self $c) => Presupuesto::residente($cuenta, $c->proyecto) !== null)->count();
    }

    /**
     * Días de trabajo de cada periodo: los laborables que no son feriado.
     *
     * @param  iterable<int, array{desde: string, hasta: string}>  $periodos
     * @param  list<int>  $dias
     * @return list<int>
     */
    public static function diasDeTrabajo(int $empresaId, iterable $periodos, array $dias): array
    {
        $periodos = collect($periodos);
        $feriados = DB::table('rrhh_feriados')->where('empresa_id', $empresaId)->whereBetween('fecha', [$periodos->min('desde'), $periodos->max('hasta')])->pluck('fecha')->flip();

        return $periodos->map(function ($p) use ($dias, $feriados) {
            $n = 0;
            for ($d = strtotime($p['desde'].' UTC'), $fin = strtotime($p['hasta'].' UTC'); $d <= $fin; $d += 86400) {
                $n += in_array((int) gmdate('N', $d), $dias, true) && ! $feriados->has(gmdate('Y-m-d', $d)) ? 1 : 0;
            }

            return $n;
        })->values()->all();
    }

    /** Lo programado: id de la partida => [número de periodo - 1 => {metrado, monto}]. */
    public function programado(): Collection
    {
        return DB::table('cronograma_partidas as x')->join('cronograma_periodos as p', 'p.id', '=', 'x.cronograma_periodo_id')->where('p.cronograma_id', $this->id)
            ->orderBy('p.numero')->get(['x.presupuesto_partida_id', 'p.numero', 'x.metrado', 'x.monto'])
            ->groupBy('presupuesto_partida_id')->map(fn ($g) => $g->mapWithKeys(fn ($x) => [$x->numero - 1 => ['metrado' => $x->metrado, 'monto' => $x->monto]]));
    }
}
