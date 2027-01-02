<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\PedidoHospedaje;
use App\Models\PedidoHospedajeNoche;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Conformidad» de un pedido de hospedaje. La da el responsable de hospedaje
 * de la obra, por cada noche que ya pasó y cada tipo de habitación: cuántas
 * estuvieron conformes, un comentario y si se valoriza.
 * Valorizar SI: se pagan las habitaciones conformes. NO: de ese tipo no se
 * paga nada esa noche (y el comentario dice por qué).
 * Si no todas estuvieron conformes y el hotel ya puso sus números, se marca
 * cuáles fallaron: así salen en 0 en la valorización. Lo que ya está en una
 * valorización no se cambia.
 */
class ConformidadHospedaje
{
    /** tipo => [conformes, por valorizar, comentario, valorizar] de todo el pedido, en noches de habitación; null si aún no hay conformidad. */
    public static function resumen(PedidoHospedaje $p): array
    {
        return array_map(function ($t) use ($p) {
            $dadas = $p->nochesConformes->where('tipo', $t)->sortBy('fecha');
            if ($dadas->isEmpty()) {
                return null;
            }
            $no = $dadas->where('valorizar', false);
            $dia = fn ($n) => $n->fecha->format('d/m');

            return ['conformes' => (int) $dadas->sum('conforme'), 'por_valorizar' => (int) $dadas->where('valorizar', true)->sum('conforme'),
                'valorizar' => $no->isEmpty() ? 'SI' : ($no->count() === $dadas->count() ? 'NO' : 'SI, MENOS '.$no->map($dia)->implode(', '))];
        }, array_combine($k = array_keys(PedidoHospedaje::TIPOS), $k));
    }

    /** Para la pantalla y el PDF: cada noche y tipo pedido, en orden, y cómo va la conformidad. */
    public static function datos(PedidoHospedaje $p): array
    {
        $hoy = PedidosAlimentacion::hoy();
        $dadas = $p->nochesConformes->keyBy(fn ($n) => "{$n->fecha->toDateString()}|{$n->tipo}");
        $cuartos = $p->cuartos->groupBy('tipo')->map(fn ($g) => $g->pluck('numero')->sort('strnatcmp')->values());
        $filas = collect($p->desde->daysUntil($p->hasta))->flatMap(fn ($d) => collect(PedidoHospedaje::TIPOS)->keys()->map(function ($t) use ($p, $d, $dadas, $hoy, $cuartos) {
            if (($h = $p->habitaciones->firstWhere('tipo', $t)) === null) {
                return null;
            }
            $n = $dadas[($f = $d->toDateString())."|$t"] ?? null;

            return ['fecha' => $f, 'tipo' => $t, 'tipo_nombre' => PedidoHospedaje::TIPOS[$t][0], 'cantidad' => $h->cantidad, 'conforme' => $n?->conforme, 'comentario' => $n?->comentario, 'valorizar' => $n->valorizar ?? true,
                'cuartos' => $cuartos[$t] ?? [], 'no_conformes' => $n->no_conformes ?? [], 'valorizada' => $n?->valorizacion_hospedaje_id !== null,
                'nombre' => $n?->conforme_nombre, 'en' => $n?->conforme_en->toIso8601String(), 'llego' => $f < $hoy];
        })->filter())->values();

        return ['filas' => $filas, 'total' => $filas->count(), 'dadas' => $con = $filas->whereNotNull('conforme')->count(), 'atrasadas' => $filas->where('llego', true)->count() - $con,
            'por_valorizar' => (int) $filas->whereNotNull('conforme')->where('valorizar', true)->sum('conforme')];
    }

    /** Filtro sobre los pedidos: alguna noche ya pasó y sigue sin conformidad. */
    public static function atrasada($q): void
    {
        $hoy = PedidosAlimentacion::hoy();
        // Lo guardado siempre es de noches y tipos del pedido: basta contar.
        $q->where('pedidos_hospedaje.desde', '<', $hoy)->whereRaw('(SELECT count(*) FROM pedido_hospedaje_habitaciones h WHERE h.pedido_hospedaje_id = pedidos_hospedaje.id) * (LEAST(pedidos_hospedaje.hasta, ?::date - 1) - pedidos_hospedaje.desde + 1)
            > (SELECT count(*) FROM pedido_hospedaje_noches n WHERE n.pedido_hospedaje_id = pedidos_hospedaje.id)', [$hoy]);
    }

    /** Los pedidos de sus obras con noches pasadas sin conformidad (el número del menú). */
    public static function pendientes(CuentaEmpleado $c): int
    {
        $obras = PedidosHospedaje::lugares($c)->pluck('proyecto_id');

        return $obras->isEmpty() ? 0 : PedidoHospedaje::whereIn('proyecto_id', $obras)->whereNull('anulado_en')->tap(self::atrasada(...))->count();
    }

    /** @param array<int, array{fecha: string, tipo: string, cantidad: int, conforme: ?int, comentario: ?string, valorizar: bool, no_conformes: string[]}> $filas conforme null: se quita la conformidad */
    public static function guardar(CuentaEmpleado $c, int $id, array $filas): void
    {
        DB::transaction(function () use ($c, $id, $filas) {
            $p = PedidosHospedaje::suyo($c, $id);
            $quien = mb_strtoupper(PedidosHospedaje::lugarDe($c, $p)->empleado->nombre_completo);
            $pedidas = $p->habitaciones()->pluck('cantidad', 'tipo');
            $cuartos = $p->cuartos()->get()->groupBy('tipo')->map->pluck('numero');
            $hay = $p->nochesConformes()->lockForUpdate()->get()->keyBy(fn ($n) => "{$n->fecha->toDateString()}|{$n->tipo}");
            foreach ($filas as $f) {
                abort_if(($pedidas[$f['tipo']] ?? null) !== $f['cantidad'] || $f['fecha'] < $p->desde->toDateString() || $f['fecha'] > $p->hasta->toDateString(), 409, 'El pedido cambió mientras lo veías. Ábrelo otra vez.');
                $cual = 'habitación '.mb_strtolower(PedidoHospedaje::TIPOS[$f['tipo']][0]).', noche del '.date('d/m/Y', strtotime($f['fecha']));
                $n = $hay["{$f['fecha']}|{$f['tipo']}"] ?? null;
                $amarrada = fn () => abort_if($n?->valorizacion_hospedaje_id !== null, 409, ucfirst($cual).': ya está en una valorización, su conformidad no se cambia.');
                if ($f['conforme'] === null) {
                    $amarrada();
                    $n?->delete();

                    continue;
                }
                $nuevo = ['conforme' => $f['conforme'], 'comentario' => $f['comentario'], 'valorizar' => $f['valorizar'], 'no_conformes' => $f['no_conformes'] ?: null];
                if ($n !== null && $nuevo === $n->only(['conforme', 'comentario', 'valorizar', 'no_conformes'])) {
                    continue;
                }
                $amarrada();
                $f['fecha'] < PedidosAlimentacion::hoy() || self::error("Todavía no pasa esa noche: $cual.");
                $f['conforme'] <= $f['cantidad'] || self::error("No pueden estar conformes más habitaciones que las pedidas ({$f['cantidad']}): $cual.");
                $f['valorizar'] || $f['comentario'] !== null || self::error("Escribe en el comentario por qué no se valoriza: $cual.");
                self::revisarMarcadas($f, ($cuartos[$f['tipo']] ?? collect())->all(), $cual);
                ($n ?? (new PedidoHospedajeNoche)->forceFill(['pedido_hospedaje_id' => $p->id, 'fecha' => $f['fecha'], 'tipo' => $f['tipo'], 'cantidad' => $f['cantidad']]))
                    ->forceFill($nuevo + ['conforme_nombre' => $quien, 'conforme_en' => now()])->save();
            }
        });
    }

    /** Las marcadas como no conformes son del pedido y tantas como faltan; si el hotel aún no puso todos sus números, se puede marcar después. */
    private static function revisarMarcadas(array $f, array $cuartos, string $cual): void
    {
        $faltan = $f['cantidad'] - $f['conforme'];
        $van = count($f['no_conformes']);
        array_diff($f['no_conformes'], $cuartos) === [] || self::error("El hotel cambió los números de habitación. Ábrelo otra vez: $cual.");
        $van <= $faltan || self::error("Marcaste más habitaciones no conformes que las que faltan ($faltan): $cual.");
        // Si ninguna se paga o ninguna estuvo conforme, no hace falta decir cuál.
        if ($van < $faltan && $f['valorizar'] && $f['conforme'] > 0 && count($cuartos) === $f['cantidad']) {
            self::error('Marca '.($faltan === 1 ? 'cuál habitación no estuvo conforme' : "cuáles $faltan habitaciones no estuvieron conformes").": $cual.");
        }
    }

    /** Al modificar el pedido: una noche con conformidad ya no se cambia ni se quita, ni el hotel. */
    public static function respetar(PedidoHospedaje $p, string $desde, string $hasta, int $proveedorId, array $pedidas): void
    {
        $dadas = $p->exists ? $p->nochesConformes()->orderBy('fecha')->get() : collect();
        if ($dadas->isEmpty()) {
            return;
        }
        $no = fn (string $campo, string $texto) => throw ValidationException::withMessages([$campo => [$texto]]);
        $proveedorId === $p->proveedor_id || $no('proveedor_id', 'Ese pedido ya tiene conformidad: no se cambia de proveedor.');
        foreach ($dadas as $n) {
            $dia = $n->fecha->format('d/m/Y');
            ($n->fecha->toDateString() >= $desde && $n->fecha->toDateString() <= $hasta) || $no('hasta', "La noche del $dia ya tiene conformidad. Quítala primero para sacarla del pedido.");
            ($pedidas[$n->tipo] ?? 0) === $n->cantidad || $no('habitaciones', 'Las habitaciones de tipo '.PedidoHospedaje::TIPOS[$n->tipo][0]." ya tienen conformidad (noche del $dia). Quítala primero para cambiar cuántas son.");
        }
    }

    private static function error(string $texto): never
    {
        throw ValidationException::withMessages(['filas' => [$texto]]);
    }
}
