<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoGasto;
use App\Models\PresupuestoPartida;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quién puede hacer requerimientos a cada grupo del costo directo y de los
 * gastos generales. Lo configura el gerente, por obra.
 * - Sin configurar (o «siempre»), piden las áreas de siempre (PedidoPorPartida
 *   y PedidoPorGasto). «areas»: solo algunas de ellas.
 * - A, B y C: administración. Nadie más lo pide.
 * - Se guarda por número de ítem y vale para todo lo de abajo; manda el ítem
 *   más cercano, así una partida puede ser distinta a su grupo.
 * No toca lo ya pedido, ni el reporte diario, ni las valorizaciones.
 */
class QuienPide
{
    public const PARTIDA = 'partida';

    public const GASTO = 'gasto';

    public const OPCIONES = [
        'siempre' => 'Áreas de siempre',
        'areas' => 'Solo estas áreas',
        'A' => 'A. Solo el gerente',
        'B' => 'B. Gerente y administrador corporativo',
        'C' => 'C. Administrador corporativo',
        'nadie' => 'Nadie',
    ];

    private const QUIEN = ['A' => 'el gerente', 'B' => 'el gerente o el administrador corporativo', 'C' => 'el administrador corporativo'];

    /** La regla de una fila: la del ítem más cercano hacia arriba. */
    private static function regla(string $clase, string $columna = 'pide'): string
    {
        $t = $clase === self::PARTIDA ? 'presupuesto_partidas' : 'presupuesto_gastos';

        return "(SELECT q.$columna FROM presupuesto_quien_pide q WHERE q.presupuesto_id = $t.presupuesto_id AND q.clase = '$clase'
            AND ($t.item = q.item OR starts_with($t.item, q.item || '.')) ORDER BY length(q.item) DESC LIMIT 1)";
    }

    /** Las opciones A, B o C que le tocan a quien pide. */
    public static function suyas(Empleado $lugar): array
    {
        return match (true) {
            $lugar->gerente => ['A', 'B'],
            PedidoPorGasto::esAdministradorCorporativo($lugar) => ['B', 'C'],
            default => [],
        };
    }

    /**
     * Deja solo lo que puede pedir: lo de siempre, si no se lo quitaron, y lo de administración que le toca.
     *
     * @param  ?callable(Builder): mixed  $siempre  qué es lo de siempre desde ese lugar; null: nada
     */
    public static function filtrar(Builder $filas, Empleado $lugar, string $clase, ?callable $siempre): Builder
    {
        $regla = self::regla($clase);

        return $filas->where(function (Builder $w) use ($lugar, $clase, $siempre, $regla) {
            if ($siempre) {
                $w->where(fn (Builder $x) => $siempre($x->where(fn (Builder $y) => $y->whereRaw("COALESCE($regla, 'siempre') = 'siempre'")
                    ->orWhereRaw("($regla = 'areas' AND ".self::regla($clase, 'areas').' @> to_jsonb(?::bigint))', [$lugar->area_id]))));
            }
            if ($suyas = self::suyas($lugar)) {
                $w->orWhereIn(DB::raw($regla), $suyas);
            }
        });
    }

    /** Lo que antes pediría desde ese lugar y ahora no: con quién coordina. @return array<int, array<string, mixed>> */
    public static function cerradas(?Builder $todas, Collection $puede, string $clase): array
    {
        return $todas === null ? [] : $todas->whereNotIn('id', $puede)->with('presupuesto.proyecto:id,codigo')->select('*')->selectRaw(self::regla($clase).' AS regla')->orderBy('presupuesto_id')->orderBy('orden')->get()
            ->map(fn ($f) => $f->only(['id', 'item', 'descripcion']) + ['proyecto' => $f->presupuesto->proyecto->codigo, 'aviso' => self::aviso($f->regla)])->all();
    }

    /** Por qué no se puede pedir a esa fila, si es por esta configuración. */
    public static function porQueNo(int $empresaId, string $clase, int $id): ?string
    {
        $f = self::modelo($clase)->whereKey($id)->whereHas('presupuesto', fn ($q) => $q->where('empresa_id', $empresaId))->select('*')->selectRaw(self::regla($clase).' AS regla')->first();

        return $f && ($f->regla ?? 'siempre') !== 'siempre' ? "{$f->item} {$f->descripcion}: ".self::aviso($f->regla) : null;
    }

    private static function aviso(?string $regla): string
    {
        return match (true) {
            isset(self::QUIEN[$regla]) => 'lo pide '.self::QUIEN[$regla].': coordina con administración.',
            $regla === 'nadie' => 'no se pide por requerimiento.',
            default => 'lo piden otras áreas: coordina con administración.',
        };
    }

    private static function modelo(string $clase): Builder
    {
        return $clase === self::PARTIDA ? PresupuestoPartida::query() : PresupuestoGasto::query();
    }

    /** El cuadro de una obra: sus grupos y partidas, con lo que tiene cada uno. */
    public static function cuadro(Presupuesto $p): array
    {
        $reglas = DB::table('presupuesto_quien_pide')->where('presupuesto_id', $p->id)->get()->groupBy('clase');
        $filas = fn (string $clase) => self::modelo($clase)->where('presupuesto_id', $p->id)->orderBy('orden')->get()->map(function ($f) use ($clase, $reglas) {
            $r = ($reglas[$clase] ?? collect())->filter(fn ($q) => $f->item === $q->item || str_starts_with($f->item, $q->item.'.'))->sortByDesc(fn ($q) => strlen($q->item))->first();

            return $f->only(['id', 'item', 'nivel', 'es_titulo', 'descripcion', 'unidad']) + [
                'pide' => $r->pide ?? 'siempre', 'areas' => $r?->areas ? json_decode($r->areas) : [],
                'propia' => $r?->item === $f->item, 'nombre' => $r?->actualizado_nombre, 'en' => $r ? date(DATE_ATOM, strtotime($r->updated_at.' UTC')) : null,
                // Lo que no se valoriza o no se compra no se pide, diga lo que diga este cuadro.
                'no_se_pide' => ! $f->es_titulo && (($f->valoriza ?? true) === false || $f->se_compra === false),
            ];
        })->values();

        return [
            'partidas' => $filas(self::PARTIDA), 'gastos' => $filas(self::GASTO),
            'opciones' => collect(self::OPCIONES)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values(),
            'areas' => [self::PARTIDA => self::areas($p, self::PARTIDA), self::GASTO => self::areas($p, self::GASTO)],
        ];
    }

    /** Las áreas que piden siempre a esa parte del presupuesto: entre ellas se elige. */
    private static function areas(Presupuesto $p, string $clase): Collection
    {
        $deObra = $clase === self::PARTIDA ? [...PedidoPorPartida::AREAS, ...($p->esTym() ? PedidoPorGasto::AREAS_OBRA : [])] : PedidoPorGasto::AREAS_OBRA;
        $corporativa = $clase === self::GASTO || $p->esTym();

        return Area::where('empresa_id', $p->empresa_id)->where('activo', true)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('tipo', Area::TIPO_PROYECTO)->whereIn('nombre', array_unique($deObra)))
                ->when($corporativa, fn ($w) => $w->orWhere(fn ($x) => $x->where('tipo', Area::TIPO_CORPORATIVO)->whereJsonContains('modulos', 'administracion'))))
            ->orderBy('codigo')->get(['id', 'nombre']);
    }

    /** Pone la opción a un grupo (con todo lo de abajo) o a una partida sola. */
    public static function guardar(Presupuesto $presupuesto, string $clase, int $id, string $pide, array $areas, string $quien): void
    {
        DB::transaction(function () use ($presupuesto, $clase, $id, $pide, $areas, $quien) {
            $p = Presupuesto::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            $fila = self::modelo($clase)->where('presupuesto_id', $p->id)->findOrFail($id);
            $areas = collect($areas)->map(fn ($a) => (int) $a)->unique()->values();
            if ($pide === 'areas' && ($areas->isEmpty() || $areas->diff(self::areas($p, $clase)->pluck('id'))->isNotEmpty())) {
                throw ValidationException::withMessages(['areas' => ['Elige al menos un área de la lista.']]);
            }
            $suyas = fn () => DB::table('presupuesto_quien_pide')->where('presupuesto_id', $p->id)->where('clase', $clase);
            // Lo que tenían distinto las de abajo también cambia.
            $suyas()->where(fn ($q) => $q->where('item', $fila->item)->orWhereRaw('starts_with(item, ?)', [$fila->item.'.']))->delete();
            // «De siempre» solo se guarda si un grupo de arriba dice otra cosa.
            $arriba = $suyas()->whereRaw("starts_with(?, item || '.')", [$fila->item])->exists();
            if ($pide !== 'siempre' || $arriba) {
                DB::table('presupuesto_quien_pide')->insert(['presupuesto_id' => $p->id, 'clase' => $clase, 'item' => $fila->item, 'pide' => $pide, 'areas' => $pide === 'areas' ? $areas->toJson() : null,
                    'actualizado_nombre' => mb_strtoupper($quien), 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }
}
