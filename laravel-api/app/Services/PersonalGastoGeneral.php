<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El personal de las planillas mensuales en los gastos generales de su obra.
 * Cada persona va a una línea del presupuesto (para todos sus meses) o a
 * ninguna; lo de quien no tiene línea, o todavía no se eligió, igual es gasto.
 */
class PersonalGastoGeneral
{
    /** Las líneas a las que puede ir una persona. @return Collection<int, PresupuestoGasto> por id */
    private static function lineas(Proyecto $proyecto): Collection
    {
        return PresupuestoGasto::whereIn('presupuesto_id', Presupuesto::where('proyecto_id', $proyecto->id)->select('id'))->orderBy('orden')->get()->toBase()->keyBy('id');
    }

    /** Lo elegido que sigue valiendo: una línea que pasó a ser un grupo ya no recibe gasto. @return Collection<string, ?int> gasto por DNI */
    private static function elegidos(Proyecto $proyecto, Collection $lineas): Collection
    {
        return DB::table('personal_gasto_general')->where('proyecto_id', $proyecto->id)->get()
            ->filter(fn ($x) => $x->presupuesto_gasto_id === null || $lineas->get($x->presupuesto_gasto_id)?->es_titulo === false)
            ->mapWithKeys(fn ($x) => ["d{$x->dni}" => $x->presupuesto_gasto_id]);
    }

    /**
     * Para elegir. @param  Collection<int, array{dni: string, cargo: ?string}>  $personas
     *
     * @return array{lineas: Collection, elegidos: Collection} elegidos: por DNI {elegido, gasto_id, sugerido}
     */
    public static function opciones(Proyecto $proyecto, Collection $personas): array
    {
        $todas = self::lineas($proyecto);
        $titulos = $todas->where('es_titulo', true)->pluck('descripcion', 'item');
        $elegidos = self::elegidos($proyecto, $todas);
        $lineas = $todas->where('es_titulo', false);
        // «Ingeniero Residente (incluye Beneficios de ley y SCTR)»: lo del paréntesis y «obra» no dicen quién es.
        $limpio = fn (string $t) => preg_replace('/\([^)]*\)|\bOBRA\b/', ' ', HorasTym::clave($t));
        $nombres = $lineas->map(fn ($g) => $limpio($g->descripcion));

        return [
            'lineas' => $lineas->map(fn ($g) => $g->only(['id', 'item', 'descripcion']) + ['grupo' => $titulos[PresupuestoGasto::padre($g->item) ?? ''] ?? null, 'presupuestado' => $g->parcial])->values(),
            'elegidos' => $personas->map(fn ($p) => ['dni' => $p['dni'], 'elegido' => $elegidos->has("d{$p['dni']}"), 'gasto_id' => $elegidos["d{$p['dni']}"] ?? null,
                'sugerido' => $p['cargo'] === null ? null : HorasTym::sugerida($limpio($p['cargo']), $nombres)])->values(),
        ];
    }

    /**
     * Con `elegido` en falso, vuelve a quedar por elegir; con él y sin línea, no tiene línea en el presupuesto.
     *
     * @param  list<array{dni: string, elegido: bool, gasto_id?: ?int}>  $filas
     */
    public static function guardar(Empleado $quien, Proyecto $proyecto, array $filas): void
    {
        DB::transaction(function () use ($quien, $proyecto, $filas) {
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            $lineas = self::lineas($proyecto);
            $hay = DB::table('planilla_mensual_personas as x')->join('planillas_mensuales as p', 'p.id', '=', 'x.planilla_mensual_id')->where('p.proyecto_id', $proyecto->id)->pluck('x.dni')->flip();
            foreach ($filas as $i => $f) {
                $gasto = $f['gasto_id'] ?? null;
                if (! $hay->has($f['dni'])) {
                    throw ValidationException::withMessages(["filas.$i.dni" => "El DNI {$f['dni']} no está en las planillas mensuales de esta obra. Vuelve a cargar la página."]);
                }
                if (! $f['elegido']) {
                    DB::table('personal_gasto_general')->where('proyecto_id', $proyecto->id)->where('dni', $f['dni'])->delete();

                    continue;
                }
                if ($gasto !== null && $lineas->get($gasto)?->es_titulo !== false) {
                    throw ValidationException::withMessages(["filas.$i.gasto_id" => 'Ese gasto general ya no está en el presupuesto o es un grupo. Vuelve a cargar la página.']);
                }
                DB::table('personal_gasto_general')->upsert([['proyecto_id' => $proyecto->id, 'dni' => $f['dni'], 'presupuesto_gasto_id' => $gasto, 'actualizado_nombre' => mb_strtoupper($quien->nombre_completo), 'created_at' => now(), 'updated_at' => now()]],
                    ['proyecto_id', 'dni'], ['presupuesto_gasto_id', 'actualizado_nombre', 'updated_at']);
            }
        });
    }

    /**
     * Lo pagado en las planillas mensuales, por línea (0: sin línea). Sin
     * nombres: Control del gasto muestra totales.
     *
     * @return Collection<int, array{monto: string, personas: int, por_elegir: int, meses: Collection}>
     */
    public static function pagado(Proyecto $proyecto): Collection
    {
        $filas = DB::table('planilla_mensual_personas as x')->join('planillas_mensuales as p', 'p.id', '=', 'x.planilla_mensual_id')->where('p.proyecto_id', $proyecto->id)
            ->orderBy('p.mes')->get(['x.dni', 'x.monto', DB::raw("to_char(p.mes, 'YYYY-MM') AS mes")]);
        if ($filas->isEmpty()) {
            return collect();
        }
        $elegidos = self::elegidos($proyecto, self::lineas($proyecto));
        $suma = fn (Collection $g) => $g->reduce(fn ($s, $x) => bcadd($s, $x->monto, 2), '0.00');

        return $filas->groupBy(fn ($x) => $elegidos["d{$x->dni}"] ?? 0)->map(fn (Collection $g) => [
            'monto' => $suma($g), 'personas' => $g->unique('dni')->count(), 'por_elegir' => $g->unique('dni')->filter(fn ($x) => ! $elegidos->has("d{$x->dni}"))->count(),
            'meses' => $g->groupBy('mes')->map(fn (Collection $m, string $mes) => ['mes' => $mes, 'personas' => $m->count(), 'monto' => $suma($m)])->values(),
        ]);
    }
}
