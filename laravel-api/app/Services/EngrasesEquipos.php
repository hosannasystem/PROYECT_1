<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\EquipoEngrase;
use App\Models\EquipoEngraseItem;
use App\Models\Material;
use App\Models\Proyecto;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puntos de engrase de los equipos.
 *
 * - Digita el asistente del jefe de equipos (o el jefe, si no hay). El jefe
 *   revisa: también puede agregar, corregir o eliminar, y aprueba.
 * - Aprobada, la hoja ya no se cambia ni se elimina.
 * - El material sale del catálogo de Logística (se copian código, nombre y
 *   unidad). NO descuenta del almacén: eso lo hace el vale de salida.
 * - Si la hora final es menor que la de inicio, el trabajo pasó la medianoche.
 */
class EngrasesEquipos
{
    private const DIAS = 60;

    // ── Ver ──

    /** Las hojas sin aprobar y las aprobadas de los últimos 60 días. */
    public static function ver(CuentaEmpleado $cuenta, Proyecto $p): array
    {
        $hoy = ActividadesControl::hoy();
        $equipos = Equipo::where('proyecto_id', $p->id)->where('activo', true)->with('dato')->orderBy('codigo')->get();
        $actuales = MantenimientosEquipos::actuales($equipos->pluck('id'));

        return [
            'puede_digitar' => self::cambia($cuenta, $p),
            'puede_aprobar' => AccesoActas::aprueba($cuenta, $p),
            'hoy' => $hoy,
            'dias' => self::DIAS,
            'equipos' => $equipos->map(fn (Equipo $e) => [
                'id' => $e->id, 'codigo' => $e->codigo, 'nombre' => PartesEquipos::nombreEquipo($e), 'tipo' => $e->tipo,
                'actual' => $actuales[$e->id]?->lectura_final ?? null, // horómetro o km del último parte
            ]),
            'hojas' => EquipoEngrase::where('proyecto_id', $p->id)
                ->where(fn ($q) => $q->whereNull('aprobado_en')->orWhere('fecha', '>=', date('Y-m-d', strtotime("$hoy -".self::DIAS.' day'))))
                ->with('items')->orderByDesc('fecha')->orderByDesc('id')->get()->map(fn (EquipoEngrase $h) => self::hoja($h)),
        ];
    }

    private static function hoja(EquipoEngrase $h): array
    {
        return [
            'id' => $h->id, 'equipo_id' => $h->equipo_id, 'equipo' => $h->equipo_nombre, 'codigo' => $h->equipo_codigo, 'tipo' => $h->tipo,
            'fecha' => $h->fecha->toDateString(), 'version' => $h->version,
            'digitado_nombre' => $h->digitado_nombre, 'modificado_nombre' => $h->modificado_nombre,
            'aprobado' => $h->aprobado_en ? ['nombre' => $h->aprobado_nombre, 'en' => $h->aprobado_en->toIso8601String()] : null,
            'items' => $h->items->map(fn (EquipoEngraseItem $i) => $i->only(['material_id', 'material_codigo', 'material', 'unidad', 'cantidad', 'descripcion', 'lectura'])
                + ['hora_inicio' => substr($i->hora_inicio, 0, 5), 'hora_final' => substr($i->hora_final, 0, 5), 'minutos' => $i->minutos()]),
        ];
    }

    /** Quien digita y el jefe que revisa. */
    public static function cambia(CuentaEmpleado $cuenta, Proyecto $p): bool
    {
        return AccesoEquipos::digita($cuenta, $p) || AccesoActas::aprueba($cuenta, $p);
    }

    /** Número del menú: las que el jefe debe aprobar. */
    public static function pendientes(CuentaEmpleado $cuenta): int
    {
        return EquipoEngrase::whereIn('proyecto_id', AccesoEquipos::proyectos($cuenta, [Area::MODULO_JEFE_EQUIPOS])->pluck('id'))->whereNull('aprobado_en')->count();
    }

    // ── Cambiar ──

    public static function crear(CuentaEmpleado $quien, Proyecto $p, mixed $equipoId, mixed $fecha, mixed $items): EquipoEngrase
    {
        return DB::transaction(function () use ($quien, $p, $equipoId, $fecha, $items) {
            // El equipo bloqueado: dos personas no crean la misma hoja a la vez.
            $e = is_numeric($equipoId) && strlen((string) $equipoId) < 18 ? Equipo::where('proyecto_id', $p->id)->where('activo', true)->with('dato')->lockForUpdate()->find((int) $equipoId) : null;
            $errores = $e ? [] : ['equipo_id' => 'Elige un equipo del máster.'];
            $fecha = self::fecha($fecha, $errores);
            if ($e && $fecha) {
                self::sinOtra($e->id, $fecha, null, $errores);
            }
            $filas = self::leer($p, $items, collect(), $errores);
            self::lanzar($errores);
            $h = new EquipoEngrase;
            $h->empresa_id = $p->empresa_id;
            $h->proyecto_id = $p->id;
            $h->equipo_id = $e->id;
            $h->tipo = $e->tipo;
            $h->equipo_nombre = PartesEquipos::nombreEquipo($e);
            $h->equipo_codigo = $e->codigo;
            $h->fecha = $fecha;
            $h->digitado_nombre = $quien->nombreCompleto();
            $h->save();
            $h->items()->createMany($filas);

            return $h;
        });
    }

    public static function guardar(CuentaEmpleado $quien, EquipoEngrase $hoja, mixed $fecha, mixed $items, mixed $version): EquipoEngrase
    {
        return self::sinAprobar($hoja, $version, function (EquipoEngrase $h) use ($quien, $fecha, $items) {
            Equipo::whereKey($h->equipo_id)->lockForUpdate()->first();
            $errores = [];
            $fecha = self::fecha($fecha, $errores);
            if ($fecha) {
                self::sinOtra($h->equipo_id, $fecha, $h->id, $errores);
            }
            $filas = self::leer($h->proyecto, $items, $h->items->pluck('material_id'), $errores);
            self::lanzar($errores);
            $h->forceFill(['fecha' => $fecha, 'modificado_nombre' => $quien->nombreCompleto(), 'version' => $h->version + 1])->save();
            $h->items()->delete();
            $h->items()->createMany($filas);
        });
    }

    public static function borrar(EquipoEngrase $hoja, mixed $version): void
    {
        self::sinAprobar($hoja, $version, fn (EquipoEngrase $h) => $h->delete());
    }

    public static function aprobar(CuentaEmpleado $quien, EquipoEngrase $hoja, mixed $version): EquipoEngrase
    {
        return self::sinAprobar($hoja, $version, fn (EquipoEngrase $h) => $h->forceFill([
            'aprobado_nombre' => $quien->nombreCompleto(), 'aprobado_en' => now(), 'version' => $h->version + 1,
        ])->save());
    }

    // ── Ayudas ──

    /** Solo mientras nadie la apruebe, y sobre lo que se vio (version). */
    private static function sinAprobar(EquipoEngrase $hoja, mixed $version, Closure $hacer): EquipoEngrase
    {
        return DB::transaction(function () use ($hoja, $version, $hacer) {
            $h = EquipoEngrase::whereKey($hoja->id)->lockForUpdate()->first();
            if (! $h) {
                self::lanzar(['hoja' => 'Otra persona eliminó esta hoja. Recarga la página.']);
            }
            if ($h->aprobado_en) {
                self::lanzar(['hoja' => "Esta hoja ya la aprobó {$h->aprobado_nombre}: no se puede cambiar."]);
            }
            if (! is_numeric($version) || (int) $version !== $h->version) {
                self::lanzar(['hoja' => 'Otra persona cambió esta hoja mientras la tenías abierta. Recarga la página.']);
            }
            $hacer($h);

            return $h;
        });
    }

    private static function fecha(mixed $v, array &$errores): ?string
    {
        $f = MasterEquipos::fecha($v);
        if ($f === null || $f > ActividadesControl::hoy()) {
            $errores['fecha'] = $f ? 'No puede ser futura.' : 'Falta la fecha.';

            return null;
        }

        return $f;
    }

    private static function sinOtra(int $equipoId, string $fecha, ?int $id, array &$errores): void
    {
        if (EquipoEngrase::where('equipo_id', $equipoId)->where('fecha', $fecha)->whereNull('aprobado_en')->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            $errores['fecha'] = 'Este equipo ya tiene una hoja sin aprobar en esa fecha: ábrela y agrega ahí los ítems.';
        }
    }

    /**
     * @param  Collection<int, int>  $antes  materiales que la hoja ya tenía (valen aunque los desactiven)
     * @return list<array<string, mixed>>
     */
    private static function leer(Proyecto $p, mixed $items, $antes, array &$errores): array
    {
        $ids = collect(is_array($items) ? $items : [])->map(fn ($f) => is_array($f) ? ($f['material_id'] ?? null) : null)
            ->filter(fn ($x) => is_numeric($x) && strlen((string) $x) < 18)->map(fn ($x) => (int) $x);
        $materiales = Material::where('empresa_id', $p->empresa_id)->whereIn('id', $ids)
            ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $antes))->with('unidadMedida')->get()->keyBy('id');
        $r = PartesEquipos::filas($items, 'items', $errores, function (array $f, string $campo) use ($materiales, &$errores) {
            $m = is_numeric($f['material_id'] ?? null) ? $materiales->get((int) $f['material_id']) : null;
            $x = [
                'cantidad' => PartesEquipos::numero($f['cantidad'] ?? null, 99999, "$campo.cantidad", $errores),
                'descripcion' => PartesEquipos::texto($f['descripcion'] ?? null, 200, "$campo.descripcion", $errores, true),
                'hora_inicio' => self::hora($f['hora_inicio'] ?? null),
                'hora_final' => self::hora($f['hora_final'] ?? null),
                'lectura' => PartesEquipos::numero($f['lectura'] ?? null, 9999999, "$campo.lectura", $errores),
            ];
            if (! $m) {
                $errores["$campo.material_id"] = 'Elige un material del catálogo.';
            }
            foreach ($x as $c => $v) {
                if ($v === null || ($c === 'cantidad' && $v <= 0)) {
                    $errores["$campo.$c"] ??= 'Falta.';
                }
            }
            if ($x['hora_inicio'] !== null && $x['hora_inicio'] === $x['hora_final']) {
                $errores["$campo.hora_final"] = 'Es igual a la de inicio.';
            }

            return $x + ($m ? [
                'material_id' => $m->id, 'material_codigo' => $m->subcodigo ?: $m->codigo,
                'material' => BuscadorMateriales::descripcionDe($m), 'unidad' => $m->unidadMedida->abreviatura ?: $m->unidadMedida->nombre,
            ] : []);
        }, ['material_id', 'cantidad', 'descripcion', 'hora_inicio', 'hora_final']);
        if ($r === []) {
            $errores['items'] ??= 'Agrega al menos un ítem.';
        }

        return array_map(fn ($x, $i) => ['orden' => $i + 1] + $x, $r, array_keys($r));
    }

    /** «7:05» o «19:05» → «07:05». */
    private static function hora(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($v), $m) ? str_pad($m[1], 2, '0', STR_PAD_LEFT).":$m[2]" : null;
    }

    private static function lanzar(array $errores): void
    {
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }
}
