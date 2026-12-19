<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\CodigosInventario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un código de inventario puesto a mano a UNA unidad recibida con un
 * requerimiento (hoja «2.3 Botón de crear codificación para inventario -
 * digitar»). Esa unidad sale de la fila sin código del stock y entra con su
 * código (su propia fila). Se corrige o se quita mientras no haya salido
 * del almacén. Solo se codifican cantidades enteras.
 */
class CodificacionAlmacen extends Model
{
    use PerteneceAEmpresa;

    public const VIGENTE = 'vigente';

    public const QUITADO = 'quitado';

    protected $table = 'codificaciones_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['quitado_en' => 'datetime'];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    /** Clave de un material: del catálogo o escrito a mano (descripción) + unidad + área. */
    public static function clave(?int $materialId, ?string $descripcion, int $unidadId, ?int $areaId): string
    {
        return implode('|', [$materialId ?: '', $materialId ? '' : mb_strtoupper(trim((string) $descripcion)), $unidadId, $areaId ?: '']);
    }

    /**
     * Lo recibido con el requerimiento en el almacén, por material: cuánto
     * llegó, cuántas unidades ya tienen código y cuántas se pueden codificar
     * todavía (lo que queda sin código en el stock, en unidades enteras).
     *
     * @return Collection<int, array{clave: string, material_id: ?int, descripcion: string, unidad_medida_id: int, area_id: ?int, recibido: float, codificados: int, por_codificar: int, decimales: bool, guias: ?string}>
     */
    public static function pendientes(Almacen $almacen, int $requerimientoId): Collection
    {
        $recibidos = DB::table('movimientos_almacen')
            ->where('almacen_id', $almacen->id)->where('requerimiento_id', $requerimientoId)
            ->whereIn('origen', [MovimientoAlmacen::ORIGEN_RECEPCION, MovimientoAlmacen::ORIGEN_REINGRESO])->where('tipo', MovimientoAlmacen::ENTRADA)
            ->selectRaw("material_id, MIN(descripcion) AS descripcion, unidad_medida_id, area_id, SUM(cantidad) AS recibido, string_agg(DISTINCT guia, ', ') AS guias")
            ->groupByRaw('material_id, CASE WHEN material_id IS NULL THEN descripcion END, unidad_medida_id, area_id')
            ->orderBy('descripcion')->get();
        $codificados = self::where('almacen_id', $almacen->id)->where('requerimiento_id', $requerimientoId)->where('estado', self::VIGENTE)->get()
            ->countBy(fn ($c) => self::clave($c->material_id, $c->descripcion, $c->unidad_medida_id, $c->area_id));
        $libres = MovimientoAlmacen::stockPorUbicacion([$almacen->id])->whereNull('codigo_inventario')
            ->groupBy(fn ($f) => self::clave($f->material_id, $f->descripcion, (int) $f->unidad_medida_id, $f->area_id))
            ->map(fn ($g) => $g->sum(fn ($f) => (float) $f->stock));

        return $recibidos->map(function ($r) use ($codificados, $libres) {
            $clave = self::clave($r->material_id, $r->descripcion, (int) $r->unidad_medida_id, $r->area_id);
            $recibido = round((float) $r->recibido, 3);
            $hechos = (int) ($codificados[$clave] ?? 0);
            $decimales = fmod($recibido, 1.0) != 0.0;

            return [
                'clave' => $clave,
                'material_id' => $r->material_id ? (int) $r->material_id : null,
                'descripcion' => $r->descripcion,
                'unidad_medida_id' => (int) $r->unidad_medida_id,
                'area_id' => $r->area_id ? (int) $r->area_id : null,
                'recibido' => $recibido,
                'codificados' => $hechos,
                'por_codificar' => $decimales ? 0 : max(0, (int) min($recibido - $hechos, floor((float) ($libres[$clave] ?? 0) + 1e-9))),
                'decimales' => $decimales,
                'guias' => $r->guias, // guías con que llegó con este requerimiento
            ];
        })->values();
    }

    /**
     * Codifica unidades del requerimiento: cada item {material_id,
     * descripcion, unidad_medida_id, area_id, codigo} es UNA unidad. Todo o
     * nada; errores con la clave «items.N.codigo».
     *
     * @param  array<int, array{material_id: ?int, descripcion?: ?string, unidad_medida_id: int, area_id: ?int, codigo: ?string}>  $items
     * @return Collection<int, self>
     */
    public static function codificar(Almacen $almacen, int $requerimientoId, array $items, Empleado $quien): Collection
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Escribe al menos un código.']);
        }

        return DB::transaction(function () use ($almacen, $requerimientoId, $items, $quien) {
            Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            $pendientes = self::pendientes($almacen, $requerimientoId)->keyBy('clave');
            $errores = [];
            $vistos = [];
            $porClave = [];
            $items = array_values($items);
            foreach ($items as $n => $it) {
                $codigo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($it['codigo'] ?? ''))));
                $items[$n]['codigo'] = $codigo;
                $clave = self::clave($it['material_id'] ?? null, $it['descripcion'] ?? null, (int) $it['unidad_medida_id'], $it['area_id'] ?? null);
                $items[$n]['clave'] = $clave;
                if ($codigo === '') {
                    $errores["items.$n.codigo"] = 'Escribe el código.';
                } elseif (mb_strlen($codigo) > 50) {
                    $errores["items.$n.codigo"] = 'El código puede tener hasta 50 letras.';
                } elseif (isset($vistos[$codigo])) {
                    $errores["items.$n.codigo"] = "El código $codigo está repetido.";
                } else {
                    $vistos[$codigo] = $n;
                }
                if (! $pendientes->has($clave)) {
                    $errores["items.$n.codigo"] ??= 'Ese material no llegó con este requerimiento.';
                } elseif (($porClave[$clave] = ($porClave[$clave] ?? 0) + 1) > $pendientes[$clave]['por_codificar']) {
                    $quedan = $pendientes[$clave]['por_codificar'];
                    $errores["items.$n.codigo"] ??= $quedan === 0 ? 'Ya no quedan unidades por codificar de este material.' : "Solo quedan $quedan por codificar de este material.";
                }
            }
            foreach (CodigosInventario::usados($almacen->id, array_keys($vistos)) as $usado) {
                $errores["items.{$vistos[$usado]}.codigo"] ??= "El código $usado ya existe en el almacén.";
            }
            if ($errores) {
                ksort($errores, SORT_NATURAL);
                throw ValidationException::withMessages($errores);
            }

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $hechos = collect();
            foreach ($items as $it) {
                $p = $pendientes[$it['clave']];
                // La unidad sale de la fila sin código con más stock.
                $fila = MovimientoAlmacen::stockPorUbicacion([$almacen->id])->whereNull('codigo_inventario')
                    ->filter(fn ($f) => self::clave($f->material_id, $f->descripcion, (int) $f->unidad_medida_id, $f->area_id) === $it['clave'] && (float) $f->stock >= 1 - 1e-9)
                    ->sortByDesc(fn ($f) => (float) $f->stock)->first();
                if (! $fila) {
                    throw ValidationException::withMessages(['items' => 'Ya no hay stock sin código de '.$p['descripcion'].'.']);
                }
                $c = new self;
                $c->forceFill([
                    'empresa_id' => $almacen->empresa_id,
                    'almacen_id' => $almacen->id,
                    'requerimiento_id' => $requerimientoId,
                    'area_id' => $p['area_id'],
                    'material_id' => $p['material_id'],
                    'descripcion' => $fila->descripcion,
                    'unidad_medida_id' => $p['unidad_medida_id'],
                    'codigo_inventario' => $it['codigo'],
                    'ubicacion' => $fila->ubicacion,
                    'empleado_id' => $quien->id,
                    'empleado_nombre' => mb_strtoupper($quien->nombre_completo),
                    'estado' => self::VIGENTE,
                ])->save();
                $c->mover(null, $it['codigo'], $fila->ubicacion, $p['guias'], $hoy, $quien);
                $hechos->push($c);
            }

            return $hechos;
        });
    }

    /** Corrige el código (mientras no haya salido del almacén). */
    public function corregir(?string $nuevo, Empleado $quien): void
    {
        $nuevo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $nuevo)));
        DB::transaction(function () use ($nuevo) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($this->almacen_id);
            $this->refresh();
            $this->revisarVigente();
            if ($nuevo === '') {
                throw ValidationException::withMessages(['codigo' => 'Escribe el código.']);
            }
            if (mb_strlen($nuevo) > 50) {
                throw ValidationException::withMessages(['codigo' => 'El código puede tener hasta 50 letras.']);
            }
            if ($nuevo === $this->codigo_inventario) {
                throw ValidationException::withMessages(['codigo' => 'Es el mismo código.']);
            }
            if (CodigosInventario::usados($this->almacen_id, [$nuevo], $this->id)) {
                throw ValidationException::withMessages(['codigo' => "El código $nuevo ya existe en el almacén."]);
            }
            $anterior = $this->codigo_inventario;
            DB::table('movimientos_almacen')->where('almacen_id', $this->almacen_id)->where('codigo_inventario', $anterior)->update(['codigo_inventario' => $nuevo]);
            DB::table('cambios_ubicacion_almacen')->where('almacen_id', $this->almacen_id)->where('codigo_inventario', $anterior)->update(['codigo_inventario' => $nuevo]);
            $this->forceFill(['codigo_inventario' => $nuevo])->save();
        });
    }

    /** Quita el código: la unidad vuelve a la fila sin código, en la ubicación donde está ahora. */
    public function quitar(Empleado $quien): void
    {
        DB::transaction(function () use ($quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            $this->revisarVigente();
            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $filas = MovimientoAlmacen::stockPorUbicacion([$this->almacen_id])->where('codigo_inventario', $this->codigo_inventario);
            foreach ($filas as $f) {
                $this->mover($this->codigo_inventario, null, $f->ubicacion, $f->guias, $hoy, $quien, (float) $f->stock);
            }
            $this->forceFill([
                'estado' => self::QUITADO,
                'quitado_en' => now(),
                'quitado_por' => mb_strtoupper($quien->nombre_completo),
            ])->save();
        });
    }

    /** ¿Salió del almacén? (cualquier salida que no sea de codificación ni cambio de ubicación). */
    public function salio(): bool
    {
        return DB::table('movimientos_almacen')->where('almacen_id', $this->almacen_id)->where('codigo_inventario', $this->codigo_inventario)
            ->where('tipo', MovimientoAlmacen::SALIDA)->whereNotIn('origen', [MovimientoAlmacen::ORIGEN_CODIFICACION, MovimientoAlmacen::ORIGEN_UBICACION])->exists();
    }

    private function revisarVigente(): void
    {
        if ($this->estado !== self::VIGENTE) {
            throw ValidationException::withMessages(['codigo' => 'Este código ya se quitó.']);
        }
        if ($this->salio()) {
            throw ValidationException::withMessages(['codigo' => 'Este material ya salió del almacén: no se puede cambiar su código.']);
        }
    }

    /** Pasa la unidad (o $cantidad) de la fila con código $de a la fila con código $a, en la misma ubicación. */
    private function mover(?string $de, ?string $a, ?string $ubicacion, ?string $guias, string $fecha, Empleado $quien, float $cantidad = 1): void
    {
        foreach ([[MovimientoAlmacen::SALIDA, $de], [MovimientoAlmacen::ENTRADA, $a]] as [$tipo, $codigo]) {
            $m = new MovimientoAlmacen;
            $m->forceFill([
                'empresa_id' => $this->empresa_id,
                'almacen_id' => $this->almacen_id,
                'tipo' => $tipo,
                'origen' => MovimientoAlmacen::ORIGEN_CODIFICACION,
                'codificacion_id' => $this->id,
                'requerimiento_id' => $this->requerimiento_id,
                'material_id' => $this->material_id,
                'descripcion' => $this->descripcion,
                'unidad_medida_id' => $this->unidad_medida_id,
                'area_id' => $this->area_id,
                'codigo_inventario' => $codigo,
                'cantidad' => $cantidad,
                'fecha' => $fecha,
                'ubicacion' => $ubicacion,
                // La entrada lleva las guías con que llegó el material.
                'guia' => $tipo === MovimientoAlmacen::ENTRADA ? (mb_substr((string) $guias, 0, 200) ?: null) : null,
                'empleado_id' => $quien->id,
            ])->save();
        }
    }
}
