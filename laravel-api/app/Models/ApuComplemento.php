<?php

namespace App\Models;

use App\Services\ApusExcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cómo se compra un insumo del APU que está en otra unidad: «3 BALDE de 5
 * GALON». Es para toda la partida, no por unidad, y no cambia el APU ni el
 * presupuesto: si pasa lo previsto, solo se avisa. El precio es opcional
 * (0 = sin precio) y la equivalencia también: vacía, se entiende que esa
 * cantidad cubre lo que falta.
 */
class ApuComplemento extends Model
{
    public const MAXIMO = 50;

    /** Todo lo fija guardarInsumo(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['equivale' => 'decimal:6', 'cantidad' => 'decimal:4', 'precio' => 'decimal:4', 'parcial' => 'decimal:2'];
    }

    public static function clave(string $insumo, string $unidad): string
    {
        return mb_substr(ApusExcel::comparable($insumo), 0, 300).'|'.ApusExcel::unidad($unidad);
    }

    /**
     * Los insumos materiales del APU de la partida con lo que necesita toda la
     * partida y su complemento. Los complementos cuyo insumo ya no está en el
     * APU salen al final, con necesita = null.
     *
     * Para muchas partidas a la vez: con `apu.recursos` ya cargado y sus
     * complementos (en orden) en $guardados.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function dePartida(PresupuestoPartida $partida, ?Collection $guardados = null): Collection
    {
        $apu = $guardados === null ? $partida->apu()->with('recursos')->first() : $partida->apu;
        $guardados = ($guardados ?? self::where('presupuesto_partida_id', $partida->id)->orderBy('orden')->get())->groupBy('clave');
        $materiales = $apu?->recursos->where('tipo', 'material')
            ->reject(fn (ApuRecurso $r) => Apu::esPorcentaje($r->unidad))
            ->groupBy(fn (ApuRecurso $r) => self::clave($r->descripcion, $r->unidad)) ?? collect();
        $metrado = $partida->metrado ?? '0';
        $normales = $materiales->filter(fn (Collection $rs) => $rs->contains('detalle', false));
        $conDetalle = $materiales->diffKeys($normales)->flatten(1)->pluck('detalle_de')->filter()->flip();

        $lista = $materiales->map(function (Collection $rs, string $clave) use ($guardados, $metrado, $normales, $conDetalle) {
            $necesita = $costo = '0';
            $detalle = $rs->every('detalle', true);
            foreach ($rs->where('detalle', false) as $r) {
                $cantidad = bcmul($r->cantidad, $metrado, 12);
                $necesita = bcadd($necesita, $cantidad, 12);
                $costo = bcadd($costo, bcmul($cantidad, $r->precio, 12), 12);
            }

            return self::resumen($rs[0]->descripcion, $rs[0]->unidad, Apu::redondear($necesita, 4), Apu::redondear($costo, 2), $guardados[$clave] ?? collect())
                // Solo detalle: no hay nada previsto; la cantidad escrita es una referencia.
                + ['detalle' => $detalle, 'referencia' => $detalle ? $rs->reduce(fn (string $s, ApuRecurso $r) => bcadd($s, $r->cantidad, 4), '0.0000') : null,
                    'detalle_de' => $detalle ? ($normales[$rs->pluck('detalle_de')->filter()->first() ?? ''][0]->descripcion ?? null) : null,
                    // Tiene detalles: ya no se pide el original, se piden ellos.
                    'reemplazado' => ! $detalle && isset($conDetalle[$clave])];
        });
        $sueltos = $guardados->diffKeys($materiales)->map(fn (Collection $items) => self::resumen($items[0]->insumo, $items[0]->unidad, null, null, $items));

        return $lista->values()->concat($sueltos->values());
    }

    private static function resumen(string $insumo, string $unidad, ?string $necesita, ?string $costoApu, Collection $items): array
    {
        $cubre = $costo = '0';
        foreach ($items as $i) {
            $cubre = bcadd($cubre, bcmul($i->cantidad, $i->equivale, 10), 10);
            $costo = bcadd($costo, $i->parcial, 2);
        }

        return [
            'insumo' => $insumo,
            'unidad' => $unidad,
            'necesita' => $necesita,       // de toda la partida, en la unidad del APU
            'costo_apu' => $costoApu,
            'cubre' => Apu::redondear($cubre, 4),
            'costo' => bcadd($costo, '0', 2),
            // Avisos (se permite igual): cuesta más que el APU, o lo comprado no alcanza.
            'pasa_costo' => $items->isNotEmpty() && $costoApu !== null && bccomp($costo, $costoApu, 2) > 0,
            'falta' => $items->isNotEmpty() && $necesita !== null && bccomp(Apu::redondear($cubre, 4), $necesita, 4) < 0,
            'items' => $items->map->only(['descripcion', 'unidad_compra', 'equivale', 'cantidad', 'precio', 'parcial'])->values()->all(),
        ];
    }

    /**
     * Deja el complemento de un insumo con estas filas (ninguna = lo quita) y
     * recuerda sus equivalencias para la empresa.
     *
     * @param  array<int, mixed>  $filas  descripcion, unidad_compra, equivale, cantidad, precio
     */
    public static function guardarInsumo(Empleado $quien, PresupuestoPartida $partida, string $insumo, string $unidad, array $filas): void
    {
        $clave = self::clave($insumo, $unidad);
        $limpias = self::limpiar($filas);

        DB::transaction(function () use ($quien, $partida, $insumo, $unidad, $clave, $limpias) {
            PresupuestoPartida::whereKey($partida->id)->lockForUpdate()->firstOrFail();
            $actual = self::dePartida($partida)->first(fn ($x) => self::clave($x['insumo'], $x['unidad']) === $clave);
            // Uno suelto (su insumo ya no está en el APU) solo se puede quitar.
            if (! $actual || ($actual['necesita'] === null && $limpias)) {
                throw ValidationException::withMessages(['insumo' => "«{$insumo}» ya no está en los insumos materiales de este APU. Cierra y vuelve a abrir la partida."]);
            }
            $escritas = array_filter($limpias, fn ($f) => $f['equivale'] !== null); // las deducidas no se recuerdan: solo valen para esta partida
            $limpias = self::deducirEquivalencias($limpias, $actual['necesita'] ?? '0');
            self::where('presupuesto_partida_id', $partida->id)->where('clave', $clave)->delete();
            if (! $limpias) {
                return;
            }
            $ahora = now();
            self::insert(array_map(fn ($f, $i) => $f + [
                'presupuesto_partida_id' => $partida->id, 'clave' => $clave, 'insumo' => $actual['insumo'], 'unidad' => $actual['unidad'], 'orden' => $i + 1,
                'actualizado_por' => $quien->id, 'actualizado_nombre' => $quien->nombre_completo, 'created_at' => $ahora, 'updated_at' => $ahora,
            ], $limpias, array_keys($limpias)));

            $recordar = [];
            foreach ($escritas as $f) {
                $suya = self::clave($f['descripcion'], $f['unidad_compra']);
                $recordar[$suya] = [
                    'empresa_id' => $quien->empresa_id, 'unidad_clave' => ApusExcel::unidad($unidad), 'insumo_clave' => mb_substr(ApusExcel::comparable($insumo), 0, 300), 'clave' => $suya,
                    'descripcion' => $f['descripcion'], 'unidad_compra' => $f['unidad_compra'], 'equivale' => $f['equivale'], 'precio' => $f['precio'],
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ];
            }
            DB::table('equivalencias_compra')->upsert(array_values($recordar), ['empresa_id', 'unidad_clave', 'clave'],
                ['insumo_clave', 'descripcion', 'unidad_compra', 'equivale', 'updated_at',
                    // Guardar sin precio no borra el último que se usó.
                    'precio' => DB::raw('CASE WHEN excluded.precio > 0 THEN excluded.precio ELSE equivalencias_compra.precio END')]);
        });
    }

    /** A las filas sin equivalencia les reparte lo que falta cubrir de la partida, según su cantidad. */
    private static function deducirEquivalencias(array $filas, string $necesita): array
    {
        $falta = $necesita;
        $cantidad = '0';
        foreach ($filas as $f) {
            if ($f['equivale'] === null) {
                $cantidad = bcadd($cantidad, $f['cantidad'], 4);
            } else {
                $falta = bcsub($falta, bcmul($f['cantidad'], $f['equivale'], 10), 10);
            }
        }
        foreach ($filas as $i => &$f) {
            if ($f['equivale'] !== null) {
                continue;
            }
            if (bccomp($falta, '0', 10) <= 0) {
                throw ValidationException::withMessages(["items.$i.equivale" => 'Fila '.($i + 1).': las otras filas ya cubren lo que necesita la partida. Escribe la equivalencia o quita la fila.']);
            }
            // Hacia arriba, para que el redondeo no deje la partida sin cubrir.
            $e = bcdiv($falta, $cantidad, 6);
            $f['equivale'] = bccomp(bcmul($e, $cantidad, 10), $falta, 10) < 0 ? bcadd($e, '0.000001', 6) : $e;
        }

        return $filas;
    }

    /** Lo ya usado en la empresa para esa unidad: primero lo de ese mismo insumo, luego lo más reciente. */
    public static function equivalencias(int $empresaId, string $insumo, string $unidad): Collection
    {
        return DB::table('equivalencias_compra')->where('empresa_id', $empresaId)->where('unidad_clave', ApusExcel::unidad($unidad))
            ->orderByRaw('insumo_clave = ? DESC', [mb_substr(ApusExcel::comparable($insumo), 0, 300)])->orderByDesc('updated_at')->orderBy('descripcion')
            ->limit(200)->get(['descripcion', 'unidad_compra', 'equivale', 'precio']);
    }

    /** Sin equivalencia, null; sin precio, 0. @return array<int, array<string, string|null>> */
    private static function limpiar(array $filas): array
    {
        $errores = [];
        $limpias = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $n = $i + 1;
            $texto = fn (string $c) => is_scalar($f[$c] ?? null) ? trim(preg_replace('/\s+/u', ' ', (string) $f[$c])) : '';
            $numero = function (string $c, int $decimales, string $que, bool $cero) use ($f, $n, $i, &$errores): string {
                $v = is_float($f[$c] ?? null) ? sprintf('%.10F', $f[$c]) : (is_scalar($f[$c] ?? null) ? trim((string) $f[$c]) : '');
                $r = preg_match('/^\d{1,9}(\.\d+)?$/', $v) ? Apu::redondear($v, $decimales) : null;
                if ($r === null || (! $cero && bccomp($r, '0', $decimales) <= 0)) {
                    $errores["items.$i.$c"] = "Fila $n: ".($v === '' ? "falta $que." : "$que no es un número válido (usa punto decimal".($cero ? '' : ' y mayor que 0').').');

                    return '0';
                }

                return $r;
            };
            [$descripcion, $compra] = [$texto('descripcion'), $texto('unidad_compra')];
            if ($descripcion === '' || mb_strlen($descripcion) > 300) {
                $errores["items.$i.descripcion"] = "Fila $n: ".($descripcion === '' ? 'falta la descripción.' : 'la descripción tiene más de 300 caracteres.');
            }
            if ($compra === '' || mb_strlen($compra) > 20) {
                $errores["items.$i.unidad_compra"] = "Fila $n: ".($compra === '' ? 'falta la unidad de compra.' : 'la unidad de compra tiene más de 20 caracteres.');
            }
            $x = ['descripcion' => $descripcion, 'unidad_compra' => $compra, 'equivale' => $texto('equivale') === '' ? null : $numero('equivale', 6, 'la equivalencia', false),
                'cantidad' => $numero('cantidad', 4, 'la cantidad', false), 'precio' => $texto('precio') === '' ? '0.0000' : $numero('precio', 4, 'el precio', true)];
            $x['parcial'] = Apu::redondear(bcmul($x['cantidad'], $x['precio'], 8), 2);
            if (bccomp($x['parcial'], '999999999999', 2) > 0) {
                $errores["items.$i.precio"] = "Fila $n: el parcial sale demasiado grande.";
            }
            $limpias[] = $x;
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $limpias;
    }
}
