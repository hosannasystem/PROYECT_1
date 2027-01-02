<?php

namespace App\Services;

use App\Models\PedidoHospedaje;
use App\Models\PedidoHospedajeCuarto;
use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Cuadro de habitaciones»: el hotel escribe, en su portal, el número de cada
 * habitación que le pidieron y quién duerme en ella. Los nombres vienen del
 * pedido: el hotel solo los ubica. No necesita aprobación; lo puede ir
 * completando y corregir mientras el pedido se pueda corregir. Una
 * habitación no está en dos pedidos del hotel la misma noche.
 */
class CuadroHabitaciones
{
    public const POR_PAGINA = 30;

    // ───────────────────────── Ver ─────────────────────────

    /** Lo que necesita un pedido para mostrar su cuadro. */
    public static function datos(PedidoHospedaje $p, array $repetidas = []): array
    {
        $piden = (int) $p->habitaciones->sum('cantidad');
        $faltan = $piden - $p->cuartos->count();
        $sin = $p->personas->whereNull('cuarto_id')->count();

        return ['estado' => $p->cuartos->isEmpty() ? 'por_llenar' : ($faltan > 0 || $sin > 0 ? 'incompleto' : 'completo'), 'pedidas' => $piden, 'faltan' => $faltan, 'sin_habitacion' => $sin,
            'cuartos' => self::cuartos($p), 'repetidas' => $repetidas, 'guardado_en' => $p->cuadro_en?->toIso8601String(), 'huella' => self::huella($p)];
    }

    /** Sus habitaciones, por tipo y número. */
    private static function cuartos(PedidoHospedaje $p): array
    {
        $orden = array_keys(PedidoHospedaje::TIPOS);

        return $p->cuartos->sort(fn ($a, $b) => [array_search($a->tipo, $orden), 0] <=> [array_search($b->tipo, $orden), 0] ?: strnatcmp($a->numero, $b->numero))->map(fn ($c) => ['numero' => $c->numero, 'tipo' => $c->tipo, 'tipo_nombre' => PedidoHospedaje::TIPOS[$c->tipo][0],
            'personas' => $p->personas->where('cuarto_id', $c->id)->map(fn ($x) => ['clave' => $x->clave, 'nombre' => $x->nombre])->values()->all()])->values()->all();
    }

    /** Cambia cuando cambia lo que pidieron: así el hotel no llena un pedido que ya es otro. */
    private static function huella(PedidoHospedaje $p): string
    {
        return md5(json_encode([$p->desde->toDateString(), $p->hasta->toDateString(), $p->habitaciones->sortBy('tipo')->map(fn ($h) => [$h->tipo, $h->cantidad])->values(), $p->personas->sortBy('clave')->map(fn ($x) => [$x->clave, $x->tipo])->values()]));
    }

    /**
     * Habitaciones que también están en otro pedido del mismo hotel alguna
     * noche: pasa si alargan un pedido después de llenar el cuadro.
     *
     * @return array<int, string[]> pedido => «101 (H-0002-2027)»
     */
    public static function repetidas(Collection $pedidos): array
    {
        return DB::table('pedido_hospedaje_cuartos as c')->join('pedidos_hospedaje as p', 'p.id', '=', 'c.pedido_hospedaje_id')->join('pedidos_hospedaje as o', fn ($j) => $j->on('o.proveedor_id', '=', 'p.proveedor_id')->on('o.id', '<>', 'p.id')->on('o.desde', '<=', 'p.hasta')->on('o.hasta', '>=', 'p.desde')->whereNull('o.anulado_en'))
            ->join('pedido_hospedaje_cuartos as d', fn ($j) => $j->on('d.pedido_hospedaje_id', '=', 'o.id')->on('d.numero', '=', 'c.numero'))
            ->whereNull('p.anulado_en')->whereIn('p.id', $pedidos->pluck('id'))->orderBy('c.numero')->orderBy('o.id')->get(['p.id', 'c.numero', 'o.anio', 'o.correlativo'])
            ->groupBy('id')->map(fn ($g) => $g->map(fn ($x) => "{$x->numero} (".self::numeroDe($x).')')->all())->all();
    }

    private static function numeroDe(object $x): string
    {
        return (new PedidoHospedaje)->forceFill(['anio' => $x->anio, 'correlativo' => $x->correlativo])->numero;
    }

    // ───────────────────────── El hotel ─────────────────────────

    /** Los que todavía esperan números o personas por ubicar. */
    private static function porLlenar(Builder $q): Builder
    {
        return $q->whereNull('anulado_en')->where('hasta', '>=', PedidosHospedaje::limite())
            ->whereRaw('((SELECT sum(h.cantidad) FROM pedido_hospedaje_habitaciones h WHERE h.pedido_hospedaje_id = pedidos_hospedaje.id) > (SELECT count(*) FROM pedido_hospedaje_cuartos c WHERE c.pedido_hospedaje_id = pedidos_hospedaje.id)
                OR EXISTS (SELECT 1 FROM pedido_hospedaje_personas x WHERE x.pedido_hospedaje_id = pedidos_hospedaje.id AND x.cuarto_id IS NULL))');
    }

    public static function delProveedor(Proveedor $prov, bool $porLlenar, int $pagina): array
    {
        $base = fn () => PedidoHospedaje::where('proveedor_id', $prov->id);
        $abiertos = fn () => self::porLlenar($base());
        $q = $porLlenar ? $abiertos : $base;
        $total = $q()->count();
        $pagina = max(1, min($pagina, (int) ceil($total / self::POR_PAGINA)));
        $filas = $q()->with(['habitaciones', 'personas', 'cuartos', 'nochesConformes', 'proyecto:id,codigo,nombre'])->orderByDesc('desde')->orderByDesc('id')->forPage($pagina, self::POR_PAGINA)->get();
        $repetidas = self::repetidas($filas);

        return ['data' => $filas->map(fn (PedidoHospedaje $p) => ['id' => $p->id, 'numero' => $p->numero, 'obra' => "{$p->proyecto->codigo} — {$p->proyecto->nombre}", 'solicitante' => $p->solicitante_nombre, 'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString(), 'noches' => $p->noches,
            'hora_salida' => PedidosHospedaje::hora($p->hora_salida), 'hora_entrada' => PedidosHospedaje::hora($p->hora_entrada), 'condiciones' => $p->condiciones, 'habitaciones' => PedidosHospedaje::habitaciones($p), 'anulado_motivo' => $p->anulado_motivo,
            'escribe' => self::abierto($p), 'cuadro' => self::datos($p, $repetidas[$p->id] ?? []), 'conformidad' => ConformidadHospedaje::datos($p)])->values(),
            'total' => $total, 'pagina' => $pagina, 'por_pagina' => self::POR_PAGINA, 'tipos' => PedidosHospedaje::tipos(), 'hoy' => PedidosAlimentacion::hoy(), 'resumen' => ['por_llenar' => $abiertos()->count(), 'todos' => $base()->count()]];
    }

    /** Todas sus habitaciones ocupadas entre dos días (por semana o por mes), de cualquier pedido. */
    public static function periodo(Proveedor $prov, string $desde, string $hasta): array
    {
        return PedidoHospedaje::where('proveedor_id', $prov->id)->whereNull('anulado_en')->where('desde', '<=', $hasta)->where('hasta', '>=', $desde)->with(['personas', 'cuartos', 'proyecto:id,codigo'])->orderBy('desde')->orderBy('id')->get()
            ->flatMap(fn (PedidoHospedaje $p) => array_map(fn ($c) => $c + ['pedido' => $p->numero, 'obra' => $p->proyecto->codigo, 'desde' => $p->desde->toDateString(), 'hasta' => $p->hasta->toDateString()], self::cuartos($p)))
            ->sort(fn ($a, $b) => strnatcmp($a['numero'], $b['numero']) ?: $a['desde'] <=> $b['desde'])->values()->all();
    }

    public static function unoDelProveedor(Proveedor $prov, int $id): PedidoHospedaje
    {
        return PedidoHospedaje::where('proveedor_id', $prov->id)->find($id) ?? abort(404, 'Ese pedido no existe o ya no es tuyo.');
    }

    private static function abierto(PedidoHospedaje $p): bool
    {
        return $p->anulado_en === null && $p->hasta->toDateString() >= PedidosHospedaje::limite();
    }

    /** @param list<array{tipo: string, numero: string, personas: string[]}> $cuartos */
    public static function guardar(Proveedor $prov, int $id, string $huella, array $cuartos): PedidoHospedaje
    {
        return DB::transaction(function () use ($prov, $id, $huella, $cuartos) {
            // Los cuadros de un hotel se guardan de a uno: así no se cruza una habitación repetida.
            Proveedor::whereKey($prov->id)->lockForUpdate()->first();
            $p = PedidoHospedaje::where('proveedor_id', $prov->id)->lockForUpdate()->find($id) ?? abort(404, 'Ese pedido no existe o ya no es tuyo.');
            abort_if($p->anulado_en !== null, 409, 'Ese pedido está anulado.');
            abort_unless(self::abierto($p), 409, 'Ese pedido ya pasó: su cuadro ya no se cambia.');
            $p->load(['habitaciones', 'personas', 'cuartos']);
            abort_if(self::huella($p) !== $huella, 409, 'El pedido cambió mientras escribías. Ábrelo otra vez.');

            $numeros = [];
            $cuantos = [];
            $ubicadas = [];
            foreach ($cuartos as $c) {
                [$texto, $entran] = PedidoHospedaje::TIPOS[$c['tipo']];
                isset($numeros[$c['numero']]) && self::error("La habitación {$c['numero']} está repetida.");
                $numeros[$c['numero']] = true;
                $cuantos[$c['tipo']] = ($cuantos[$c['tipo']] ?? 0) + 1;
                $cuantos[$c['tipo']] <= ($pidio = (int) $p->habitaciones->firstWhere('tipo', $c['tipo'])?->cantidad) || self::error("Te pidieron $pidio de tipo $texto y escribiste más.");
                count($c['personas']) <= $entran || self::error("En la {$c['numero']} ($texto) ".($entran === 1 ? 'entra 1 persona.' : "entran hasta $entran personas."));
                foreach ($c['personas'] as $clave) {
                    $x = $p->personas->firstWhere('clave', $clave) ?? self::error('Hay una persona que no es de este pedido.');
                    $x->tipo === $c['tipo'] || self::error("A {$x->nombre} le pidieron habitación ".PedidoHospedaje::TIPOS[$x->tipo][0].", no $texto.");
                    isset($ubicadas[$clave]) && self::error("{$x->nombre} está en dos habitaciones.");
                    $ubicadas[$clave] = true;
                }
            }
            $otro = PedidoHospedajeCuarto::query()->join('pedidos_hospedaje as p', 'p.id', '=', 'pedido_hospedaje_id')->where('p.proveedor_id', $prov->id)->whereNull('p.anulado_en')->where('p.id', '<>', $p->id)
                ->where('p.desde', '<=', $p->hasta)->where('p.hasta', '>=', $p->desde)->whereIn('numero', array_map('strval', array_keys($numeros)))->orderBy('numero')->first(['numero', 'p.anio', 'p.correlativo', 'p.desde', 'p.hasta']);
            if ($otro !== null) {
                self::error("La habitación {$otro->numero} ya está ocupada en el pedido ".self::numeroDe($otro).', del '.date('d/m/Y', strtotime($otro->desde)).' al '.date('d/m/Y', strtotime($otro->hasta)).'.');
            }

            foreach ($p->nochesConformes()->whereNotNull('no_conformes')->orderBy('fecha')->get() as $n) {
                foreach ($n->no_conformes as $x) {
                    collect($cuartos)->contains(fn ($c) => $c['numero'] === $x && $c['tipo'] === $n->tipo) || self::error("La habitación $x quedó como no conforme la noche del {$n->fecha->format('d/m/Y')}: su número ya no se cambia.");
                }
            }

            $p->cuartos()->delete(); // deja a todos sin habitación
            foreach ($cuartos as $c) {
                $nuevo = (new PedidoHospedajeCuarto)->forceFill(['pedido_hospedaje_id' => $p->id, 'tipo' => $c['tipo'], 'numero' => $c['numero']]);
                $nuevo->save();
                $p->personas->whereIn('clave', $c['personas'])->each(fn ($x) => $p->personas()->whereKey($x->id)->update(['cuarto_id' => $nuevo->id]));
            }
            $p->timestamps = false; // no es un cambio del pedido
            $p->forceFill(['cuadro_en' => now()])->save();

            return $p->load(['habitaciones', 'personas', 'cuartos']);
        });
    }

    /** Al modificar el pedido: si piden menos habitaciones de un tipo, salen primero las vacías. Devuelve las que quedan, id => tipo. */
    public static function alCambiarPedido(PedidoHospedaje $p, array $pedidas, array $siguen): array
    {
        foreach ($p->cuartos()->orderBy('id')->get()->groupBy('tipo') as $tipo => $cuartos) {
            $sobran = $cuartos->sortBy(fn ($c) => in_array($c->id, $siguen, true) ? 0 : 1)->values()->slice($pedidas[$tipo] ?? 0);
            PedidoHospedajeCuarto::whereIn('id', $sobran->pluck('id'))->delete();
        }

        return $p->cuartos()->pluck('tipo', 'id')->all();
    }

    private static function error(string $texto): never
    {
        throw ValidationException::withMessages(['cuartos' => [$texto]]);
    }
}
