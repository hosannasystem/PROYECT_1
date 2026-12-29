<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AlcanceStock;
use App\Services\AprobacionPrecios;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Presupuesto base de un proyecto o de un adicional (hoja «Parte de
 * administrador», formato S10). Uno por proyecto/adicional. Lo modifican el
 * residente de obra y Control de proyecto (de ese proyecto, o del proyecto
 * principal si es un adicional), el Control de proyecto corporativo y el
 * administrador corporativo (todos); el gerente solo lo ve. Las
 * áreas eligen de aquí la partida (y su centro de costo) en los vales.
 *
 * Todo cambio pasa por guardar(): recibe la cabecera y TODAS las filas
 * (desde el Excel del S10 o desde la pantalla), las revisa y deja el
 * presupuesto exactamente así. Las filas que ya existían conservan su id
 * (se reconocen por id o, si no lo traen, por su ítem), para que los vales
 * que las usan sigan apuntando a la misma partida.
 */
class Presupuesto extends Model
{
    use PerteneceAEmpresa;

    /** Campos de la cabecera: nombre => largo máximo. */
    public const CABECERA = [
        'codigo' => 30,
        'nombre' => 500,
        'subpresupuesto_codigo' => 20,
        'subpresupuesto_nombre' => 300,
        'cliente' => 300,
        'lugar' => 300,
    ];

    /** Contratos con presupuesto (claves de Proyecto::MODALIDADES). */
    public const CONTRATOS = ['suma_alzada', 'precios_unitarios', 'epc_llave_mano', self::TYM];

    /** Tiempo y materiales: sin APUs; el metrado es cantidad × horas × meses. */
    public const TYM = 'tym';

    /** De donde sale el metrado de una partida TYM. */
    public const FACTORES = ['cantidad', 'horas', 'meses'];

    /** Monedas del presupuesto: código => símbolo. */
    public const MONEDAS = ['PEN' => 'S/', 'USD' => 'US$'];

    /** Todo lo fija guardar(). */
    protected $fillable = [];

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'jornada' => 'decimal:2', 'base_fijada_en' => 'datetime', 'base_total' => 'decimal:2',
            'gastos_total' => 'decimal:2', 'utilidad_porcentaje' => 'decimal:4', 'otros_costos' => 'decimal:2', 'gastos_en' => 'datetime',
            'gastos_fijados_en' => 'datetime', 'gastos_base' => 'array'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function partidas(): HasMany
    {
        return $this->hasMany(PresupuestoPartida::class)->orderBy('orden');
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(PresupuestoGasto::class)->orderBy('orden');
    }

    /**
     * El pie del presupuesto: costo directo + gastos generales + utilidad (%
     * del costo directo) + otros costos = subtotal; más IGV = total.
     */
    public function resumen(): array
    {
        return self::calcularResumen($this->total, $this->gastos_total, $this->utilidad_porcentaje, $this->otros_costos);
    }

    /** El mismo resumen como quedó al fijar los gastos generales (y el costo directo base, si está fijado). */
    public function resumenBase(): ?array
    {
        $b = $this->gastos_base;

        return $b ? self::calcularResumen($this->base_total ?? $this->total, $b['gastos_total'], $b['utilidad_porcentaje'], $b['otros_costos']) : null;
    }

    public static function calcularResumen(string $directo, ?string $gastosTotal, ?string $porcentaje, string $otros): array
    {
        $gastos = $gastosTotal ?? '0.00';
        $utilidad = Apu::redondear(bcdiv(bcmul($directo, $porcentaje ?? '0', 8), '100', 8), 2);
        $subtotal = bcadd(bcadd($directo, $gastos, 2), bcadd($utilidad, $otros, 2), 2);
        $igv = Apu::redondear(bcmul($subtotal, (string) Orden::IGV, 6), 2);

        return [
            'costo_directo' => $directo,
            'gastos_generales' => $gastosTotal, // null = todavía no se subieron
            'gastos_porcentaje' => bccomp($directo, '0', 2) > 0 ? Apu::redondear(bcdiv(bcmul($gastos, '100', 4), $directo, 8), 2) : null,
            'utilidad_porcentaje' => $porcentaje,
            'utilidad' => $utilidad,
            'otros_costos' => $otros,
            'subtotal' => $subtotal,
            'igv' => $igv,
            'total' => bcadd($subtotal, $igv, 2),
        ];
    }

    public function cambiosGastos(): HasMany
    {
        return $this->hasMany(PresupuestoGastoCambio::class);
    }

    public function esTym(): bool
    {
        return $this->tipo_contrato === self::TYM;
    }

    /** Para lo que el presupuesto TYM no tiene (APUs) o hace de otra forma. */
    public function exigirSinTym(string $mensaje): void
    {
        if ($this->esTym()) {
            throw ValidationException::withMessages(['base' => $mensaje]);
        }
    }

    /** El motivo (obligatorio) y el número de documento, limpios. @return array{0: string, 1: ?string} */
    public static function validarMotivo(?string $motivo, ?string $documento): array
    {
        [$motivo, $documento] = [self::texto($motivo), self::texto($documento)];
        $errores = array_filter([
            'motivo' => $motivo === null ? 'Escribe el motivo del cambio.' : (mb_strlen($motivo) > 500 ? 'El motivo tiene más de 500 caracteres.' : null),
            'documento' => mb_strlen((string) $documento) > 60 ? 'El número de documento tiene más de 60 caracteres.' : null,
        ]);
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return [$motivo, $documento];
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(PresupuestoCambio::class);
    }

    public function actualizadoPor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'actualizado_por');
    }

    // ───────────────────────── Quién puede ─────────────────────────

    /**
     * Con qué registro de empleado esa cuenta puede modificar el presupuesto
     * de ese proyecto/adicional, o null si no puede: administrador o Control
     * de proyecto corporativo de la empresa, o Control de proyecto del proyecto
     * (o del proyecto principal, si es un adicional). El residente solo lo ve.
     */
    public static function editor(CuentaEmpleado $cuenta, Proyecto $proyecto): ?Empleado
    {
        if ($cuenta->empresa_id !== $proyecto->empresa_id) {
            return null;
        }
        $corporativo = AprobacionPrecios::administradoresCorporativos($proyecto->empresa_id)
            ->where('cuenta_empleado_id', $cuenta->id)->first();
        if ($corporativo) {
            return $corporativo;
        }

        $ids = array_filter([$proyecto->id, $proyecto->proyecto_padre_id]);

        return self::controladores($cuenta)->first(fn (Empleado $e) => $e->proyecto_id === null || in_array($e->proyecto_id, $ids, true));
    }

    /** Con qué registro esa cuenta es residente de obra de ese proyecto (o del principal, si es un adicional), o null. */
    public static function residente(CuentaEmpleado $cuenta, Proyecto $proyecto): ?Empleado
    {
        return $cuenta->empresa_id === $proyecto->empresa_id
            ? self::residentes($cuenta)->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]))->orderBy('id')->first() : null;
    }

    /** ¿Puede ver ese presupuesto? Quien lo modifica y el residente de obra del proyecto (o del principal). */
    public static function puedeVer(CuentaEmpleado $cuenta, Proyecto $proyecto): bool
    {
        return $cuenta->empresa_id === $proyecto->empresa_id
            && (self::residente($cuenta, $proyecto) !== null
                || self::editor($cuenta, $proyecto) !== null);
    }

    /**
     * Los proyectos y adicionales cuyo presupuesto puede ver esa cuenta
     * (todos los de la empresa si es administrador o Control de proyecto corporativo).
     *
     * @return Collection<int, Proyecto>
     */
    public static function proyectosVisibles(CuentaEmpleado $cuenta): Collection
    {
        $query = Proyecto::where('empresa_id', $cuenta->empresa_id);
        $corporativo = AprobacionPrecios::administradoresCorporativos($cuenta->empresa_id)
            ->where('cuenta_empleado_id', $cuenta->id)->exists();
        $control = self::controladores($cuenta)->pluck('proyecto_id');
        if (! $corporativo && ! $control->contains(null)) {
            $suyos = self::residentes($cuenta)->pluck('proyecto_id')->concat($control)->unique()->values();
            if ($suyos->isEmpty()) {
                return collect();
            }
            $query->where(fn ($q) => $q->whereIn('id', $suyos)->orWhereIn('proyecto_padre_id', $suyos));
        }

        return $query->orderByRaw('COALESCE(proyecto_padre_id, id)')->orderByRaw('proyecto_padre_id IS NOT NULL')->orderBy('codigo')->get();
    }

    /** ¿Puede ver algún presupuesto? (para el menú). */
    public static function veAlguno(CuentaEmpleado $cuenta): bool
    {
        return AprobacionPrecios::administradoresCorporativos($cuenta->empresa_id)->where('cuenta_empleado_id', $cuenta->id)->exists()
            || self::residentes($cuenta)->exists() || self::controladores($cuenta)->isNotEmpty();
    }

    /**
     * Registros activos de esa cuenta en «Control de proyecto» (sin proyecto = corporativo).
     *
     * @return Collection<int, Empleado>
     */
    private static function controladores(CuentaEmpleado $cuenta): Collection
    {
        return $cuenta->empleadosActivos()->with('area')->get()
            ->filter(fn (Empleado $e) => $e->area?->usaModulo(Area::MODULO_CONTROL_PROYECTO))->values();
    }

    /** Registros activos de esa cuenta como «Residente de obra». */
    private static function residentes(CuentaEmpleado $cuenta)
    {
        return $cuenta->empleadosActivos()->whereNotNull('proyecto_id')
            ->whereHas('area', fn ($q) => $q->where('tipo', Area::TIPO_PROYECTO)->where('nombre', AlcanceStock::AREA_RESIDENTE));
    }

    // ───────────────────────── Guardar ─────────────────────────

    /**
     * Deja el presupuesto del proyecto con esa cabecera y esas filas (en
     * cualquier orden: se ordenan por ítem). Cada fila: id (opcional), item,
     * descripcion, centro_costo, unidad, metrado, precio. Reglas:
     * - ítem de números separados por puntos (01.01.01), sin repetirse; cada
     *   ítem de 2 o más niveles necesita a su padre (01.01 necesita 01);
     * - descripción obligatoria; centro de costo opcional, en mayúsculas, sin
     *   repetirse en el presupuesto;
     * - fila con filas debajo = título: sin unidad, metrado ni precio, su
     *   parcial suma las de abajo; las demás: parcial = metrado × precio;
     * - en el contrato TYM cada fila trae cantidad, horas y meses, y de ahí
     *   sale su metrado (lo vacío no multiplica);
     * - las filas que no vienen se quitan (más adelante: salvo que un vale
     *   las use).
     *
     * La cabecera trae también tipo_contrato y moneda; si no vienen, quedan los
     * que tenía (o, al crearlo, el contrato del proyecto y soles).
     *
     * Con el presupuesto base fijado no se puede, salvo dentro de modificar()
     * ($conMotivo).
     *
     * @param  array<string, mixed>  $cabecera
     * @param  array<int, array<string, mixed>>  $filas
     */
    public static function guardar(Empleado $quien, Proyecto $proyecto, array $cabecera, array $filas, bool $conMotivo = false): self
    {
        if ($quien->empresa_id !== $proyecto->empresa_id) {
            throw ValidationException::withMessages(['proyecto' => 'Ese proyecto no es de tu empresa.']);
        }
        $cab = self::limpiarCabecera($cabecera);
        $condiciones = self::condiciones($cabecera);
        $contrato = $condiciones['tipo_contrato'] ?? self::where('proyecto_id', $proyecto->id)->value('tipo_contrato') ?? self::contratoDe($proyecto);
        $limpias = self::limpiarFilas($filas, $contrato === self::TYM);

        return DB::transaction(function () use ($quien, $proyecto, $cab, $condiciones, $contrato, $limpias, $conMotivo) {
            // Los únicos de ítem y centro de costo se revisan al final (así se pueden intercambiar entre filas).
            DB::statement('SET CONSTRAINTS presupuesto_partidas_item_unico, presupuesto_partidas_centro_costo_unico DEFERRED');
            $presupuesto = self::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $presupuesto?->exigirBaseAbierta($conMotivo);
            if (! $presupuesto) {
                $presupuesto = new self;
                $presupuesto->empresa_id = $proyecto->empresa_id;
                $presupuesto->proyecto_id = $proyecto->id;
                $presupuesto->tipo_contrato = self::contratoDe($proyecto);
                $presupuesto->moneda = 'PEN';
            } elseif ($contrato === self::TYM && Apu::whereIn('presupuesto_partida_id', $presupuesto->partidas()->select('id'))->exists()) {
                throw ValidationException::withMessages(['cabecera.tipo_contrato' => 'Este presupuesto ya tiene APUs: no puede pasar a TYM.']);
            }
            foreach ($cab as $campo => $valor) {
                $presupuesto->{$campo} = $valor;
            }
            foreach (array_filter($condiciones) as $campo => $valor) {
                $presupuesto->{$campo} = $valor;
            }
            $presupuesto->total = self::total($limpias);
            $presupuesto->actualizado_por = $quien->id;
            $presupuesto->actualizado_nombre = $quien->nombre_completo;
            $presupuesto->save();

            $existentes = $presupuesto->partidas()->get();
            $porId = $existentes->keyBy('id');
            $porItem = $existentes->keyBy('item');
            $usadas = [];
            // Las partidas que alguna fila pide por id no se toman por ítem.
            $pedidasPorId = array_flip(array_filter(array_column($limpias, 'id')));
            foreach ($limpias as $n => $f) {
                if ($f['id'] !== null) {
                    $partida = $porId->get($f['id']);
                    if (! $partida) {
                        throw ValidationException::withMessages(["filas.{$f['pos']}.id" => "Fila {$f['fila']} (ítem {$f['item']}): esa partida no es de este presupuesto."]);
                    }
                } else {
                    $partida = $porItem->get($f['item']);
                    if ($partida && (isset($usadas[$partida->id]) || isset($pedidasPorId[$partida->id]))) {
                        $partida = null; // otra fila la pide por su id
                    }
                }
                $partida ??= new PresupuestoPartida;
                if (isset($usadas[$partida->id ?? 0])) {
                    throw ValidationException::withMessages(["filas.{$f['pos']}.id" => "Fila {$f['fila']} (ítem {$f['item']}): esa partida está repetida."]);
                }
                $partida->presupuesto_id = $presupuesto->id;
                $partida->orden = $n + 1;
                foreach (['item', 'nivel', 'es_titulo', 'descripcion', 'centro_costo', 'unidad', 'metrado', 'precio', 'parcial', 'valoriza', ...self::FACTORES] as $c) {
                    $partida->{$c} = $f[$c];
                }
                $partida->save();
                $usadas[$partida->id] = true;
            }
            $quitar = $existentes->reject(fn ($p) => isset($usadas[$p->id]))->pluck('id');
            self::revisarQuePuedenQuitarse($quitar);
            if ($quitar->isNotEmpty()) {
                PresupuestoPartida::whereIn('id', $quitar)->delete();
            }
            // Los únicos se revisan ahora (no al final de la transacción) para avisar aquí mismo.
            DB::statement('SET CONSTRAINTS presupuesto_partidas_item_unico, presupuesto_partidas_centro_costo_unico IMMEDIATE');
            $presupuesto->tomarPreciosDeApus();
            if ($presupuesto->esTym()) {
                self::exigirSinPedidos($presupuesto->partidas()->where('es_titulo', true)->get(), 'no puede tener otras filas debajo');
            }

            return $presupuesto->fresh();
        });
    }

    // ───────────────────────── Modificatoria ─────────────────────────

    /** Lo que se compara y se guarda de una partida en cada cambio. */
    private const CAMPOS_CAMBIO = ['item', 'descripcion', 'centro_costo', 'unidad', 'metrado', 'precio', 'parcial', 'valoriza', 'es_titulo'];

    /**
     * «Conforme» = con el presupuesto base fijado. Hasta entonces es un
     * borrador: ni los requerimientos ni los vales pueden usar sus partidas
     * (los gastos generales tienen su propia conformidad: gastos_fijados_en).
     */
    public function esConforme(): bool
    {
        return $this->base_fijada_en !== null;
    }

    /** @param  iterable<int, string>  $codigos  de los proyectos con el presupuesto en borrador */
    public static function avisoBorrador(iterable $codigos): string
    {
        return 'El presupuesto de '.collect($codigos)->implode(', ').' todavía está en borrador: falta que Control de proyecto o el administrador corporativo le den su conformidad.';
    }

    /** «3 requerimiento(s) y 1 vale(s) de salida» que usan esas filas (también los anulados), o null. Con $presupuesto, también lo pedido fuera de él. */
    private static function quienesUsan(Collection $partidas, Collection $gastos, ?int $presupuesto = null): ?string
    {
        $pedidos = RequerimientoItem::where(fn ($q) => $q->whereIn('presupuesto_partida_id', $partidas)->orWhereIn('presupuesto_gasto_id', $gastos)
            ->orWhereHas('repartos', fn ($w) => $w->whereIn('presupuesto_partida_id', $partidas))
            ->orWhereIn('id', DB::table('fuera_presupuesto_decisiones')->where(fn ($w) => $w->whereIn('presupuesto_partida_id', $partidas)->orWhereIn('presupuesto_gasto_id', $gastos)
                ->when($presupuesto, fn ($x) => $x->orWhere('presupuesto_id', $presupuesto)))->select('requerimiento_item_id'))
            ->when($presupuesto, fn ($w) => $w->orWhere('sin_presupuesto_id', $presupuesto)))->distinct()->count('requerimiento_id');
        $vales = ValeSalidaItem::whereIn('presupuesto_partida_id', $partidas)->distinct()->count('vale_salida_id');
        $valorizaciones = DB::table('valorizacion_ajustes')->whereIn('presupuesto_partida_id', $partidas)->select('valorizacion_id')
            ->union(DB::table('valorizacion_metrados')->whereIn('presupuesto_partida_id', $partidas)->select('valorizacion_id'))->get()->count();

        return implode(' y ', array_filter([$pedidos ? "$pedidos requerimiento(s)" : null, $vales ? "$vales vale(s) de salida" : null, $valorizaciones ? "$valorizaciones valorización(es)" : null])) ?: null;
    }

    /** Quitar la conformidad solo se puede si nadie usó todavía esas filas. */
    public static function exigirSinUso(Collection $partidas, Collection $gastos): void
    {
        if ($usan = self::quienesUsan($partidas, $gastos)) {
            throw ValidationException::withMessages(['uso' => "No se puede quitar la conformidad: ya lo usan $usan. Cambia lo que haga falta con su motivo."]);
        }
    }

    public function exigirBaseAbierta(bool $conMotivo = false): void
    {
        if ($this->base_fijada_en && ! $conMotivo) {
            throw ValidationException::withMessages(['base' => 'El presupuesto ya está conforme: modifica partida por partida, con su motivo.']);
        }
    }

    /** Lo que se copia de cada partida al fijar la base (en base_*). */
    private const CAMPOS_BASE = ['descripcion', 'unidad', 'metrado', 'precio', 'parcial', ...self::FACTORES];

    /**
     * «Dar conformidad». Fija el presupuesto base: guarda una copia de cada partida, que ya no
     * cambia. En TYM el costo directo y los gastos generales se suben juntos:
     * también se fijan (y se vuelven a abrir) juntos. En los demás, $conGastos
     * da conformidad a los gastos generales en el mismo paso.
     */
    public static function fijarBase(Empleado $quien, self $presupuesto, bool $conGastos = false): self
    {
        return DB::transaction(function () use ($quien, $presupuesto, $conGastos) {
            $p = self::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            if ($p->base_fijada_en) {
                throw ValidationException::withMessages(['base' => 'El presupuesto ya estaba conforme.']);
            }
            if (! $p->partidas()->exists()) {
                throw ValidationException::withMessages(['base' => 'El presupuesto está vacío: primero súbelo desde Excel.']);
            }
            DB::table('presupuesto_partidas')->where('presupuesto_id', $p->id)->update(collect(self::CAMPOS_BASE)->mapWithKeys(fn ($c) => ["base_$c" => DB::raw($c)])->all());
            $p->base_fijada_en = now();
            $p->base_fijada_nombre = $quien->nombre_completo;
            $p->base_total = $p->total;
            $p->save();

            return $p->esTym() || $conGastos ? PresupuestoGasto::fijar($quien, $p) : $p;
        });
    }

    /**
     * Elimina el presupuesto completo (partidas, APUs, gastos generales y
     * datos), porque se subió uno que no era, y deja constancia. No se puede con
     * la base o los gastos fijados, ni si un requerimiento o un vale ya lo usa.
     * $total es el que vio la persona: si cambió mientras tanto, avisa.
     */
    public static function eliminarTodo(Empleado $quien, self $presupuesto, ?string $motivo, string $total): void
    {
        $motivo = self::texto($motivo);
        if ($motivo === null || mb_strlen($motivo) > 500) {
            throw ValidationException::withMessages(['motivo' => $motivo === null ? 'Escribe el motivo.' : 'El motivo tiene más de 500 caracteres.']);
        }
        DB::transaction(function () use ($quien, $presupuesto, $motivo, $total) {
            $p = self::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            if ($p->base_fijada_en || $p->gastos_fijados_en) {
                throw ValidationException::withMessages(['base' => ($p->base_fijada_en ? 'El presupuesto ya está conforme' : 'Los gastos generales ya están conformes').': no se puede eliminar. Si todavía no tiene cambios ni lo usó nadie, primero quítale la conformidad.']);
            }
            if (bccomp($p->total, $total, 2) !== 0) {
                throw ValidationException::withMessages(['total' => 'El presupuesto cambió mientras lo veías. Vuelve a cargar la página y revísalo antes de eliminarlo.']);
            }
            // Bloquea las filas: un vale o requerimiento que las elija ahora mismo espera, y no se cuela.
            $partidas = $p->partidas()->lockForUpdate()->pluck('id');
            $gastos = $p->gastos()->lockForUpdate()->pluck('id');
            if ($usan = self::quienesUsan($partidas, $gastos, $p->id)) {
                throw ValidationException::withMessages(['uso' => "No se puede eliminar: ya lo usan $usan. Puedes corregirlo partida por partida o subir otra vez el Excel."]);
            }
            (new PresupuestoEliminado)->forceFill([
                'empresa_id' => $p->empresa_id, 'proyecto_id' => $p->proyecto_id, 'moneda' => $p->moneda, 'total' => $p->total,
                'partidas' => $p->partidas()->where('es_titulo', false)->count(), 'apus' => $p->partidas()->whereHas('apu')->count(), 'gastos' => $gastos->count(),
                'motivo' => $motivo, 'eliminado_por' => $quien->id, 'eliminado_nombre' => $quien->nombre_completo,
            ])->save();
            $p->delete(); // lo demás se borra en cascada
        });
    }

    /** «Quitar conformidad» (se dio por error). Solo si todavía no tiene cambios ni lo usó nadie. */
    public static function abrirBase(self $presupuesto): self
    {
        return DB::transaction(function () use ($presupuesto) {
            $p = self::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            if ($p->cambios()->exists()) {
                throw ValidationException::withMessages(['base' => 'El presupuesto ya tiene cambios registrados: no se le puede quitar la conformidad.']);
            }
            if (Cronograma::where('proyecto_id', $p->proyecto_id)->exists()) {
                throw ValidationException::withMessages(['base' => 'La obra ya tiene un cronograma sobre este presupuesto: para quitarle la conformidad, primero elimina el cronograma.']);
            }
            self::exigirSinUso($p->partidas()->lockForUpdate()->pluck('id'), collect());
            DB::table('presupuesto_partidas')->where('presupuesto_id', $p->id)
                ->update(array_fill_keys(array_map(fn ($c) => "base_$c", self::CAMPOS_BASE), null));
            $p->base_fijada_en = $p->base_fijada_nombre = $p->base_total = null;
            $p->save();

            return $p->esTym() ? PresupuestoGasto::abrir($p) : $p;
        });
    }

    /**
     * Hace un cambio en un presupuesto con la base fijada y deja en el
     * historial cada partida que quedó distinta (con su APU), con quién, el
     * motivo y el documento. Si nada cambió, avisa y no guarda. Con la base
     * todavía abierta solo hace el cambio, sin motivo ni historial.
     *
     * @param  callable(self): mixed  $hacer
     */
    public static function modificar(Empleado $quien, self $presupuesto, ?string $motivo, ?string $documento, callable $hacer): self
    {
        return DB::transaction(function () use ($quien, $presupuesto, $motivo, $documento, $hacer) {
            $p = self::whereKey($presupuesto->id)->lockForUpdate()->firstOrFail();
            if (! $p->base_fijada_en) {
                $hacer($p);

                return $p->fresh();
            }
            [$motivo, $documento] = self::validarMotivo($motivo, $documento);
            $totalAntes = $p->total;
            $antes = $p->foto();
            $hacer($p);
            $p = $p->fresh();
            $ahora = now();
            $cambios = [];
            foreach ($p->foto() as $id => $f) {
                $previo = $antes[$id] ?? null;
                // El parcial de un título cambia solo, por sus partidas: no es un cambio suyo.
                $propio = fn (?array $x) => $x === null ? null : ($x['es_titulo'] ? array_diff_key($x, ['parcial' => 1]) : $x);
                if ($propio($previo) === $propio($f)) {
                    continue;
                }
                $cambios[] = [
                    'presupuesto_id' => $p->id, 'presupuesto_partida_id' => $id,
                    'tipo' => $previo === null ? 'nueva' : ($previo['apu'] !== $f['apu'] ? 'apu' : 'partida'),
                    'antes' => $previo === null ? null : json_encode($previo, JSON_UNESCAPED_UNICODE), 'despues' => json_encode($f, JSON_UNESCAPED_UNICODE),
                    'motivo' => $motivo, 'documento' => $documento, 'total_antes' => $totalAntes, 'total_despues' => $p->total,
                    'cambiado_por' => $quien->id, 'cambiado_nombre' => $quien->nombre_completo, 'created_at' => $ahora,
                ];
            }
            if (! $cambios) {
                throw ValidationException::withMessages(['cambio' => 'No cambiaste nada: no hay qué guardar.']);
            }
            foreach (array_chunk($cambios, 500) as $grupo) {
                PresupuestoCambio::insert($grupo);
            }

            return $p;
        });
    }

    /** Cómo están ahora las partidas y sus APUs: id => datos. */
    private function foto(): array
    {
        return $this->partidas()->with('apu.recursos')->get()->mapWithKeys(fn (PresupuestoPartida $x) => [$x->id => $x->only([...self::CAMPOS_CAMBIO, ...($this->esTym() ? self::FACTORES : [])]) + [
            'apu' => $x->apu ? $x->apu->only(['rendimiento_unidad', 'rendimiento_mo', 'rendimiento_eq', 'precio']) + [
                'recursos' => $x->apu->recursos->map->only(['tipo', 'descripcion', 'unidad', 'cuadrilla', 'cantidad', 'precio', 'parcial', 'detalle', 'detalle_de'])->all(),
            ] : null,
        ]])->all();
    }

    /** Todas las filas, como las pide guardar(). */
    private function filas(): array
    {
        return $this->partidas()->get()->map->only(['id', 'item', 'descripcion', 'centro_costo', 'unidad', 'metrado', 'precio', 'valoriza', ...self::FACTORES])->all();
    }

    /** Cambia solo los datos de la cabecera, contrato y moneda. */
    public static function guardarCabecera(Empleado $quien, Proyecto $proyecto, array $cabecera): self
    {
        return DB::transaction(function () use ($quien, $proyecto, $cabecera) {
            $p = self::where('proyecto_id', $proyecto->id)->lockForUpdate()->first();
            $nuevo = $cabecera['tipo_contrato'] ?? null;
            if ($p && $nuevo && ($nuevo === self::TYM) !== $p->esTym() && $p->partidas()->exists()) {
                throw ValidationException::withMessages(['cabecera.tipo_contrato' => 'TYM lleva otro modelo de presupuesto: para cambiarlo, vuelve a subir el Excel con el nuevo tipo de contrato.']);
            }

            return self::guardar($quien, $proyecto, $cabecera, $p?->filas() ?? [], true);
        });
    }

    /**
     * Con la base fijada: modifica una partida, o agrega una nueva si $partida
     * es null. Datos: item (solo nueva), descripcion, centro_costo, unidad,
     * metrado (en TYM: cantidad, horas y meses), precio (si no tiene APU) y valoriza.
     */
    public static function guardarPartida(Empleado $quien, Proyecto $proyecto, self $presupuesto, ?PresupuestoPartida $partida, array $datos, ?string $motivo, ?string $documento): self
    {
        if (! $presupuesto->base_fijada_en) {
            throw ValidationException::withMessages(['base' => 'Primero fija el presupuesto base.']);
        }

        return self::modificar($quien, $presupuesto, $motivo, $documento, function (self $p) use ($quien, $proyecto, $partida, $datos) {
            $filas = $p->filas();
            $datos = array_intersect_key($datos, array_flip(['item', 'descripcion', 'centro_costo', 'unidad', 'metrado', 'precio', 'valoriza', ...self::FACTORES]));
            if ($partida) {
                unset($datos['item']);
                if ($partida->es_titulo) {
                    $datos = array_intersect_key($datos, ['descripcion' => 1, 'centro_costo' => 1]);
                } elseif ($partida->apu()->exists()) {
                    unset($datos['precio']); // sale de su APU
                }
                $filas = array_map(fn ($f) => $f['id'] === $partida->id ? array_replace($f, $datos) : $f, $filas);
            } else {
                $filas[] = $datos;
            }
            try {
                self::guardar($quien, $proyecto, $p->only(array_keys(self::CABECERA)), $filas, true);
            } catch (ValidationException $e) {
                // «Fila 71 (ítem 1.05): …» → «Ítem 1.05: …»: aquí no hay número de fila.
                throw ValidationException::withMessages(['partida' => array_map(
                    fn ($m) => preg_replace(['/^Fila \d+ \(ítem ([^)]+)\): /u', '/^Fila \d+: /u', '/ \(también en la fila \d+\)/u'], ['Ítem $1: ', '', ''], $m),
                    collect($e->errors())->flatten()->all())]);
            }
        });
    }

    /**
     * El precio de cada partida con APU es el de su APU: lo pone y vuelve a
     * calcular parciales y total. Una partida que pasó a ser título pierde su APU.
     */
    public function tomarPreciosDeApus(): void
    {
        $partidas = $this->partidas()->get();
        Apu::whereIn('presupuesto_partida_id', $partidas->where('es_titulo', true)->pluck('id'))->delete();
        $precios = Apu::whereIn('presupuesto_partida_id', $partidas->pluck('id'))->pluck('precio', 'presupuesto_partida_id');
        if ($precios->isEmpty()) {
            return;
        }
        $filas = self::conParciales($partidas->map(fn (PresupuestoPartida $p) => [
            'item' => $p->item, 'nivel' => $p->nivel, 'es_titulo' => $p->es_titulo, 'valoriza' => $p->valoriza, 'metrado' => $p->metrado, 'precio' => $precios[$p->id] ?? $p->precio,
        ])->all());
        foreach ($partidas->values() as $i => $p) {
            $p->precio = $filas[$i]['precio'];
            $p->parcial = $filas[$i]['parcial'];
            $p->save();
        }
        $this->total = self::total($filas);
        $this->save();
    }

    /**
     * Revisa sin guardar (vista previa del Excel): la cabecera y las filas
     * limpias, ordenadas, con nivel, título y parcial, y el total. Lanza los
     * mismos errores que guardar().
     *
     * @return array{cabecera: array<string, ?string>, filas: array<int, array<string, mixed>>, total: string}
     */
    public static function revisar(array $cabecera, array $filas): array
    {
        $cab = self::limpiarCabecera($cabecera);
        $limpias = self::limpiarFilas($filas, self::condiciones($cabecera)['tipo_contrato'] === self::TYM);

        return ['cabecera' => $cab, 'filas' => $limpias, 'total' => self::total($limpias)];
    }

    /**
     * Las partidas que un vale o un requerimiento ya usa no se pueden quitar: se avisa cuáles.
     *
     * @param  Collection<int, int>  $ids
     */
    protected static function revisarQuePuedenQuitarse(Collection $ids): void
    {
        if ($ids->isEmpty()) {
            return;
        }
        $enVales = ValeSalidaItem::whereIn('presupuesto_partida_id', $ids)->distinct()->pluck('presupuesto_partida_id');
        $enPedidos = RequerimientoItem::partidasUsadas($ids);
        $usadas = $enVales->merge($enPedidos)->unique();
        if ($usadas->isEmpty()) {
            return;
        }
        $donde = implode(' y ', array_filter([$enVales->isNotEmpty() ? 'vales' : null, $enPedidos->isNotEmpty() ? 'requerimientos' : null]));
        $items = PresupuestoPartida::whereIn('id', $usadas)->orderBy('orden')->pluck('item');
        $lista = $items->take(10)->implode(', ').($items->count() > 10 ? '…' : '');
        throw ValidationException::withMessages(['filas' => [
            ($items->count() === 1 ? "La partida $lista ya se usa en $donde: no se puede quitar." : "Las partidas $lista ya se usan en $donde: no se pueden quitar.")
            .' Puedes cambiar su descripción, pero no borrarla.',
        ]]);
    }

    /** Las partidas TYM con requerimientos se controlan por monto: no pueden volverse título ni dejar de comprarse. */
    public static function exigirSinPedidos(Collection $partidas, string $que): void
    {
        $con = RequerimientoItem::partidasUsadas($partidas->pluck('id'));
        if ($con->isNotEmpty()) {
            $items = $partidas->whereIn('id', $con)->pluck('item')->take(5)->implode(', ');
            throw ValidationException::withMessages(['base' => "{$items} ya tiene requerimientos: {$que}."]);
        }
    }

    /** En TYM, lo de unidad «Reembolsable» lo paga el cliente según el gasto real. */
    public static function esReembolsable(?string $unidad): bool
    {
        return str_contains(mb_strtoupper((string) $unidad), 'REEMBOLS');
    }

    /** El contrato del proyecto, si usa este modelo de presupuesto. */
    public static function contratoDe(Proyecto $proyecto): ?string
    {
        return in_array($proyecto->modalidad, self::CONTRATOS, true) ? $proyecto->modalidad : null;
    }

    /** @return array{tipo_contrato: ?string, moneda: ?string} */
    private static function condiciones(array $cabecera): array
    {
        $r = ['tipo_contrato' => self::texto($cabecera['tipo_contrato'] ?? null), 'moneda' => self::texto($cabecera['moneda'] ?? null)];
        $errores = [];
        if ($r['tipo_contrato'] !== null && ! in_array($r['tipo_contrato'], self::CONTRATOS, true)) {
            $errores['cabecera.tipo_contrato'] = 'Elige el tipo de contrato.';
        }
        if ($r['moneda'] !== null && ! isset(self::MONEDAS[$r['moneda']])) {
            $errores['cabecera.moneda'] = 'Elige la moneda: PEN o USD.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $r;
    }

    /** @return array<string, ?string> */
    private static function limpiarCabecera(array $cabecera): array
    {
        $limpia = [];
        $errores = [];
        foreach (self::CABECERA as $campo => $max) {
            $valor = self::texto($cabecera[$campo] ?? null);
            if ($valor !== null && mb_strlen($valor) > $max) {
                $errores["cabecera.$campo"] = "Máximo $max caracteres.";
            }
            $limpia[$campo] = $valor;
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $limpia;
    }

    /**
     * Revisa y completa las filas: las ordena por ítem y calcula nivel,
     * título y parciales. Los errores van como filas.N.campo («Fila N (ítem
     * X): …»), con N = posición en que llegó la fila (desde 1).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function limpiarFilas(array $filas, bool $tym): array
    {
        $errores = [];
        $limpias = [];
        $items = [];
        $centros = [];
        foreach (array_values($filas) as $i => $f) {
            $pos = $i + 1;
            $f = is_array($f) ? $f : [];
            // «fila»: el número que ve la persona (la fila del Excel); si no viene, la posición.
            $n = isset($f['fila']) && ctype_digit((string) $f['fila']) ? (int) $f['fila'] : $pos;
            // El S10 y el Excel a veces dejan un apóstrofo o acento grave delante del ítem.
            $item = preg_replace('/\s+/', '', ltrim((string) ($f['item'] ?? ''), "'`´ "));
            $donde = $item === '' ? "Fila $n" : "Fila $n (ítem $item)";
            $error = function (string $campo, string $mensaje) use (&$errores, $pos, $donde) {
                $errores["filas.$pos.$campo"] ??= "$donde: $mensaje";
            };

            if ($item === '') {
                $error('item', 'falta el ítem.');
            } elseif (! preg_match('/^\d+(\.\d+)*$/', $item) || strlen($item) > 40) {
                $error('item', 'el ítem debe ser números separados por puntos (ejemplo 01.01.02).');
            } elseif (isset($items[$item])) {
                $error('item', "el ítem está repetido (también en la fila {$items[$item]}).");
            } else {
                $items[$item] = $n;
            }

            $descripcion = self::texto($f['descripcion'] ?? null);
            if ($descripcion === null) {
                $error('descripcion', 'falta la descripción.');
            } elseif (mb_strlen($descripcion) > 500) {
                $error('descripcion', 'la descripción tiene más de 500 caracteres.');
            }

            $centro = self::texto($f['centro_costo'] ?? null);
            $centro = $centro === null ? null : mb_strtoupper($centro);
            if ($centro !== null) {
                if (mb_strlen($centro) > 20) {
                    $error('centro_costo', 'el centro de costo tiene más de 20 caracteres.');
                } elseif (isset($centros[$centro])) {
                    $error('centro_costo', "el centro de costo $centro está repetido (también en la fila {$centros[$centro]}).");
                } else {
                    $centros[$centro] = $n;
                }
            }

            $unidad = self::texto($f['unidad'] ?? null);
            if ($unidad !== null && mb_strlen($unidad) > 20) {
                $error('unidad', 'la unidad tiene más de 20 caracteres.');
            }
            $metrado = self::numero($f['metrado'] ?? null, 4, fn ($m) => $error('metrado', "el metrado $m."));
            $precio = self::numero($f['precio'] ?? null, 4, fn ($m) => $error('precio', "el precio $m."));
            $factores = array_fill_keys(self::FACTORES, null);
            if ($tym) {
                foreach (['cantidad' => 'la cantidad', 'horas' => 'las horas', 'meses' => 'los meses'] as $c => $que) {
                    $factores[$c] = self::numero($f[$c] ?? null, 4, fn ($m) => $error($c, "$que: $m."));
                }
                if ($precio !== null && $factores['cantidad'] === null) {
                    $error('cantidad', 'falta la cantidad.');
                }
                $metrado = self::metradoTym($factores);
                if ($metrado !== null && bccomp($metrado, '99999999999', 4) > 0) {
                    $error('cantidad', 'cantidad × horas × meses es demasiado grande.');
                }
            }

            $id = $f['id'] ?? null;
            if ($id !== null && $id !== '' && ! (is_int($id) || ctype_digit((string) $id))) {
                $error('id', 'partida no válida.');
            }

            $limpias[] = [
                'pos' => $pos,
                'fila' => $n,
                'id' => $id === null || $id === '' ? null : (int) $id,
                'item' => $item,
                'nivel' => substr_count($item, '.') + 1,
                'descripcion' => $descripcion,
                'centro_costo' => $centro,
                'unidad' => $unidad,
                'metrado' => $metrado,
                'precio' => $precio,
                'valoriza' => (bool) ($f['valoriza'] ?? true),
            ] + $factores;
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        // Padres y títulos.
        foreach ($limpias as &$f) {
            $padre = self::padre($f['item']);
            if ($padre !== null && ! isset($items[$padre])) {
                $errores["filas.{$f['pos']}.item"] = "Fila {$f['fila']} (ítem {$f['item']}): falta la fila de su título, el ítem $padre.";
            }
            $f['es_titulo'] = false;
        }
        unset($f);
        $titulos = [];
        foreach ($limpias as $f) {
            if (($padre = self::padre($f['item'])) !== null) {
                $titulos[$padre] = true;
            }
        }
        foreach ($limpias as &$f) {
            if (isset($titulos[$f['item']])) {
                $f['es_titulo'] = true;
                $f['valoriza'] = true;
                if ($f['unidad'] !== null || $f['metrado'] !== null || $f['precio'] !== null) {
                    $errores["filas.{$f['pos']}.unidad"] = "Fila {$f['fila']} (ítem {$f['item']}): es un título (tiene partidas debajo), no lleva unidad, metrado ni precio.";
                }
            }
        }
        unset($f);
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        usort($limpias, fn ($a, $b) => self::compararItems($a['item'], $b['item']));

        return self::conParciales($limpias);
    }

    /** cantidad × horas × meses (lo vacío no multiplica); null si todo está vacío. */
    private static function metradoTym(array $factores): ?string
    {
        $con = array_filter($factores, fn ($v) => $v !== null);

        return $con ? Apu::redondear(array_reduce($con, fn ($t, $v) => bcmul($t, $v, 12), '1'), 4) : null;
    }

    /**
     * Pone el parcial de cada fila (ya ordenadas por ítem; con item, es_titulo, metrado y precio).
     * Una partida con valoriza = false conserva su parcial, pero no suma en su título.
     *
     * @param  array<int, array<string, mixed>>  $filas
     * @return array<int, array<string, mixed>>
     */
    public static function conParciales(array $filas): array
    {
        // Parciales: las partidas, metrado × precio; los títulos, la suma de sus hijas (de abajo hacia arriba).
        $parcial = [];
        foreach ($filas as $f) {
            if (! $f['es_titulo']) {
                $parcial[$f['item']] = ($f['metrado'] === null || $f['precio'] === null)
                    ? '0.00' : bcadd(bcmul($f['metrado'], $f['precio'], 6), '0.005', 2);
            }
        }
        foreach (array_reverse($filas) as $f) {
            if ($f['es_titulo']) {
                $parcial[$f['item']] ??= '0.00';
            }
            if (($padre = self::padre($f['item'])) !== null && ($f['valoriza'] ?? true)) {
                $parcial[$padre] = bcadd($parcial[$padre] ?? '0.00', $parcial[$f['item']], 2);
            }
        }
        foreach ($filas as &$f) {
            $f['parcial'] = $parcial[$f['item']];
        }
        unset($f);

        return $filas;
    }

    /** La suma de las filas de primer nivel. */
    public static function sumar(array $filas): string
    {
        return self::total($filas);
    }

    /** Total del presupuesto: la suma de los títulos de primer nivel (y partidas sueltas de primer nivel). */
    private static function total(array $limpias): string
    {
        $total = '0.00';
        foreach ($limpias as $f) {
            if ($f['nivel'] === 1 && ($f['valoriza'] ?? true)) {
                $total = bcadd($total, $f['parcial'], 2);
            }
        }

        return $total;
    }

    /** «01.01.02» → «01.01»; «01» → null. */
    public static function padre(string $item): ?string
    {
        $pos = strrpos($item, '.');

        return $pos === false ? null : substr($item, 0, $pos);
    }

    /** Orden por niveles con números (01.2 antes que 01.10). */
    public static function compararItems(string $a, string $b): int
    {
        $pa = explode('.', $a);
        $pb = explode('.', $b);
        for ($i = 0, $n = min(count($pa), count($pb)); $i < $n; $i++) {
            $c = ((int) $pa[$i] <=> (int) $pb[$i]) ?: strcmp($pa[$i], $pb[$i]);
            if ($c !== 0) {
                return $c;
            }
        }

        return count($pa) <=> count($pb);
    }

    private static function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) $valor));

        return $t === '' ? null : $t;
    }

    /**
     * Número no negativo con hasta $decimales decimales (se redondea), como
     * texto para bcmath; null si viene vacío. Acepta número o texto con punto
     * decimal.
     */
    private static function numero(mixed $valor, int $decimales, callable $error): ?string
    {
        if ($valor === null || $valor === '' || (is_string($valor) && trim($valor) === '')) {
            return null;
        }
        if (is_float($valor) || is_int($valor)) {
            $texto = is_int($valor) ? (string) $valor : sprintf('%.10F', $valor);
        } else {
            $texto = trim((string) $valor);
        }
        if (! preg_match('/^\d+(\.\d+)?$/', $texto)) {
            $error(preg_match('/^-/', $texto) ? 'no puede ser negativo' : 'no es un número válido');

            return null;
        }
        $redondeado = bcadd($texto, '0.'.str_repeat('0', $decimales).'5', $decimales);
        if (bccomp($redondeado, '999999999999', $decimales) > 0) {
            $error('es demasiado grande');

            return null;
        }

        return $redondeado;
    }
}
