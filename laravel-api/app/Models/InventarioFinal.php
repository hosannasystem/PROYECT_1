<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AlcanceStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inventario final de un almacén de obra (Almacén, paso 7; hoja «Inventario
 * final»). Decisiones del usuario (2026-12-19):
 * - solo almacenes de obra; las cantidades salen del stock actual, una fila
 *   por material + área + ubicación (+ código de inventario);
 * - el responsable del almacén lo elabora y escribe o corrige el estado y la
 *   condición de cada fila;
 * - tipo FINAL: lo revisa el residente de obra (el gerente si el proyecto no
 *   tiene residente) y lo recibe el administrador corporativo; al recibirse,
 *   el almacén se cierra;
 * - tipo TRANSFERENCIA: igual, pero también lo recibe el nuevo almacenero, y
 *   al recibirse el almacén pasa a su cargo (con el motivo en el historial);
 * - cualquiera de ellos puede devolverlo con una observación;
 * - mientras está enviado (en revisión) el almacén no permite movimientos.
 *
 * Estados: borrador → enviado → revisado → recibido; enviado/revisado →
 * observado (devuelto) → enviado…; borrador/observado → anulado.
 */
class InventarioFinal extends Model
{
    use PerteneceAEmpresa;

    public const FINAL = 'final';

    public const TRANSFERENCIA = 'transferencia';

    public const TIPOS = [self::FINAL => 'FINAL', self::TRANSFERENCIA => 'TRANSFERENCIA'];

    public const BORRADOR = 'borrador';

    public const OBSERVADO = 'observado';

    public const ENVIADO = 'enviado';

    public const REVISADO = 'revisado';

    public const RECIBIDO = 'recibido';

    public const ANULADO = 'anulado';

    public const ESTADOS_TEXTO = [
        self::BORRADOR => 'EN ELABORACIÓN',
        self::OBSERVADO => 'DEVUELTO CON OBSERVACIÓN',
        self::ENVIADO => 'POR REVISAR',
        self::REVISADO => 'POR RECIBIR',
        self::RECIBIDO => 'RECIBIDO',
        self::ANULADO => 'ANULADO',
    ];

    /** Se pueden editar. */
    public const EDITABLES = [self::BORRADOR, self::OBSERVADO];

    /** Bloquean los movimientos del almacén. */
    public const EN_REVISION = [self::ENVIADO, self::REVISADO];

    public const ABIERTOS = [self::BORRADOR, self::OBSERVADO, self::ENVIADO, self::REVISADO];

    public const AREA_ADMIN_CORPORATIVO = 'Administrador corporativo';

    protected $table = 'inventarios_finales';

    /** Todo lo fija el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'enviado_en' => 'datetime',
            'revisado_en' => 'datetime',
            'recibido_adm_en' => 'datetime',
            'recibido_nuevo_en' => 'datetime',
            'recibido_en' => 'datetime',
            'observado_en' => 'datetime',
            'anulado_en' => 'datetime',
        ];
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'responsable_id');
    }

    public function nuevoResponsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'nuevo_responsable_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventarioFinalItem::class)->orderBy('item');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(InventarioFinalEvento::class)->orderBy('id');
    }

    // ───────────────────────── Bloqueo del almacén ─────────────────────────

    /** ¿El almacén tiene un inventario final en revisión (no se puede mover material)? */
    public static function bloquea(int $almacenId): bool
    {
        return self::withoutGlobalScopes()->where('almacen_id', $almacenId)->whereIn('estado', self::EN_REVISION)->exists();
    }

    /** Error si el almacén tiene un inventario final en revisión. */
    public static function exigirMovible(int $almacenId): void
    {
        if (self::bloquea($almacenId)) {
            throw ValidationException::withMessages(['almacen' => 'El almacén tiene un inventario final en revisión: no se puede mover material hasta que se reciba o se devuelva.']);
        }
    }

    // ───────────────────────────── Firmas ─────────────────────────────

    /** Nombre y cargo de quien firma: el empleado con su área; el gerente como GERENTE GENERAL. */
    public static function firmaDe(Empleado|User $quien): array
    {
        if ($quien instanceof User) {
            return ['nombre' => mb_strtoupper(trim((string) $quien->name)), 'cargo' => mb_strtoupper(Area::GERENTE_GENERAL), 'empleado_id' => null, 'user_id' => $quien->id];
        }
        $quien->loadMissing('area:id,nombre');

        return ['nombre' => mb_strtoupper(trim($quien->nombre_completo)), 'cargo' => mb_strtoupper((string) $quien->area?->nombre), 'empleado_id' => $quien->id, 'user_id' => null];
    }

    /** Residentes de obra activos del proyecto. */
    public static function residentes(int $empresaId, ?int $proyectoId)
    {
        return Empleado::where('empresa_id', $empresaId)->where('proyecto_id', $proyectoId)->where('activo', true)
            ->whereHas('area', fn ($q) => $q->where('nombre', AlcanceStock::AREA_RESIDENTE))->get();
    }

    /** ¿Puede marcar «Revisado»? El residente de obra del proyecto; el gerente solo si el proyecto no tiene residente. */
    public function puedeRevisar(Empleado|User $quien): bool
    {
        $almacen = $this->almacen;
        if ($quien->empresa_id !== $this->empresa_id) {
            return false;
        }
        $residentes = self::residentes($this->empresa_id, $almacen->proyecto_id);
        if ($quien instanceof User) {
            return $residentes->isEmpty() && $quien->hasRole(User::ROL_GERENTE);
        }

        return $residentes->contains('id', $quien->id);
    }

    /** ¿Puede recibir como administrador corporativo? */
    public function puedeRecibirComoAdministrador(Empleado|User $quien): bool
    {
        if (! $quien instanceof Empleado || $quien->empresa_id !== $this->empresa_id || ! $quien->activo || $quien->proyecto_id !== null) {
            return false;
        }
        $quien->loadMissing('area:id,nombre');

        return $quien->area?->nombre === self::AREA_ADMIN_CORPORATIVO;
    }

    /** ¿Puede recibir como nuevo almacenero (solo transferencia)? */
    public function puedeRecibirComoNuevo(Empleado|User $quien): bool
    {
        return $this->tipo === self::TRANSFERENCIA && $quien instanceof Empleado && $quien->activo && $quien->id === $this->nuevo_responsable_id;
    }

    // ───────────────────────────── Elaborar ─────────────────────────────

    /**
     * Crea el inventario (borrador) del almacén con su stock actual. Lo hace
     * el responsable del almacén.
     */
    public static function crear(Almacen $almacen, string $tipo, ?string $motivo, ?int $nuevoResponsableId, Empleado $quien): self
    {
        $motivo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $motivo)));
        $errores = [];
        if (! array_key_exists($tipo, self::TIPOS)) {
            $errores['tipo'] = 'Elige el tipo de inventario: FINAL o TRANSFERENCIA.';
        }
        if ($motivo === '') {
            $errores['motivo'] = 'Escribe el motivo (por ejemplo, TÉRMINO DE PROYECTO o RENUNCIA).';
        } elseif (mb_strlen($motivo) > 200) {
            $errores['motivo'] = 'El motivo puede tener hasta 200 letras.';
        }
        $nuevo = null;
        if ($tipo === self::TRANSFERENCIA) {
            $nuevo = $nuevoResponsableId ? Empleado::with('area:id,nombre,modulos')->where('empresa_id', $almacen->empresa_id)->find($nuevoResponsableId) : null;
            if (! $nuevoResponsableId) {
                $errores['nuevo_responsable_id'] = 'Elige al nuevo almacenero.';
            } elseif ($nuevoResponsableId === $quien->id) {
                $errores['nuevo_responsable_id'] = 'El nuevo almacenero debe ser otra persona.';
            } elseif ($m = Almacen::motivoResponsableInvalido($nuevo, $almacen->tipo, $almacen->proyecto_id)) {
                $errores['nuevo_responsable_id'] = $m;
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return DB::transaction(function () use ($almacen, $tipo, $motivo, $nuevo, $quien) {
            $a = Almacen::whereKey($almacen->id)->lockForUpdate()->first();
            if ($a->tipo !== 'proyecto') {
                throw ValidationException::withMessages(['almacen' => 'El inventario final es solo para almacenes de obra.']);
            }
            if ($a->estado === 'cerrado') {
                throw ValidationException::withMessages(['almacen' => 'El almacén ya está cerrado.']);
            }
            if ($a->responsable_id !== $quien->id) {
                throw ValidationException::withMessages(['almacen' => 'Solo el responsable del almacén elabora el inventario final.']);
            }
            if (self::where('almacen_id', $a->id)->whereIn('estado', self::ABIERTOS)->exists()) {
                throw ValidationException::withMessages(['almacen' => 'El almacén ya tiene un inventario final en curso.']);
            }
            $firma = self::firmaDe($quien);
            $inv = new self;
            $inv->forceFill([
                'empresa_id' => $a->empresa_id,
                'almacen_id' => $a->id,
                'numero' => (int) self::where('almacen_id', $a->id)->max('numero') + 1,
                'tipo' => $tipo,
                'estado' => self::BORRADOR,
                'motivo' => $motivo,
                'responsable_id' => $quien->id,
                'responsable_nombre' => $firma['nombre'],
                'responsable_cargo' => $firma['cargo'],
                'nuevo_responsable_id' => $nuevo?->id,
                'nuevo_responsable_nombre' => $nuevo ? mb_strtoupper(trim($nuevo->nombre_completo)) : null,
            ])->save();
            $inv->armarDesdeStock();

            return $inv;
        });
    }

    /** Clave de una fila del stock o del inventario (para comparar y conservar lo escrito). */
    private static function clave(object|array $f): string
    {
        $f = (object) $f;

        return implode('|', [
            $f->material_id ?? '',
            empty($f->material_id) ? $f->descripcion : '',
            $f->unidad_medida_id,
            $f->area_id ?? '',
            $f->ubicacion ?? '',
            $f->codigo_inventario ?? '',
        ]);
    }

    /**
     * (Re)arma las filas con el stock actual del almacén. Conserva el estado
     * y la condición ya escritos de las filas que siguen; a las nuevas les
     * propone los del inventario inicial o los del ingreso.
     */
    public function armarDesdeStock(): void
    {
        $previos = $this->items()->get()->keyBy(fn ($i) => self::clave($i));
        $stock = MovimientoAlmacen::stockPorUbicacion([$this->almacen_id]);
        $codigos = Material::withoutGlobalScopes()->whereIn('id', $stock->pluck('material_id')->filter()->unique())->pluck('codigo', 'id');
        $areas = Area::withoutGlobalScopes()->whereIn('id', $stock->pluck('area_id')->filter()->unique())->pluck('nombre', 'id');

        $this->items()->delete();
        foreach ($stock->values() as $n => $f) {
            $previo = $previos->get(self::clave($f));
            [$estado, $condicion] = $previo ? [$previo->estado_material, $previo->condicion] : $this->sugerencia($f);
            $guias = collect(explode(', ', (string) $f->guias))->map(fn ($g) => trim($g))->filter()->unique()->implode(', ');
            (new InventarioFinalItem)->forceFill([
                'inventario_final_id' => $this->id,
                'item' => $n + 1,
                'material_id' => $f->material_id,
                'codigo' => $f->material_id ? $codigos->get($f->material_id) : null,
                'codigo_inventario' => $f->codigo_inventario,
                'descripcion' => $f->descripcion,
                'unidad_medida_id' => $f->unidad_medida_id,
                'area_id' => $f->area_id,
                'area_nombre' => $f->area_id ? mb_strtoupper((string) $areas->get($f->area_id)) : 'INVENTARIO INICIAL',
                'ubicacion' => $f->ubicacion,
                'cantidad' => $f->stock,
                'estado_material' => $estado,
                'condicion' => $condicion,
                'guias' => $guias === '' ? null : $guias,
            ])->save();
        }
        $this->unsetRelation('items');
    }

    /** Estado y condición propuestos para una fila nueva del stock. */
    private function sugerencia(object $f): array
    {
        if ($f->codigo_inventario) {
            $inv = InventarioAlmacenItem::where('almacen_id', $this->almacen_id)->where('codigo_inventario', $f->codigo_inventario)->where('vigente', true)->first();
            if ($inv) {
                return [$inv->estado_material, $inv->condicion];
            }
        }
        $entradas = fn ($q) => $q->where('tipo', MovimientoAlmacen::ENTRADA)->whereNotNull('estado_material')->orderByDesc('id');
        $estado = $entradas(MovimientoAlmacen::deFila(DB::table('movimientos_almacen'), $this->almacen_id, (array) $f))->value('estado_material');
        if ($estado === null && $f->ubicacion !== null) {
            // Lo que se cambió de ubicación no trae el estado: se toma el del mismo material y área en cualquier ubicación.
            $q = DB::table('movimientos_almacen')->where('almacen_id', $this->almacen_id)->where('unidad_medida_id', $f->unidad_medida_id);
            $f->material_id ? $q->where('material_id', $f->material_id) : $q->whereNull('material_id')->where('descripcion', $f->descripcion);
            $f->area_id ? $q->where('area_id', $f->area_id) : $q->whereNull('area_id');
            $f->codigo_inventario ? $q->where('codigo_inventario', $f->codigo_inventario) : $q->whereNull('codigo_inventario');
            $estado = $entradas($q)->value('estado_material');
        }
        $condicion = match ($estado) {
            null => null,
            'malogrado' => 'malogrado',
            default => 'operativo',
        };

        return [$estado, $condicion];
    }

    /** Error si quien no es el responsable que lo elabora o si ya no se puede editar. */
    private function exigirEditable(Empleado $quien): void
    {
        if (! in_array($this->estado, self::EDITABLES, true)) {
            throw ValidationException::withMessages(['estado' => 'Este inventario ya no se puede cambiar.']);
        }
        if ($quien->id !== $this->responsable_id || $this->almacen->responsable_id !== $quien->id) {
            throw ValidationException::withMessages(['estado' => 'Solo el responsable del almacén cambia este inventario.']);
        }
    }

    /** Vuelve a tomar el stock actual (conserva lo escrito). */
    public function actualizarDesdeStock(Empleado $quien): void
    {
        DB::transaction(function () use ($quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            $this->exigirEditable($quien);
            $this->armarDesdeStock();
            $this->touch();
        });
    }

    /**
     * Guarda el estado y la condición escritos por el almacenero.
     *
     * @param  array<int, array{id: int, estado_material?: ?string, condicion?: ?string}>  $filas
     */
    public function guardarItems(array $filas, Empleado $quien): void
    {
        DB::transaction(function () use ($filas, $quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            $this->exigirEditable($quien);
            $items = $this->items()->get()->keyBy('id');
            $estados = array_keys(InventarioFinalItem::ESTADOS_MATERIAL);
            $condiciones = array_keys(InventarioFinalItem::CONDICIONES);
            $errores = [];
            $cambios = [];
            foreach (array_values($filas) as $n => $f) {
                $item = $items->get((int) ($f['id'] ?? 0));
                if (! $item) {
                    $errores["items.$n.id"] = 'Esa fila no es de este inventario.';

                    continue;
                }
                $c = [];
                foreach (['estado_material' => $estados, 'condicion' => $condiciones] as $campo => $validos) {
                    if (! array_key_exists($campo, $f)) {
                        continue;
                    }
                    $v = mb_strtolower(trim((string) $f[$campo]));
                    if ($v === '') {
                        $c[$campo] = null;
                    } elseif (in_array($v, $validos, true)) {
                        $c[$campo] = $v;
                    } else {
                        $errores["items.$n.$campo"] = $campo === 'estado_material' ? 'Estado no válido.' : 'Condición no válida.';
                    }
                }
                $cambios[$item->id] = $c;
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            foreach ($cambios as $id => $c) {
                if ($c) {
                    $items[$id]->forceFill($c)->save();
                }
            }
            $this->touch();
        });
    }

    /** Envía el inventario a revisión: todo escrito y el stock igual al de las filas. */
    public function enviar(Empleado $quien): void
    {
        DB::transaction(function () use ($quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            $this->exigirEditable($quien);
            $items = $this->items()->get();
            $errores = [];
            foreach ($items->values() as $n => $i) {
                if (! $i->estado_material) {
                    $errores["items.$n.estado_material"] = "Fila {$i->item}: elige el estado.";
                }
                if (! $i->condicion) {
                    $errores["items.$n.condicion"] = "Fila {$i->item}: elige la condición.";
                }
            }
            if ($errores) {
                throw ValidationException::withMessages($errores);
            }
            $stock = MovimientoAlmacen::stockPorUbicacion([$this->almacen_id])
                ->map(fn ($f) => self::clave($f).'#'.round((float) $f->stock, 3))->sort()->values()->all();
            $filas = $items->map(fn ($i) => self::clave($i).'#'.round((float) $i->cantidad, 3))->sort()->values()->all();
            if ($stock !== $filas) {
                throw ValidationException::withMessages(['stock' => 'El stock cambió desde que armaste el inventario: presiona «Actualizar desde el stock» y revisa las filas.']);
            }
            if ($this->tipo === self::TRANSFERENCIA) {
                $this->revisarNuevo();
            }
            $this->forceFill([
                'estado' => self::ENVIADO,
                'enviado_en' => now(),
                'revisado_en' => null, 'revisado_por' => null, 'revisado_cargo' => null, 'revisado_empleado_id' => null, 'revisado_user_id' => null,
                'recibido_adm_en' => null, 'recibido_adm_por' => null, 'recibido_adm_cargo' => null, 'recibido_adm_empleado_id' => null,
                'recibido_nuevo_en' => null, 'recibido_nuevo_cargo' => null,
            ])->save();
            $this->evento('enviado', self::firmaDe($quien));
        });
    }

    /** Anula un inventario que no se ha enviado (o que fue devuelto). */
    public function anular(Empleado $quien): void
    {
        DB::transaction(function () use ($quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            $this->exigirEditable($quien);
            $this->forceFill(['estado' => self::ANULADO, 'anulado_en' => now()])->save();
            $this->evento('anulado', self::firmaDe($quien));
        });
    }

    /**
     * El gerente cambió al responsable o cerró el almacén: el inventario en
     * borrador u observado ya no sirve y se anula (se llama dentro de la
     * transacción que guarda el almacén).
     */
    public function anularPorGerente(User $gerente): void
    {
        if (! in_array($this->estado, self::EDITABLES, true)) {
            return;
        }
        $this->forceFill(['estado' => self::ANULADO, 'anulado_en' => now()])->save();
        $this->evento('anulado', self::firmaDe($gerente), 'CAMBIO DE RESPONSABLE O CIERRE DEL ALMACÉN');
    }

    // ─────────────────────── Revisar, recibir, devolver ───────────────────────

    /** El residente (o el gerente si no hay residente) marca «Revisado». */
    public function revisar(Empleado|User $quien): void
    {
        DB::transaction(function () use ($quien) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            if ($this->estado !== self::ENVIADO) {
                throw ValidationException::withMessages(['estado' => 'Este inventario no está esperando revisión.']);
            }
            if (! $this->puedeRevisar($quien)) {
                throw ValidationException::withMessages(['estado' => 'Lo revisa el residente de obra del proyecto (o el gerente, si el proyecto no tiene residente).']);
            }
            $f = self::firmaDe($quien);
            $this->forceFill([
                'estado' => self::REVISADO,
                'revisado_en' => now(),
                'revisado_por' => $f['nombre'],
                'revisado_cargo' => $f['cargo'],
                'revisado_empleado_id' => $f['empleado_id'],
                'revisado_user_id' => $f['user_id'],
            ])->save();
            $this->evento('revisado', $f);
        });
    }

    /**
     * Marca «Recibido» como administrador corporativo o como nuevo almacenero
     * (lo que corresponda a quien). Cuando ya recibieron todos, se cierra el
     * almacén (FINAL) o pasa al nuevo almacenero (TRANSFERENCIA).
     */
    public function recibir(Empleado|User $quien): void
    {
        DB::transaction(function () use ($quien) {
            $almacen = Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            if ($this->estado !== self::REVISADO) {
                throw ValidationException::withMessages(['estado' => 'Este inventario no está esperando recepción.']);
            }
            $f = self::firmaDe($quien);
            if ($this->recibido_adm_en === null && $this->puedeRecibirComoAdministrador($quien)) {
                $this->forceFill([
                    'recibido_adm_en' => now(),
                    'recibido_adm_por' => $f['nombre'],
                    'recibido_adm_cargo' => $f['cargo'],
                    'recibido_adm_empleado_id' => $f['empleado_id'],
                ]);
            } elseif ($this->recibido_nuevo_en === null && $this->puedeRecibirComoNuevo($quien)) {
                $this->forceFill(['recibido_nuevo_en' => now(), 'recibido_nuevo_cargo' => $f['cargo']]);
            } elseif ($this->puedeRecibirComoAdministrador($quien) || $this->puedeRecibirComoNuevo($quien)) {
                throw ValidationException::withMessages(['estado' => 'Ya lo recibiste.']);
            } else {
                throw ValidationException::withMessages(['estado' => $this->tipo === self::TRANSFERENCIA
                    ? 'Lo reciben el administrador corporativo y el nuevo almacenero.'
                    : 'Lo recibe el administrador corporativo.']);
            }

            $completo = $this->recibido_adm_en !== null && ($this->tipo === self::FINAL || $this->recibido_nuevo_en !== null);
            if ($completo) {
                if ($this->tipo === self::TRANSFERENCIA) {
                    $this->revisarNuevo();
                    $almacen->responsable_id = $this->nuevo_responsable_id;
                } else {
                    $almacen->estado = 'cerrado';
                }
                $almacen->motivoResponsable = $this->motivo;
                $almacen->save();
                $this->forceFill(['estado' => self::RECIBIDO, 'recibido_en' => now()]);
            }
            $this->save();
            $this->evento('recibido', $f);
        });
    }

    /**
     * Devuelve el inventario al almacenero con una observación: el residente
     * (o el gerente) mientras espera revisión; los que reciben mientras
     * espera recepción. Se borran las firmas de revisión y recepción.
     */
    public function devolver(Empleado|User $quien, ?string $observacion): void
    {
        $observacion = trim((string) $observacion);
        if ($observacion === '') {
            throw ValidationException::withMessages(['observacion' => 'Escribe qué debe corregir el almacenero.']);
        }
        if (mb_strlen($observacion) > 1000) {
            throw ValidationException::withMessages(['observacion' => 'La observación puede tener hasta 1000 letras.']);
        }
        DB::transaction(function () use ($quien, $observacion) {
            Almacen::whereKey($this->almacen_id)->lockForUpdate()->first();
            $this->refresh();
            $puede = match ($this->estado) {
                self::ENVIADO => $this->puedeRevisar($quien),
                self::REVISADO => $this->puedeRecibirComoAdministrador($quien) || $this->puedeRecibirComoNuevo($quien),
                default => throw ValidationException::withMessages(['estado' => 'Este inventario no está en revisión.']),
            };
            if (! $puede) {
                throw ValidationException::withMessages(['estado' => 'No te corresponde devolver este inventario.']);
            }
            $f = self::firmaDe($quien);
            $this->forceFill([
                'estado' => self::OBSERVADO,
                'observacion' => $observacion,
                'observado_en' => now(),
                'observado_por' => $f['nombre'].' ('.$f['cargo'].')',
                'revisado_en' => null, 'revisado_por' => null, 'revisado_cargo' => null, 'revisado_empleado_id' => null, 'revisado_user_id' => null,
                'recibido_adm_en' => null, 'recibido_adm_por' => null, 'recibido_adm_cargo' => null, 'recibido_adm_empleado_id' => null,
                'recibido_nuevo_en' => null, 'recibido_nuevo_cargo' => null,
            ])->save();
            $this->evento('devuelto', $f, $observacion);
        });
    }

    /** Error si el nuevo almacenero de la transferencia ya no puede quedar a cargo. */
    private function revisarNuevo(): void
    {
        $nuevo = Empleado::with('area:id,nombre,modulos')->find($this->nuevo_responsable_id);
        if ($m = Almacen::motivoResponsableInvalido($nuevo, 'proyecto', $this->almacen->proyecto_id)) {
            throw ValidationException::withMessages(['nuevo_responsable_id' => $m]);
        }
    }

    private function evento(string $accion, array $firma, ?string $observacion = null): void
    {
        (new InventarioFinalEvento)->forceFill([
            'inventario_final_id' => $this->id,
            'accion' => $accion,
            'nombre' => $firma['nombre'],
            'cargo' => $firma['cargo'],
            'observacion' => $observacion,
        ])->save();
    }
}
