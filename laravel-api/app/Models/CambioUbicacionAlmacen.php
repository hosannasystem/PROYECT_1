<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Actualizar ubicación de material» (hoja «2.3 Ver stock de materiales»):
 * el responsable del almacén pasa toda la cantidad de una fila del stock,
 * o solo una parte, a otra ubicación (ej. 3 de las 10 PALANAS de R5 a R9).
 * Cada cambio queda como historial (fecha, de → a, cantidad, quién) y
 * mueve el stock con una salida de la ubicación anterior y una entrada en
 * la nueva.
 */
class CambioUbicacionAlmacen extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'cambios_ubicacion_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['cantidad' => 'decimal:3'];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class, 'cambio_ubicacion_id');
    }

    /** Saldo actual de una fila del stock. */
    public static function saldoDe(int $almacenId, array $clave): float
    {
        return (float) MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacenId, $clave)
            ->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s');
    }

    /**
     * Mueve $cantidad de la fila $clave (material, unidad, área, ubicación)
     * a la ubicación $hasta. Errores en español con las claves «hasta» y
     * «cantidad». Se ejecuta con el almacén bloqueado, para que dos cambios
     * a la vez no muevan más de lo que hay.
     *
     * @param  array{material_id: ?int, descripcion?: ?string, unidad_medida_id: int, area_id: ?int, ubicacion: ?string, codigo_inventario?: ?string}  $clave
     */
    public static function mover(Almacen $almacen, array $clave, ?string $hasta, float|string|null $cantidad, Empleado $quien): self
    {
        $hasta = MovimientoAlmacen::normalizarUbicacion($hasta);
        $desde = MovimientoAlmacen::normalizarUbicacion($clave['ubicacion'] ?? null);
        $errores = [];
        if ($hasta === null) {
            $errores['hasta'] = 'Escribe la nueva ubicación.';
        } elseif (mb_strlen($hasta) > 50) {
            $errores['hasta'] = 'La ubicación puede tener hasta 50 letras.';
        } elseif ($hasta === $desde) {
            $errores['hasta'] = 'Es la misma ubicación que tiene ahora.';
        }
        if (! is_numeric($cantidad) || (float) $cantidad <= 0) {
            $errores['cantidad'] = 'Escribe cuánto mueves (mayor que 0).';
        } elseif (round((float) $cantidad, 3) != (float) $cantidad) {
            $errores['cantidad'] = 'La cantidad puede tener hasta 3 decimales.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        $cantidad = (float) $cantidad;

        return DB::transaction(function () use ($almacen, $clave, $hasta, $desde, $cantidad, $quien) {
            Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            $saldo = self::saldoDe($almacen->id, $clave);
            if ($saldo <= 0) {
                throw ValidationException::withMessages(['cantidad' => 'Esa fila ya no tiene stock.']);
            }
            if ($cantidad > $saldo + 1e-9) {
                throw ValidationException::withMessages(['cantidad' => 'Solo hay '.rtrim(rtrim(number_format($saldo, 3, '.', ''), '0'), '.').' en esa ubicación.']);
            }
            // Datos de la fila: descripción y guías con que llegó.
            $fila = MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacen->id, $clave)
                ->selectRaw("MIN(descripcion) AS descripcion, string_agg(DISTINCT guia, ', ') FILTER (WHERE tipo = 'entrada' AND guia IS NOT NULL) AS guias")
                ->first();

            $c = new self;
            $c->forceFill([
                'empresa_id' => $almacen->empresa_id,
                'almacen_id' => $almacen->id,
                'material_id' => $clave['material_id'] ?: null,
                'descripcion' => $fila->descripcion,
                'unidad_medida_id' => $clave['unidad_medida_id'],
                'area_id' => $clave['area_id'] ?: null,
                'codigo_inventario' => empty($clave['codigo_inventario']) ? null : mb_strtoupper(trim($clave['codigo_inventario'])),
                'desde' => $desde,
                'hasta' => $hasta,
                'cantidad' => $cantidad,
                'empleado_id' => $quien->id,
                'empleado_nombre' => mb_strtoupper($quien->nombre_completo),
            ])->save();

            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            foreach ([[MovimientoAlmacen::SALIDA, $desde], [MovimientoAlmacen::ENTRADA, $hasta]] as [$tipo, $ubicacion]) {
                $m = new MovimientoAlmacen;
                $m->forceFill([
                    'empresa_id' => $almacen->empresa_id,
                    'almacen_id' => $almacen->id,
                    'tipo' => $tipo,
                    'origen' => MovimientoAlmacen::ORIGEN_UBICACION,
                    'cambio_ubicacion_id' => $c->id,
                    'material_id' => $c->material_id,
                    'descripcion' => $c->descripcion,
                    'unidad_medida_id' => $c->unidad_medida_id,
                    'area_id' => $c->area_id,
                    'codigo_inventario' => $c->codigo_inventario,
                    'cantidad' => $cantidad,
                    'fecha' => $hoy,
                    'ubicacion' => $ubicacion,
                    // La entrada lleva las guías con que llegó el material.
                    'guia' => $tipo === MovimientoAlmacen::ENTRADA ? mb_substr((string) $fila->guias, 0, 200) ?: null : null,
                    'empleado_id' => $quien->id,
                ])->save();
            }

            return $c;
        });
    }
}
