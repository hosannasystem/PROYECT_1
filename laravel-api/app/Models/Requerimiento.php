<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\PedidoPorGasto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Requerimiento de un área corporativa (proyecto_id null) o de proyecto.
 * Número: correlativo por área y año - código del área - año
 * (ej. 0001-0007-2026). Estados: pendiente (de aprobación) → aprobado
 * (pendiente por enviar a proveedor) → enviado → observado → parcial
 * (atendido parcialmente) → atendido;
 * además rechazado y anulado. Desde «aprobado» el estado lo calcula
 * SeguimientoRequerimiento según los productos enviados a proveedores.
 */
class Requerimiento extends Model
{
    use PerteneceAEmpresa;

    /** Zona horaria del negocio: la fecha del requerimiento es la de Perú (la app guarda en UTC). */
    public const ZONA = 'America/Lima';

    public const PENDIENTE = 'pendiente';

    public const APROBADO = 'aprobado';

    public const ENVIADO = 'enviado';

    public const OBSERVADO = 'observado';

    /** Algunos proveedores dieron OK y otros todavía no. */
    public const PARCIAL = 'parcial';

    public const ATENDIDO = 'atendido';

    public const RECHAZADO = 'rechazado';

    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::PENDIENTE => 'Pendiente de aprobación',
        self::APROBADO => 'Aprobado',
        self::ENVIADO => 'Enviado a proveedor',
        self::OBSERVADO => 'Observado por proveedor',
        self::PARCIAL => 'Atendido parcialmente',
        self::ATENDIDO => 'Atendido',
        self::RECHAZADO => 'Rechazado',
        self::ANULADO => 'Anulado',
    ];

    /** Estados en los que el seguimiento depende de los envíos a proveedores. */
    public const ESTADOS_LOGISTICA = [self::APROBADO, self::ENVIADO, self::OBSERVADO, self::PARCIAL, self::ATENDIDO];

    /**
     * Seguimiento, como lo muestran las hojas del usuario. «Solicitado» =
     * nadie lo aprobó aún; «por aprobar» = ya aprobó un nivel y falta otro.
     */
    public const SEGUIMIENTO = [
        'solicitado' => 'Solicitado por área',
        'por_aprobar' => 'Pendiente por aprobar de área',
        'por_enviar' => 'Pendiente por enviar a proveedor',
        'enviado' => 'Enviado a proveedor',
        'observado' => 'Observado por proveedor',
        'parcial' => 'Atendido parcialmente',
        'atendido' => 'Atendido',
        'almacen' => 'Ingresado a almacén',
        'rechazado' => 'Rechazado',
        'anulado' => 'Anulado',
    ];

    /** Seguimiento «ALMACÉN» (Bloque F): se calcula, no se guarda. */
    public const EN_ALMACEN = 'almacen';

    public const CLASE_MATERIAL = 'material';

    public const CLASE_SERVICIO = 'servicio';

    /** Todo lo fija el sistema al crear. */
    protected $fillable = [];

    protected $appends = ['numero', 'seguimiento', 'seguimiento_texto'];

    protected function casts(): array
    {
        return [
            'area_id' => 'integer',
            'proyecto_id' => 'integer',
            'tipo_requerimiento_id' => 'integer',
            'empleado_id' => 'integer',
            'user_id' => 'integer',
            'correlativo' => 'integer',
            'codigo_area' => 'integer',
            'anio' => 'integer',
            'nivel_actual' => 'integer',
            'fecha' => 'date:Y-m-d',
            'anulado_en' => 'datetime',
            'aprobado_en' => 'datetime',
            'enviado_en' => 'datetime',
            'atendido_en' => 'datetime',
            'atendido_por' => 'integer',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function tipoRequerimiento(): BelongsTo
    {
        return $this->belongsTo(TipoRequerimiento::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /** Quién de Logística lo marcó «Atendido» a mano (solo requerimientos antiguos). */
    public function gestorAtendido(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'atendido_por');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RequerimientoItem::class)->orderBy('item');
    }

    public function aprobaciones(): HasMany
    {
        return $this->hasMany(RequerimientoAprobacion::class)->orderBy('nivel');
    }

    public function envios(): HasMany
    {
        return $this->hasMany(RequerimientoEnvio::class)->orderBy('enviado_en')->orderBy('id');
    }

    /** Cambios de «cuándo se genera la orden», el último primero. */
    public function ordenCambios(): HasMany
    {
        return $this->hasMany(RequerimientoOrdenCambio::class)->orderByDesc('id');
    }

    /**
     * Por qué ya no se puede cambiar cuándo se genera la orden (null = sí se
     * puede): solo materiales aprobados, sin orden ni envío a almacén.
     */
    public function bloqueoOrdenMomento(): ?string
    {
        return match (true) {
            $this->clase !== self::CLASE_MATERIAL => 'Los servicios siempre generan la orden antes: no pasan por almacén.',
            ! in_array($this->estado, self::ESTADOS_LOGISTICA, true) => 'Solo se cambia en un requerimiento aprobado.',
            Orden::where('requerimiento_id', $this->id)->where('estado', '<>', Orden::ANULADA)->exists() => 'Ya no se puede cambiar: el requerimiento tiene una orden.',
            EnvioAlmacen::where('requerimiento_id', $this->id)->where('estado', '<>', EnvioAlmacen::ANULADO)->exists() => 'Ya no se puede cambiar: el requerimiento tiene un envío a almacén.',
            default => null,
        };
    }

    public function comentarios(): HasMany
    {
        return $this->hasMany(RequerimientoComentario::class)->orderBy('created_at')->orderBy('id');
    }

    /** Clave de SEGUIMIENTO (solicitado, por_aprobar, por_enviar...). */
    public function getSeguimientoAttribute(): string
    {
        return match ($this->estado) {
            self::PENDIENTE => ((int) $this->nivel_actual) > 1 ? 'por_aprobar' : 'solicitado',
            self::APROBADO => 'por_enviar',
            self::ATENDIDO => $this->enAlmacen() ? self::EN_ALMACEN : self::ATENDIDO,
            default => $this->estado,
        };
    }

    /**
     * «ALMACÉN»: atendido y con TODOS sus productos ingresados conformes al
     * almacén (lo conforme suma al menos lo pedido y no queda nada por
     * enviar, en ruta ni observado). Usa la columna en_almacen si la trajo
     * el scope conAlmacen(); si no, la consulta.
     */
    private ?bool $enAlmacenCache = null;

    public function enAlmacen(): bool
    {
        if ($this->estado !== self::ATENDIDO || ! $this->exists) {
            return false;
        }
        if (array_key_exists('en_almacen', $this->attributes)) {
            return (bool) $this->attributes['en_almacen'];
        }

        return $this->enAlmacenCache ??= (bool) DB::table('requerimientos')->where('id', $this->id)
            ->selectRaw(self::sqlEnAlmacen().' as v')->value('v');
    }

    /** Agrega en_almacen (true/false) a una consulta de requerimientos. */
    public function scopeConAlmacen(Builder $query): Builder
    {
        if ($query->getQuery()->columns === null) {
            $query->select('requerimientos.*');
        }

        return $query->selectRaw(self::sqlEnAlmacen().' as en_almacen');
    }

    /** Expresión SQL de «en almacén» para la fila de requerimientos actual. */
    public static function sqlEnAlmacen(): string
    {
        return "(requerimientos.estado = '".self::ATENDIDO."'
            AND EXISTS (SELECT 1 FROM requerimiento_items ri WHERE ri.requerimiento_id = requerimientos.id)
            AND NOT EXISTS (SELECT 1 FROM requerimiento_items ri WHERE ri.requerimiento_id = requerimientos.id AND (
                COALESCE((SELECT SUM(ea.cantidad) FROM envio_almacen_items ea WHERE ea.requerimiento_item_id = ri.id AND ea.estado IN ('conforme', 'cerrado')), 0) < ri.cantidad
                OR EXISTS (SELECT 1 FROM envio_almacen_items eb WHERE eb.requerimiento_item_id = ri.id AND eb.estado NOT IN ('conforme', 'cerrado', 'anulado')))))";
    }

    public function getSeguimientoTextoAttribute(): string
    {
        return self::SEGUIMIENTO[$this->seguimiento] ?? $this->estado;
    }

    /**
     * Agrega items_atendidos: productos con OK vigente de su proveedor
     * (con items_count muestra «1 de 2 atendidos»).
     */
    public function scopeConAvance(Builder $query): Builder
    {
        return $query->addSelect(['items_atendidos' => DB::table('requerimiento_item_asignaciones as av')
            ->join('requerimiento_items as iv', 'iv.id', '=', 'av.requerimiento_item_id')
            ->whereColumn('iv.requerimiento_id', 'requerimientos.id')
            ->where('av.estado', RequerimientoItemAsignacion::ATENDIDO)
            ->selectRaw('count(*)'),
        ]);
    }

    /**
     * Seguimiento por proveedor: a quién se envió cada producto y qué
     * respondió. Estado de cada proveedor: atendido (OK a todos sus
     * productos), parcial (OK a algunos), observado o pendiente.
     */
    public function seguimientoProveedores(): array
    {
        $envios = $this->envios()->with([
            'proveedor:id,razon_social,ruc',
            'asignacionesVigentes' => fn ($q) => $q->orderBy('id'),
            'asignacionesVigentes.item:id,item,descripcion',
        ])->get();

        return $envios->filter(fn ($e) => $e->asignacionesVigentes->isNotEmpty())->map(function ($e) {
            $asig = $e->asignacionesVigentes->sortBy(fn ($a) => $a->item?->item)->values();
            $total = $asig->count();
            $atendidos = $asig->where('estado', RequerimientoItemAsignacion::ATENDIDO)->count();
            $observados = $asig->where('estado', RequerimientoItemAsignacion::OBSERVADO);

            [$estado, $texto, $fecha] = match (true) {
                $observados->isNotEmpty() => ['observado', 'Observado', $observados->max('observado_en')],
                $atendidos === $total => ['atendido', 'Atendido', $asig->max('atendido_en')],
                $atendidos > 0 => ['parcial', "Atendido {$atendidos} de {$total}", $asig->max('atendido_en')],
                default => ['pendiente', 'Pendiente', null],
            };

            return [
                'envio_id' => $e->id,
                'proveedor' => $e->proveedor?->razon_social,
                'ruc' => $e->proveedor?->ruc,
                'estado' => $estado,
                'estado_texto' => $texto,
                'atendidos' => $atendidos,
                'total' => $total,
                'fecha' => $fecha,
                'enviado_en' => $e->reenviado_en ?? $e->enviado_en,
                'comentario' => $observados->pluck('comentario')->filter()->unique()->implode(' / ') ?: null,
                'productos' => $asig->map(fn ($a) => [
                    'item' => $a->item?->item,
                    'descripcion' => $a->item?->descripcion,
                    'estado' => $a->estado,
                    'estado_texto' => RequerimientoItemAsignacion::ESTADOS[$a->estado] ?? $a->estado,
                    'reingreso' => $a->reingreso,
                ])->all(),
            ];
        })->values()->all();
    }

    /** Cabecera + detalle + aprobaciones + datos de la empresa, como lo muestra el formato. */
    public function paraFormato(): array
    {
        $this->load([
            'tipoRequerimiento:id,nombre',
            'proyecto:id,codigo,nombre',
            'items.unidadMedida:id,nombre,abreviatura',
            'items.fase:id,nombre,codigo',
            'items.partida:id,item,descripcion,presupuesto_id',
            'items.partida.presupuesto:id,proyecto_id',
            'items.partida.presupuesto.proyecto:id,codigo',
            'items.repartos.partida:id,item,descripcion,presupuesto_id',
            'items.repartos.partida.presupuesto:id,proyecto_id',
            'items.repartos.partida.presupuesto.proyecto:id,codigo',
            'items.gasto:id,item,descripcion,presupuesto_id',
            'items.gasto.presupuesto:id,proyecto_id',
            'items.gasto.presupuesto.proyecto:id,codigo',
            'items.centroAdicional:id,item,descripcion,presupuesto_id',
            'items.centroAdicional.presupuesto:id,proyecto_id',
            'items.centroAdicional.presupuesto.proyecto:id,codigo',
            'items.partidaCorporativa:id,orden,nombre,tipo_personal,grupo_id,presupuesto_corporativo_id',
            'items.partidaCorporativa.grupo:id,orden,nombre',
            'items.partidaCorporativa.presupuesto:id,codigo,nombre,estado',
            'aprobaciones.area:id,nombre',
            'empresa:id,razon_social,ruc,direccion,correo,telefono',
            'gestorAtendido:id,nombre_completo',
        ]);

        return $this->toArray() + [
            'estado_texto' => self::ESTADOS[$this->estado] ?? $this->estado,
        ];
    }

    public function esCorporativo(): bool
    {
        return $this->proyecto_id === null;
    }

    /** «0001-0007-2026»: correlativo - código del área - año. */
    public function getNumeroAttribute(): ?string
    {
        if ($this->correlativo === null) {
            return null;
        }

        return str_pad((string) $this->correlativo, 4, '0', STR_PAD_LEFT)
            .'-'.Area::formatoCodigo((int) $this->codigo_area)
            .'-'.$this->anio;
    }

    /**
     * Siguiente correlativo del área en el año. Llamarlo dentro de una
     * transacción: bloquea la fila del área para que dos requerimientos
     * creados a la vez no tomen el mismo número.
     */
    public static function siguienteCorrelativo(int $areaId, int $anio): int
    {
        $area = Area::whereKey($areaId)->lockForUpdate()->firstOrFail();

        return ((int) static::where('empresa_id', $area->empresa_id)->where('area_id', $areaId)
            ->where('anio', $anio)->max('correlativo')) + 1;
    }

    /** material | servicio según la clase del tipo. Los restringidos (alimentación, hospedaje) se escriben a mano y solo los piden el administrador corporativo y el gerente: para los demás, null. */
    public static function claseDeTipo(TipoRequerimiento $tipo, Empleado $lugar): ?string
    {
        if ($tipo->clase === TipoRequerimiento::RESTRINGIDO) {
            return PedidoPorGasto::eligeObra($lugar) ? self::CLASE_SERVICIO : null;
        }

        return in_array($tipo->clase, [self::CLASE_MATERIAL, self::CLASE_SERVICIO], true) ? $tipo->clase : null;
    }
}
