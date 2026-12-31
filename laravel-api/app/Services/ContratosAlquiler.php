<?php

namespace App\Services;

use App\Models\ContratoAlquiler;
use App\Models\ContratoAlquilerItem;
use App\Models\Cotizacion;
use App\Models\CotizacionProveedor;
use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\Moneda;
use App\Models\Orden;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Contratos de alquiler»: lo que se acordó con el proveedor de los equipos
 * (horas máquina, tarifa sin IGV, horas mínimas y adelanto). De aquí toma la
 * tarifa la valorización a proveedores, para que quien la elabora no la ponga.
 *
 * - Los digitan el administrador corporativo y el gerente, de todos los proyectos.
 * - Solo equipos pesados del proyecto (se pagan por hora) y del mismo proveedor.
 * - Un equipo no puede estar en dos contratos con fechas que se cruzan.
 */
class ContratosAlquiler
{
    private const MAX_ITEMS = 50;

    public static function puede(CuentaEmpleado|User $actor): bool
    {
        return $actor instanceof User
            ? $actor->empresa_id !== null
            : AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->exists();
    }

    /** @return Collection<int, Proyecto> */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        return Proyecto::where('empresa_id', $actor->empresa_id)->orderBy('codigo')->get();
    }

    public static function ver(Proyecto $p): array
    {
        return [
            'proveedores' => self::proveedores($p)->values(),
            'monedas' => Moneda::where('activo', true)->orderBy('id')->get(['id', 'codigo', 'nombre', 'simbolo']),
            'igv' => Orden::IGV * 100,
            'contratos' => ContratoAlquiler::where('proyecto_id', $p->id)->with(['items.equipo.dato', 'moneda'])->withCount('valorizaciones')->orderByDesc('desde')->orderByDesc('id')->get()->map(fn (ContratoAlquiler $c) => self::fila($c)),
        ];
    }

    public static function guardar(CuentaEmpleado|User $actor, Proyecto $p, ?int $id, array $d): ContratoAlquiler
    {
        return DB::transaction(function () use ($actor, $p, $id, $d) {
            // Uno por vez en la empresa: el número y los cruces de fechas se miran sin que otro guarde en medio.
            DB::table('empresas')->where('id', $p->empresa_id)->lockForUpdate()->first();
            $c = $id === null ? new ContratoAlquiler : self::buscar($p, $id, $d['version'] ?? null);
            [$datos, $items] = self::revisar($p, $c, $d);
            $quien = $actor instanceof User ? $actor->name : $actor->empleadosActivos()->value('nombre_completo');
            $c->fill($datos);
            $c->empresa_id = $p->empresa_id;
            $c->proyecto_id = $p->id;
            $c->creado_nombre ??= $quien;
            $c->actualizado_nombre = $quien;
            $c->version = $c->exists ? $c->version + 1 : 1;
            $c->save();
            // Las líneas conservan su id: a ellas apuntará la valorización.
            $c->items()->whereNotIn('equipo_id', array_column($items, 'equipo_id'))->delete();
            foreach ($items as $i) {
                $c->items()->updateOrCreate(['equipo_id' => $i['equipo_id']], $i);
            }

            return $c;
        });
    }

    public static function quitar(Proyecto $p, int $id, mixed $version): void
    {
        DB::transaction(function () use ($p, $id, $version) {
            $c = self::buscar($p, $id, $version);
            abort_if($c->valorizaciones()->exists(), 409, 'Este contrato ya tiene valorizaciones: no se puede borrar.');
            $c->delete();
        });
    }

    // ── Ayudas ──

    private static function fila(ContratoAlquiler $c): array
    {
        return $c->only(['id', 'numero', 'proveedor', 'proveedor_ruc', 'descripcion', 'moneda_id', 'igv', 'adelanto', 'version', 'creado_nombre', 'actualizado_nombre']) + [
            'desde' => $c->desde->toDateString(), 'hasta' => $c->hasta->toDateString(),
            'simbolo' => $c->moneda->simbolo, 'moneda' => $c->moneda->codigo,
            'actualizado_en' => $c->updated_at->toIso8601String(), 'valorizaciones' => (int) $c->valorizaciones_count,
            'items' => $c->items->map(fn (ContratoAlquilerItem $i) => $i->only(['equipo_id', 'concepto', 'cantidad', 'precio', 'horas_minimas'])
                + ['codigo' => $i->equipo->codigo, 'equipo' => PartesEquipos::nombreEquipo($i->equipo), 'unidad' => ContratoAlquilerItem::UNIDAD, 'total' => $i->total()]),
            'montos' => $c->montos(),
        ];
    }

    /**
     * Proveedores con equipos pesados en el máster del proyecto. Con RUC
     * registrado en Logística, vale el nombre de Logística.
     *
     * @return Collection<string, array>
     */
    private static function proveedores(Proyecto $p): Collection
    {
        $equipos = Equipo::where('proyecto_id', $p->id)->where('tipo', 'pesado')->whereNotNull('proveedor')->with('dato')->orderBy('codigo')->get();
        $registrados = Proveedor::where('empresa_id', $p->empresa_id)->whereIn('ruc', $equipos->pluck('proveedor_ruc')->filter()->unique())->get(['id', 'ruc', 'razon_social'])->keyBy('ruc');
        $monedas = self::monedasDeLogistica($p, $registrados->pluck('id'));

        return $equipos->groupBy(fn (Equipo $e) => self::clave($e->proveedor_ruc, $e->proveedor))->map(fn (Collection $x, $clave) => [
            'clave' => (string) $clave, 'ruc' => $x[0]->proveedor_ruc, 'nombre' => $registrados[$x[0]->proveedor_ruc]?->razon_social ?? $x[0]->proveedor,
            'moneda' => $monedas[$registrados[$x[0]->proveedor_ruc]?->id ?? 0] ?? null,
            'equipos' => $x->map(fn (Equipo $e) => ['id' => $e->id, 'codigo' => $e->codigo, 'nombre' => PartesEquipos::nombreEquipo($e), 'activo' => $e->activo])->values(),
        ])->sortBy('nombre');
    }

    /**
     * La moneda con la que Logística trabaja con cada proveedor: la de su última
     * orden (primero las de este proyecto) o, si no tiene, la de su última
     * cotización enviada. Solo monedas activas.
     *
     * @return array<int, array{id: int, origen: string}> por id de proveedor
     */
    private static function monedasDeLogistica(Proyecto $p, Collection $ids): array
    {
        $activas = Moneda::where('activo', true)->pluck('id');
        $ordenes = Orden::where('empresa_id', $p->empresa_id)->whereIn('proveedor_id', $ids)->whereIn('moneda_id', $activas)->where('estado', '!=', Orden::ANULADA)
            ->with('tipoOrden')->orderByRaw('(proyecto_id is not distinct from ?) desc', [$p->id])->orderByDesc('fecha')->orderByDesc('id')->get()->unique('proveedor_id');
        $r = [];
        foreach ($ordenes as $o) {
            $r[$o->proveedor_id] = ['id' => $o->moneda_id, 'origen' => "la orden {$o->numeroConTipo()}"];
        }
        $cotizaciones = CotizacionProveedor::whereIn('proveedor_id', $ids)->whereNotIn('proveedor_id', array_keys($r))
            ->whereHas('cotizacion', fn ($q) => $q->where('empresa_id', $p->empresa_id)->where('estado', Cotizacion::ENVIADA)->whereIn('moneda_id', $activas))
            ->with('cotizacion')->get()->sortByDesc(fn ($x) => [$x->cotizacion->fecha->toDateString(), $x->cotizacion_id])->unique('proveedor_id');
        foreach ($cotizaciones as $x) {
            $r[$x->proveedor_id] = ['id' => $x->cotizacion->moneda_id, 'origen' => "la cotización {$x->cotizacion->numero}"];
        }

        return $r;
    }

    private static function clave(?string $ruc, string $nombre): string
    {
        return $ruc ?? "n:$nombre";
    }

    private static function buscar(Proyecto $p, int $id, mixed $version): ContratoAlquiler
    {
        $c = ContratoAlquiler::where('proyecto_id', $p->id)->lockForUpdate()->find($id) ?? abort(404, 'Ese contrato ya no existe.');
        abort_unless((string) $c->version === (is_scalar($version) ? (string) $version : ''), 409, "{$c->actualizado_nombre} cambió este contrato mientras lo tenías abierto. Vuelve a abrirlo.");

        return $c;
    }

    /** @return array{0: array, 1: list<array>} */
    private static function revisar(Proyecto $p, ContratoAlquiler $c, array $d): array
    {
        $err = [];
        $r = ['numero' => MasterEquipos::mayusculas($d['numero'] ?? null), 'descripcion' => MasterEquipos::mayusculas($d['descripcion'] ?? null),
            'desde' => MasterEquipos::fecha($d['desde'] ?? null), 'hasta' => MasterEquipos::fecha($d['hasta'] ?? null)];
        foreach (['numero' => ['el número del contrato', 60], 'descripcion' => ['la descripción del servicio', 200]] as $k => [$que, $max]) {
            if ($r[$k] === null) {
                $err[$k] = "Escribe $que.";
            } elseif (mb_strlen($r[$k]) > $max) {
                $err[$k] = "Máximo $max letras.";
            }
        }
        if (! isset($err['numero']) && ContratoAlquiler::where('empresa_id', $p->empresa_id)->where('numero', $r['numero'])->whereKeyNot($c->id ?? 0)->exists()) {
            $err['numero'] = 'Ya hay un contrato con ese número.';
        }
        if ($r['desde'] === null || $r['hasta'] === null) {
            $err['vigencia'] = 'Elige desde y hasta cuándo rige el contrato.';
        } elseif ($r['desde'] > $r['hasta']) {
            $err['vigencia'] = 'La primera fecha debe ser antes que la segunda.';
        }
        $moneda = $d['moneda_id'] ?? null;
        $r['moneda_id'] = is_numeric($moneda) ? Moneda::where(fn ($q) => $q->where('activo', true)->orWhere('id', $c->moneda_id ?? 0))->whereKey((int) $moneda)->value('id') : null;
        if ($r['moneda_id'] === null) {
            $err['moneda_id'] = 'Elige la moneda.';
        }
        $r['igv'] = self::numero($d['igv'] ?? null, 100, 'igv', $err, true) ?? 0;
        $r['adelanto'] = MasterEquipos::texto($d['adelanto'] ?? null) === null ? 0 : self::numero($d['adelanto'], 999999999, 'adelanto', $err, true);

        // El proveedor sale del máster; el que ya tenía el contrato se conserva aunque el máster cambie.
        $clave = MasterEquipos::texto($d['proveedor'] ?? null);
        $prov = self::proveedores($p)->get($clave ?? '');
        $mismo = $c->exists && $clave === self::clave($c->proveedor_ruc, $c->proveedor);
        if (! $prov && ! $mismo) {
            $err['proveedor'] = 'Elige el proveedor.';
        }
        [$r['proveedor'], $r['proveedor_ruc']] = $prov ? [$prov['nombre'], $prov['ruc']] : [$c->proveedor, $c->proveedor_ruc];
        $permitidos = collect($prov['equipos'] ?? [])->pluck('codigo', 'id');
        if ($mismo) {
            $permitidos = $permitidos->union($c->items()->with('equipo')->get()->mapWithKeys(fn ($i) => [$i->equipo_id => $i->equipo->codigo]));
        }

        $items = [];
        $filas = is_array($d['items'] ?? null) ? array_values($d['items']) : [];
        if ($filas === []) {
            $err['items'] = 'Agrega por lo menos un equipo.';
        } elseif (count($filas) > self::MAX_ITEMS) {
            $err['items'] = 'Máximo '.self::MAX_ITEMS.' equipos por contrato.';
            $filas = [];
        }
        foreach ($filas as $n => $f) {
            $f = is_array($f) ? $f : [];
            $id = is_numeric($f['equipo_id'] ?? null) ? (int) $f['equipo_id'] : 0;
            if (! $permitidos->has($id)) {
                $err["items.$n.equipo_id"] = 'Elige un equipo de ese proveedor.';
            } elseif (in_array($id, array_column($items, 'equipo_id'), true)) {
                $err["items.$n.equipo_id"] = "{$permitidos[$id]} está dos veces.";
            } elseif (! isset($err['vigencia']) && $otro = self::cruce($c, $id, $r['desde'], $r['hasta'])) {
                $err["items.$n.equipo_id"] = "{$permitidos[$id]} ya está en el contrato {$otro->numero}, del {$otro->desde->format('d/m/Y')} al {$otro->hasta->format('d/m/Y')}.";
            }
            $concepto = MasterEquipos::mayusculas($f['concepto'] ?? null);
            if ($concepto === null || mb_strlen($concepto) > 200) {
                $err["items.$n.concepto"] = $concepto === null ? 'Escribe el concepto.' : 'Máximo 200 letras.';
            }
            $items[] = [
                'orden' => $n + 1, 'equipo_id' => $id, 'concepto' => $concepto,
                'cantidad' => self::numero($f['cantidad'] ?? null, 999999, "items.$n.cantidad", $err),
                'precio' => self::numero($f['precio'] ?? null, 9999999, "items.$n.precio", $err),
                'horas_minimas' => MasterEquipos::texto($f['horas_minimas'] ?? null) === null ? null : self::numero($f['horas_minimas'], 744, "items.$n.horas_minimas", $err),
            ];
        }
        if ($err === [] && $r['adelanto'] > ($total = array_sum(array_map(fn ($i) => round($i['cantidad'] * $i['precio'], 2), $items)))) {
            $err['adelanto'] = 'El adelanto no puede pasar del total del contrato ('.number_format($total, 2).').';
        }
        $err += $err === [] && $c->exists ? self::yaValorizado($c, $r, $items) : [];
        if ($err !== []) {
            throw ValidationException::withMessages($err);
        }

        return [$r, $items];
    }

    /** Lo que ya no puede cambiar porque hay valorizaciones hechas con el contrato. */
    private static function yaValorizado(ContratoAlquiler $c, array $r, array $items): array
    {
        $todas = $c->valorizaciones()->with('items')->get();
        $hechas = $todas->where('estado', '!=', 'anulada');
        $err = [];
        if ($hechas->isNotEmpty()) {
            $err = self::conVigentes($c, $r, $hechas);
        }
        // La anulada guarda lo que se digitó de cada equipo: tampoco se le quitan.
        $salen = $c->items()->with('equipo')->whereNotIn('equipo_id', array_column($items, 'equipo_id'))->whereIn('id', $todas->flatMap->items->pluck('contrato_alquiler_item_id'))->get();
        if ($salen->isNotEmpty()) {
            $err['items'] = $salen->map(fn ($i) => $i->equipo->codigo)->implode(', ').' ya está en una valorización: no se puede quitar.';
        }

        return $err;
    }

    /** @param  Collection  $hechas  las que no se anularon */
    private static function conVigentes(ContratoAlquiler $c, array $r, Collection $hechas): array
    {
        $err = [];
        if ($r['proveedor_ruc'] !== $c->proveedor_ruc || ($c->proveedor_ruc === null && $r['proveedor'] !== $c->proveedor)) {
            $err['proveedor'] = 'El contrato ya tiene valorizaciones: no se puede cambiar el proveedor.';
        }
        if ($r['moneda_id'] !== $c->moneda_id) {
            $err['moneda_id'] = 'El contrato ya tiene valorizaciones: no se puede cambiar la moneda.';
        }
        [$desde, $hasta] = [$hechas->min('desde'), $hechas->max('hasta')];
        if ($r['desde'] > $desde->toDateString() || $r['hasta'] < $hasta->toDateString()) {
            $err['vigencia'] = "Ya hay valorizaciones del {$desde->format('d/m/Y')} al {$hasta->format('d/m/Y')}: la vigencia debe incluir esas fechas.";
        }

        return $err;
    }

    private static function cruce(ContratoAlquiler $c, int $equipoId, string $desde, string $hasta): ?ContratoAlquiler
    {
        return ContratoAlquiler::whereKeyNot($c->id ?? 0)->where('desde', '<=', $hasta)->where('hasta', '>=', $desde)
            ->whereHas('items', fn ($q) => $q->where('equipo_id', $equipoId))->first();
    }

    /** Número con hasta dos decimales, mayor que cero (o desde cero). */
    private static function numero(mixed $v, float $max, string $campo, array &$err, bool $cero = false): ?float
    {
        $t = MasterEquipos::texto($v);
        if ($t === null || ! preg_match('/^\d+(\.\d{1,2})?$/', $t) || (float) $t > $max || (! $cero && (float) $t <= 0)) {
            $err[$campo] = match (true) {
                $t === null => 'Falta este dato.',
                ! preg_match('/^\d+(\.\d{1,2})?$/', $t) => 'Escribe un número con hasta dos decimales.',
                (float) $t > $max => 'Máximo '.number_format($max).'.',
                default => 'Debe ser mayor que cero.',
            };

            return null;
        }

        return (float) $t;
    }
}
