<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Salida de material de almacén por caso de robo o extravío. La registra el
 * responsable del almacén (de obra o de sede), una fila del stock a la vez,
 * sin aprobación: al dar SALIDA baja el stock. Se puede anular con motivo y
 * el material vuelve a la misma fila. El código de inventario de lo robado
 * no se vuelve a usar en ese almacén.
 */
class SalidaRoboAlmacen extends Model
{
    use PerteneceAEmpresa;

    public const REGISTRADO = 'registrado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::REGISTRADO => 'Registrado',
        self::ANULADO => 'Anulado',
    ];

    public const ROBO = 'robo';

    public const EXTRAVIO = 'extravio';

    public const MOTIVOS = [
        self::ROBO => 'Robo',
        self::EXTRAVIO => 'Extravío',
    ];

    /**
     * La guía de COMPRA de una entrada de movimientos_almacen: lo que llegó
     * prestado o devuelto trae la guía de compra de su origen (no la guía
     * del traslado o de la devolución); lo demás, su propia guía.
     */
    public const SQL_GUIA_COMPRA = "CASE
        WHEN movimientos_almacen.origen = 'traslado' THEN (SELECT s.guias FROM traslado_almacen_salidas s WHERE s.id = movimientos_almacen.traslado_salida_id)
        WHEN movimientos_almacen.origen = 'devolucion' THEN (SELECT d.guias_compra FROM devolucion_almacen_items d WHERE d.id = movimientos_almacen.devolucion_item_id)
        ELSE movimientos_almacen.guia END";

    protected $table = 'salidas_robo_almacen';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected $attributes = ['estado' => self::REGISTRADO];

    protected $appends = ['numero'];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'correlativo' => 'integer',
            'cantidad' => 'decimal:3',
            'fecha_robo' => 'date:Y-m-d',
            'fecha_salida' => 'date:Y-m-d',
            'anulado_en' => 'datetime',
        ];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unidadMedida(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'anulado_por');
    }

    public function prestamos(): HasMany
    {
        return $this->hasMany(SalidaRoboPrestamo::class, 'salida_robo_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class, 'salida_robo_id');
    }

    /** «0001-2026». */
    public function getNumeroAttribute(): ?string
    {
        return $this->correlativo === null ? null
            : str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT).'-'.$this->anio;
    }

    // ───────────────────────── Registro ─────────────────────────

    /**
     * El responsable del almacén registra un material robado o extraviado:
     * la fila del stock (material_id o descripción, unidad_medida_id,
     * area_id, ubicacion, codigo_inventario), cantidad (no más de lo que hay
     * en la fila), estado_material, condicion, motivo (robo | extravio),
     * fecha_robo (no futura), comentario y documento_sustento. La guía de
     * compra y la ref. de requerimiento salen de la fila; la fecha de salida
     * es hoy. Baja el stock. Si la fila tenía material prestado por otro
     * almacén, primero cuenta como robado lo propio y solo lo que pasa de
     * eso como prestado (queda anotado en el préstamo).
     *
     * @param  array{material_id?: ?int, descripcion?: ?string, unidad_medida_id: int, area_id?: ?int, ubicacion?: ?string, codigo_inventario?: ?string, cantidad: float|string, estado_material: ?string, condicion: ?string, motivo: ?string, fecha_robo: ?string, comentario: ?string, documento_sustento: ?string}  $datos
     */
    public static function registrar(Empleado $quien, Almacen $almacen, array $datos): self
    {
        if ($almacen->empresa_id !== $quien->empresa_id) {
            throw ValidationException::withMessages(['almacen' => 'Ese almacén no es de tu empresa.']);
        }
        if ((int) $almacen->responsable_id !== $quien->id) {
            throw ValidationException::withMessages(['almacen' => 'Solo el responsable de ese almacén puede hacerlo.']);
        }
        if ($almacen->estado !== 'activo') {
            throw ValidationException::withMessages(['almacen' => 'El almacén '.$almacen->codigo.' no está activo.']);
        }
        $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();

        $errores = [];
        if (! array_key_exists($datos['estado_material'] ?? '', TrasladoAlmacenSalida::ESTADOS_MATERIAL)) {
            $errores['estado_material'] = 'Elige el estado del material.';
        }
        if (! array_key_exists($datos['condicion'] ?? '', TrasladoAlmacenSalida::CONDICIONES)) {
            $errores['condicion'] = 'Elige la condición del material.';
        }
        if (! array_key_exists($datos['motivo'] ?? '', self::MOTIVOS)) {
            $errores['motivo'] = 'Elige el motivo: ROBO o EXTRAVÍO.';
        }
        $fecha = $datos['fecha_robo'] ?? null;
        $valida = is_string($fecha) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)
            && checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4));
        if (! $valida) {
            $errores['fecha_robo'] = 'Escribe la fecha del robo o extravío.';
        } elseif ($fecha > $hoy) {
            $errores['fecha_robo'] = 'La fecha del robo no puede ser futura.';
        }
        $comentario = DevolucionAlmacen::mayus($datos['comentario'] ?? null);
        if ($comentario === null) {
            $errores['comentario'] = 'Escribe un comentario (ej. SE EXTRAVIÓ DE ALMACÉN).';
        } elseif (mb_strlen($comentario) > 300) {
            $errores['comentario'] = 'El comentario puede tener hasta 300 letras.';
        }
        $documento = DevolucionAlmacen::mayus($datos['documento_sustento'] ?? null);
        if ($documento === null) {
            $errores['documento_sustento'] = 'Escribe el documento sustentatorio (ej. SEGÚN INFORME 002).';
        } elseif (mb_strlen($documento) > 200) {
            $errores['documento_sustento'] = 'El documento sustentatorio puede tener hasta 200 letras.';
        }
        $cant = $datos['cantidad'] ?? null;
        if (! is_numeric($cant) || (float) $cant <= 0 || round((float) $cant, 3) != (float) $cant) {
            $errores['cantidad'] = 'Escribe la cantidad (mayor que 0, hasta 3 decimales).';
        }
        $clave = [
            'material_id' => empty($datos['material_id']) ? null : (int) $datos['material_id'],
            'descripcion' => isset($datos['descripcion']) ? trim(preg_replace('/\s+/u', ' ', (string) $datos['descripcion'])) : null,
            'unidad_medida_id' => (int) ($datos['unidad_medida_id'] ?? 0),
            'area_id' => empty($datos['area_id']) ? null : (int) $datos['area_id'],
            'ubicacion' => MovimientoAlmacen::normalizarUbicacion($datos['ubicacion'] ?? null),
            'codigo_inventario' => ($c = $datos['codigo_inventario'] ?? null) === null || trim($c) === '' ? null : mb_strtoupper(trim($c)),
        ];
        if ($clave['unidad_medida_id'] <= 0 || ($clave['material_id'] === null && ($clave['descripcion'] ?? '') === '')) {
            $errores['fila'] = 'Elige el material del stock.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
        $cant = (float) $cant;

        return DB::transaction(function () use ($quien, $almacen, $datos, $clave, $cant, $fecha, $comentario, $documento, $hoy) {
            Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($almacen->id);
            $saldo = CambioUbicacionAlmacen::saldoDe($almacen->id, $clave);
            if ($saldo <= 0) {
                throw ValidationException::withMessages(['fila' => 'Esa fila del stock ya no tiene ese material.']);
            }
            if ($cant > $saldo + 1e-9) {
                throw ValidationException::withMessages(['cantidad' => 'En esa fila del stock solo hay '.TrasladoAlmacen::texto($saldo).'.']);
            }
            // Datos de la fila: descripción, guías de compra y requerimientos con que llegó.
            $entradas = MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $almacen->id, $clave)->where('tipo', MovimientoAlmacen::ENTRADA);
            $descripcion = (clone $entradas)->orderBy('id')->value('descripcion') ?? $clave['descripcion'];
            $guias = (clone $entradas)->selectRaw(self::SQL_GUIA_COMPRA.' AS g')->pluck('g')
                ->flatMap(fn ($g) => explode(',', (string) $g))->map(fn ($g) => trim($g))->filter()->unique()->sort()->values();
            $reqIds = (clone $entradas)->whereNotNull('requerimiento_id')->distinct()->pluck('requerimiento_id');
            $reqs = Requerimiento::withoutGlobalScopes()->whereIn('id', $reqIds)->orderBy('anio')->orderBy('correlativo')->get()
                ->map(fn ($r) => $r->numero)->filter()->unique()->values();

            $anio = (int) substr($hoy, 0, 4);
            Empresa::whereKey($quien->empresa_id)->lockForUpdate()->firstOrFail();
            $s = new self;
            $s->forceFill([
                'empresa_id' => $quien->empresa_id,
                'anio' => $anio,
                'correlativo' => ((int) self::withoutGlobalScopes()->where('empresa_id', $quien->empresa_id)->where('anio', $anio)->max('correlativo')) + 1,
                'almacen_id' => $almacen->id,
                'empleado_id' => $quien->id,
                'empleado_nombre' => mb_strtoupper(trim($quien->nombre_completo)),
                'material_id' => $clave['material_id'],
                'descripcion' => $descripcion,
                'unidad_medida_id' => $clave['unidad_medida_id'],
                'area_id' => $clave['area_id'],
                'ubicacion' => $clave['ubicacion'],
                'codigo_inventario' => $clave['codigo_inventario'],
                'cantidad' => $cant,
                'estado_material' => $datos['estado_material'],
                'condicion' => $datos['condicion'],
                'guias_compra' => $guias->isEmpty() ? null : mb_substr($guias->implode(', '), 0, 300),
                'requerimientos' => $reqs->isEmpty() ? null : mb_substr($reqs->implode(', '), 0, 300),
                'motivo' => $datos['motivo'],
                'fecha_robo' => $fecha,
                'comentario' => $comentario,
                'documento_sustento' => $documento,
                'fecha_salida' => $hoy,
            ])->save();

            $s->anotarPrestamos();
            $s->movimiento(MovimientoAlmacen::SALIDA, $hoy, $quien, null);

            return $s->load('prestamos');
        });
    }

    // ───────────────────────── Anulación ─────────────────────────

    /** El responsable del almacén anula con motivo: el material vuelve a la misma fila del stock. */
    public function anular(Empleado $quien, ?string $motivo): void
    {
        DB::transaction(function () use ($quien, $motivo) {
            $fresco = self::withoutGlobalScopes()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            $this->setRawAttributes($fresco->getAttributes(), true);
            if ($this->estado !== self::REGISTRADO) {
                throw ValidationException::withMessages(['estado' => 'Esta salida ya está anulada.']);
            }
            if ((int) Almacen::whereKey($this->almacen_id)->value('responsable_id') !== $quien->id) {
                throw ValidationException::withMessages(['almacen' => 'Solo el responsable de ese almacén puede hacerlo.']);
            }
            $motivo = DevolucionAlmacen::mayus($motivo);
            if ($motivo === null || mb_strlen($motivo) > 300) {
                throw ValidationException::withMessages(['motivo_anulacion' => 'Escribe el motivo de la anulación (hasta 300 letras).']);
            }
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            InventarioFinal::exigirMovible($this->almacen_id);
            if ($this->codigo_inventario !== null && $this->codigoEnOtroMaterial()) {
                throw ValidationException::withMessages(['estado' => 'El código de inventario '.$this->codigo_inventario.' ya se usa otra vez en este almacén: no se puede anular.']);
            }
            $hoy = now()->setTimezone(Requerimiento::ZONA)->toDateString();
            $this->movimiento(MovimientoAlmacen::ENTRADA, $hoy, $quien, $this->estado_material);
            $this->forceFill([
                'estado' => self::ANULADO,
                'motivo_anulacion' => $motivo,
                'anulado_en' => now(),
                'anulado_por' => $quien->id,
            ])->save();
        });
    }

    // ───────────────────────── Códigos de inventario ─────────────────────────

    /**
     * De estos códigos, los de material robado o extraviado (sin anular) en
     * el almacén: no se vuelven a usar.
     *
     * @param  array<int, string>  $codigos
     * @return array<int, string>
     */
    public static function codigosRobados(int $almacenId, array $codigos): array
    {
        if ($codigos === []) {
            return [];
        }

        return self::withoutGlobalScopes()->where('almacen_id', $almacenId)->where('estado', self::REGISTRADO)
            ->whereIn('codigo_inventario', $codigos)->distinct()->pluck('codigo_inventario')->all();
    }

    /** ¿Hay stock con ese código en el almacén? */
    public static function codigoConSaldo(int $almacenId, string $codigo): bool
    {
        return (float) DB::table('movimientos_almacen')->where('almacen_id', $almacenId)->where('codigo_inventario', $codigo)
            ->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s') > 0;
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /**
     * Si la fila (o el mismo material con el mismo área y código en otra
     * ubicación) tenía material prestado por otro almacén que falta
     * devolver: lo robado cuenta primero como propio y lo que pasa de eso,
     * como prestado (por orden de llegada). Se llama antes de la salida.
     */
    private function anotarPrestamos(): void
    {
        $mismo = fn ($p) => (int) $p->unidad_medida_id === (int) $this->unidad_medida_id
            && ($this->material_id ? (int) $p->material_id === (int) $this->material_id : ($p->material_id === null && $p->descripcion === $this->descripcion))
            && ($p->fila_area_id === null ? null : (int) $p->fila_area_id) === $this->area_id
            && (($p->fila_codigo === null || trim($p->fila_codigo) === '') ? null : mb_strtoupper(trim($p->fila_codigo))) === $this->codigo_inventario;
        $prestamos = DevolucionAlmacen::prestamos($this->almacen_id)->filter($mismo)->values();
        if ($prestamos->isEmpty()) {
            return;
        }
        // Todo lo que hay de ese material (cualquier ubicación) menos lo prestado = lo propio.
        $total = $this->totalEnAlmacen();
        $propio = max(0, $total - (float) $prestamos->sum('pendiente'));
        $resto = max(0, (float) $this->cantidad - $propio);
        foreach ($prestamos as $p) {
            if ($resto <= 1e-9) {
                break;
            }
            $parte = round(min($resto, (float) $p->pendiente), 3);
            if ($parte <= 0) {
                continue;
            }
            $r = new SalidaRoboPrestamo;
            $r->forceFill([
                'salida_robo_id' => $this->id,
                'traslado_salida_id' => $p->traslado_salida_id,
                'traslado_almacen_item_id' => $p->traslado_almacen_item_id,
                'cantidad' => $parte,
            ])->save();
            $resto -= $parte;
        }
    }

    /** Saldo del mismo material, área y código en el almacén, en cualquier ubicación. */
    private function totalEnAlmacen(): float
    {
        $q = DB::table('movimientos_almacen')->where('almacen_id', $this->almacen_id)->where('unidad_medida_id', $this->unidad_medida_id);
        $this->material_id ? $q->where('material_id', $this->material_id) : $q->whereNull('material_id')->where('descripcion', $this->descripcion);
        $this->area_id ? $q->where('area_id', $this->area_id) : $q->whereNull('area_id');
        $this->codigo_inventario ? $q->where('codigo_inventario', $this->codigo_inventario) : $q->whereNull('codigo_inventario');

        return (float) $q->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s');
    }

    /** ¿Otro material (no esta misma fila) tiene stock con este código en el almacén? */
    private function codigoEnOtroMaterial(): bool
    {
        $q = DB::table('movimientos_almacen')->where('almacen_id', $this->almacen_id)->where('codigo_inventario', $this->codigo_inventario)
            ->where(function ($o) {
                $o->where('unidad_medida_id', '<>', $this->unidad_medida_id);
                $this->material_id
                    ? $o->orWhereNull('material_id')->orWhere('material_id', '<>', $this->material_id)
                    : $o->orWhereNotNull('material_id')->orWhere('descripcion', '<>', $this->descripcion);
                $this->area_id
                    ? $o->orWhereNull('area_id')->orWhere('area_id', '<>', $this->area_id)
                    : $o->orWhereNotNull('area_id');
            });

        return (float) $q->selectRaw(MovimientoAlmacen::SQL_SALDO.' AS s')->value('s') > 0;
    }

    private function movimiento(string $tipo, string $fecha, Empleado $quien, ?string $estado): void
    {
        $m = new MovimientoAlmacen;
        $m->forceFill([
            'empresa_id' => $this->empresa_id,
            'almacen_id' => $this->almacen_id,
            'tipo' => $tipo,
            'origen' => MovimientoAlmacen::ORIGEN_ROBO,
            'salida_robo_id' => $this->id,
            'material_id' => $this->material_id,
            'descripcion' => $this->descripcion,
            'unidad_medida_id' => $this->unidad_medida_id,
            'cantidad' => (float) $this->cantidad,
            'fecha' => $fecha,
            'estado_material' => $estado,
            'ubicacion' => $this->ubicacion,
            'area_id' => $this->area_id,
            'codigo_inventario' => $this->codigo_inventario,
            'empleado_id' => $quien->id,
        ])->save();
    }
}
