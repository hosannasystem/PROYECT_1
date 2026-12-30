<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Empleado;
use App\Models\Presupuesto;
use App\Models\PresupuestoCentro;
use App\Models\Proyecto;
use App\Models\RequerimientoItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Centros de costo de lo que no está en el presupuesto, parecidos a él pero sin
 * precios. Los escribe el administrador corporativo, por obra. Las áreas de la
 * obra los eligen al pedir; si falta uno, lo llaman para que lo cree.
 * Cada centro puede ser solo de algunas áreas; sin ninguna, es de todas. De dónde
 * sale el dinero se decide aquí, una vez para todo lo que se le pida, o después,
 * en cada compra (FueraPresupuesto).
 */
class CentrosAdicionales
{
    /** El cuadro de una obra, en el orden de sus ítems. */
    public static function cuadro(Presupuesto $p): Collection
    {
        // Los que eligió el área y los que puso el administrador al decidir.
        $usos = DB::table('requerimiento_items as i')->leftJoin('fuera_presupuesto_decisiones as d', fn ($j) => $j->on('d.requerimiento_item_id', '=', 'i.id')->where('d.vigente', true))
            ->where(fn ($q) => $q->where('i.sin_presupuesto_id', $p->id)->orWhere('d.presupuesto_id', $p->id))
            ->selectRaw('COALESCE(d.presupuesto_centro_id, i.centro_adicional_id) AS centro, COUNT(*) AS n')->groupBy('centro')->pluck('n', 'centro');

        return self::ordenar(PresupuestoCentro::where('presupuesto_id', $p->id)->with(['areas:id', 'partidaDestino', 'gastoDestino'])->get())
            ->map(fn (PresupuestoCentro $c) => $c->only(['id', 'item', 'es_titulo', 'descripcion', 'cantidad', 'unidad', 'centro_costo', 'activo']) + ['pedidos' => (int) ($usos[$c->id] ?? 0), 'areas' => $c->areas->pluck('id')->all(), 'decision' => $c->decision()]);
    }

    public static function guardar(Empleado $quien, Presupuesto $p, ?PresupuestoCentro $centro, array $d): void
    {
        $limpio = fn (?string $v) => mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $v))) ?: null;
        DB::transaction(function () use ($quien, $p, $centro, $d, $limpio) {
            Presupuesto::whereKey($p->id)->lockForUpdate()->first(); // dos a la vez no repiten el ítem
            $item = $limpio($d['item']);
            if (! preg_match('/^[\p{L}\d]+([ .\/-]+[\p{L}\d]+)*$/u', (string) $item)) {
                throw ValidationException::withMessages(['item' => ['El ítem solo lleva letras, números, puntos, guiones o barras, como F1, AD-1 o MOLDES.']]);
            }
            if (PresupuestoCentro::where('presupuesto_id', $p->id)->where('item', $item)->when($centro, fn ($q) => $q->whereKeyNot($centro->id))->exists()) {
                throw ValidationException::withMessages(['item' => ["El ítem $item ya está en este cuadro."]]);
            }
            if ($p->partidas()->where('item', $item)->exists() || $p->gastos()->where('item', $item)->exists()) {
                throw ValidationException::withMessages(['item' => ["El ítem $item ya es del presupuesto base: usa otro para no confundirlos."]]);
            }
            $titulo = $centro ? $centro->es_titulo : (bool) ($d['es_titulo'] ?? false);
            if ($centro?->es_titulo && $centro->item !== $item && self::debajo($centro)->exists()) {
                throw ValidationException::withMessages(['item' => ['Este grupo ya tiene centros debajo: su ítem no se cambia.']]);
            }
            $guardado = $centro ?? new PresupuestoCentro;
            $guardado->forceFill([
                'presupuesto_id' => $p->id, 'item' => $item, 'es_titulo' => $titulo, 'descripcion' => $limpio($d['descripcion']),
                'cantidad' => $titulo ? null : ($d['cantidad'] ?? null),
                'unidad' => $titulo ? null : $limpio($d['unidad'] ?? null), 'centro_costo' => $titulo ? null : $limpio($d['centro_costo'] ?? null),
                'activo' => $titulo || ($d['activo'] ?? true), 'actualizado_nombre' => mb_strtoupper($quien->nombre_completo),
            ])->save();
            if (! $titulo && array_key_exists('areas', $d)) {
                $guardado->areas()->sync($d['areas'] ?? []);
            }
        });
    }

    /**
     * De dónde sale lo que se pida a ese centro; con $destino null, se vuelve a decidir en cada compra.
     * Vale para las compras que esperan y las que vengan: las ya decididas no cambian.
     *
     * @return array{aplicadas: int, esperan: int} las que esperaban: a cuántas se les puso y cuántas siguen esperando
     */
    public static function decidir(Empleado $quien, PresupuestoCentro $centro, ?string $destino, ?int $idDestino, ?string $nota): array
    {
        $nota = mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $nota))) ?: null;
        if ($centro->es_titulo) {
            throw ValidationException::withMessages(['destino' => ['Un grupo no se pide: decide en cada uno de sus centros.']]);
        }
        if ($destino === null) {
            $centro->forceFill(['destino' => null, 'destino_partida_id' => null, 'destino_gasto_id' => null, 'destino_nota' => null, 'destino_por' => null, 'destino_nombre' => null, 'destino_en' => null])->save();

            return ['aplicadas' => 0, 'esperan' => 0];
        }
        if ($destino === 'partida' && $nota === null) {
            throw ValidationException::withMessages(['nota' => ['Escribe por qué le sobra a esa partida.']]);
        }
        $destinos = FueraPresupuesto::destinos($quien->empresa_id, $centro->presupuesto_id);
        if ($destino !== 'utilidad' && ! collect($destinos[$destino === 'partida' ? 'partidas' : 'gastos'])->contains('id', $idDestino)) {
            throw ValidationException::withMessages(['destino_id' => [$destino === 'partida' ? 'Elige la partida.' : 'Elige el gasto general.']]);
        }
        $centro->forceFill(['destino' => $destino, 'destino_partida_id' => $destino === 'partida' ? $idDestino : null, 'destino_gasto_id' => $destino === 'gasto' ? $idDestino : null,
            'destino_nota' => $nota, 'destino_por' => $quien->id, 'destino_nombre' => mb_strtoupper($quien->nombre_completo), 'destino_en' => now()])->save();

        return FueraPresupuesto::aplicarCentros(centro: $centro);
    }

    public static function eliminar(PresupuestoCentro $centro): void
    {
        if ($centro->es_titulo ? self::debajo($centro)->exists() : RequerimientoItem::where('centro_adicional_id', $centro->id)->exists() || DB::table('fuera_presupuesto_decisiones')->where('presupuesto_centro_id', $centro->id)->exists()) {
            throw ValidationException::withMessages(['centro' => [$centro->es_titulo ? 'Ese grupo tiene centros debajo: primero quítalos.' : 'Ese centro ya se usó en pedidos o decisiones: no se puede eliminar. Desactívalo y ya no se podrá elegir.']]);
        }
        $centro->delete();
    }

    private static function debajo(PresupuestoCentro $titulo): Builder
    {
        return PresupuestoCentro::where('presupuesto_id', $titulo->presupuesto_id)->where('item', 'like', $titulo->item.'.%');
    }

    /** ¿Desde ese lugar hay centros para elegir? */
    public static function hay(Empleado $lugar): bool
    {
        return self::consulta($lugar)?->exists() ?? false;
    }

    /** ¿Su obra tiene centros, pero ninguno de su área? No está obligada a elegir uno: debe coordinarlo con el administrador corporativo. */
    public static function soloDeOtras(Empleado $lugar): bool
    {
        return ! self::hay($lugar) && (self::consulta($lugar, false)?->exists() ?? false);
    }

    /** Los que se pueden elegir desde ese lugar. @return Collection<int, array<string, mixed>> */
    public static function paraPedir(Empleado $lugar): Collection
    {
        $centros = self::consulta($lugar)?->with('presupuesto.proyecto:id,codigo,nombre')->get() ?? collect();
        $titulos = PresupuestoCentro::whereIn('presupuesto_id', $centros->pluck('presupuesto_id')->unique())->where('es_titulo', true)->get()->keyBy(fn ($c) => $c->presupuesto_id.'|'.$c->item);

        return $centros->groupBy('presupuesto_id')->flatMap(fn ($suyos) => self::ordenar($suyos))->values()
            ->map(fn (PresupuestoCentro $c) => $c->only(['id', 'item', 'descripcion', 'unidad']) + [
                'centro_costo' => $c->centro_costo ?? $c->item, // sin código propio, su ítem
                'grupo' => $titulos->get($c->presupuesto_id.'|'.strtok($c->item, '.'))?->descripcion,
                'proyecto' => $c->presupuesto->proyecto->codigo, 'proyecto_nombre' => $c->presupuesto->proyecto->nombre,
            ]);
    }

    /** De esos ids, los que sí puede elegir: id => presupuesto. */
    public static function validos(Empleado $lugar, Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : (self::consulta($lugar)?->whereIn('id', $ids)->pluck('presupuesto_id', 'id') ?? collect());
    }

    /** Activos, de presupuestos conformes: cualquier área de la obra, los de su obra y sus adicionales que sean para ella; el residente, todos los de su obra; el administrador corporativo, los de todas. */
    private static function consulta(Empleado $lugar, bool $deSuArea = true): ?Builder
    {
        $corporativo = PedidoPorGasto::esAdministradorCorporativo($lugar);
        if (! $corporativo && ($lugar->proyecto_id === null || $lugar->area?->tipo !== Area::TIPO_PROYECTO)) {
            return null;
        }

        return PresupuestoCentro::where('es_titulo', false)->where('activo', true)
            ->when($deSuArea && ! $corporativo && $lugar->area->nombre !== AccesoTareo::AREA_RESIDENTE, fn ($q) => $q->where(fn ($w) => $w->whereDoesntHave('areas')->orWhereHas('areas', fn ($a) => $a->whereKey($lugar->area_id))))
            ->whereHas('presupuesto', fn ($q) => $q->where('empresa_id', $lugar->empresa_id)->whereNotNull('base_fijada_en')
                ->when(! $corporativo, fn ($q) => $q->where(fn ($w) => $w->where('proyecto_id', $lugar->proyecto_id)
                    ->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $lugar->proyecto_id)->select('id')))));
    }

    /** F2 antes que F10. */
    private static function ordenar(Collection $centros): Collection
    {
        return $centros->sort(fn ($a, $b) => strnatcmp($a->item, $b->item))->values();
    }
}
