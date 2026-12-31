<?php

namespace App\Services;

use App\Models\ContratoAlquiler;
use App\Models\CuentaEmpleado;
use App\Models\Orden;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\User;
use App\Models\ValorizacionProveedor;
use App\Models\ValorizacionProveedorFlujo as Flujo;
use App\Models\ValorizacionProveedorItem;
use App\Models\ValorizacionProveedorPaso;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Valorización de equipos» (a proveedores): elaborar, enviar, aprobar, devolver y anular.
 *
 * - La elabora y la aprueba quien dice la opción A a E del proyecto. La enviada
 *   sigue con la opción que tenía, aunque el gerente la cambie después.
 * - Una sin terminar por contrato, en orden y sin cruzar periodos: así ninguna
 *   hora se paga dos veces y el acumulado siempre sale de las aprobadas.
 * - Solo el gerente anula una aprobada, y solo la última del contrato: las que
 *   siguen suman su acumulado. Se conserva, pero su número y periodo se liberan.
 * - La que observa el proveedor vuelve a quien la elabora: se corrige, se aprueba
 *   de nuevo y se le envía otra vez.
 * - La tarifa, la moneda y el IGV salen del contrato; no se digitan aquí.
 */
class ValorizacionesProveedor
{
    private const MAX_DIAS = 62;

    // ── Quién ──

    /** Papeles que esa persona cumple en el proyecto. */
    public static function papeles(CuentaEmpleado|User $actor, Proyecto $p): array
    {
        if ($actor->empresa_id === null || $actor->empresa_id !== $p->empresa_id) {
            return [];
        }
        if ($actor instanceof User) {
            return $actor->esGerente() ? [Flujo::GERENTE] : [];
        }

        return array_values(array_filter([Flujo::LOGISTICO, Flujo::CONTROL_PROYECTO, Flujo::ADMINISTRADOR],
            fn ($x) => Flujo::empleados($x, $p)->where('cuenta_empleado_id', $actor->id)->exists()));
    }

    /**
     * La ven el gerente y el administrador corporativo; el logístico y Control de proyecto, donde la elaboran.
     * El logístico, además, donde haya aprobadas: es quien las envía al proveedor.
     */
    public static function ve(CuentaEmpleado|User $actor, Proyecto $p): bool
    {
        return self::veTodas($actor, $p) || (in_array(Flujo::LOGISTICO, self::papeles($actor, $p), true) && ValorizacionProveedor::where('proyecto_id', $p->id)->where('estado', 'aprobada')->exists());
    }

    /** ¿Ve también las que todavía no se aprueban? El logístico que solo las envía al proveedor, no. */
    public static function veTodas(CuentaEmpleado|User $actor, Proyecto $p): bool
    {
        $papeles = self::papeles($actor, $p);
        if (array_intersect($papeles, [Flujo::GERENTE, Flujo::ADMINISTRADOR])) {
            return true;
        }
        if ($papeles === []) {
            return false;
        }
        $opciones = ValorizacionProveedor::where('proyecto_id', $p->id)->whereNotNull('opcion')->distinct()->pluck('opcion')->push(Flujo::opcionDe($p))->filter();

        return $opciones->contains(fn ($o) => in_array(Flujo::OPCIONES[$o]['elabora'], $papeles, true));
    }

    /** @return Collection<int, Proyecto> */
    public static function proyectos(CuentaEmpleado|User $actor): Collection
    {
        if ($actor instanceof CuentaEmpleado && ! $actor->usaModulo('logistica') && ! $actor->usaModulo('control_proyecto') && ! $actor->usaModulo('administracion')) {
            return collect(); // casi todos: sin mirar proyecto por proyecto
        }

        return Proyecto::where('empresa_id', $actor->empresa_id)->orderBy('codigo')->get()->filter(fn (Proyecto $p) => self::ve($actor, $p))->values();
    }

    private static function elabora(CuentaEmpleado|User $actor, Proyecto $p): bool
    {
        $o = Flujo::opcionDe($p);

        return $o !== null && in_array(Flujo::OPCIONES[$o]['elabora'], self::papeles($actor, $p), true);
    }

    /** Lo que espera a esa persona: por aprobar, devuelta para corregir, aprobada para enviar al proveedor, u observada por él con otra después (el gerente anula primero la que sigue). */
    public static function pendientes(CuentaEmpleado|User $actor, ?Proyecto $p = null): int
    {
        return ValorizacionProveedor::where('empresa_id', $actor->empresa_id)->where(fn ($q) => $q->whereIn('estado', ['enviada', 'devuelta'])->orWhere(fn ($x) => $x->where('estado', 'aprobada')->where(fn ($y) => $y->whereNull('correo_enviado_en')->orWhere('proveedor_respuesta', 'observada'))))->when($p, fn ($q) => $q->where('proyecto_id', $p->id))->with('proyecto')->get()
            ->filter(fn (ValorizacionProveedor $v) => $v->estado === 'devuelta' ? self::elabora($actor, $v->proyecto) : in_array($v->leToca() ?? ($v->observada() ? Flujo::GERENTE : Flujo::LOGISTICO), self::papeles($actor, $v->proyecto), true))->count();
    }

    // ── Ver ──

    public static function ver(CuentaEmpleado|User $actor, Proyecto $p): array
    {
        $opcion = Flujo::opcionDe($p);
        $elabora = self::elabora($actor, $p);
        $papeles = self::papeles($actor, $p);
        $completo = self::veTodas($actor, $p);
        $todas = ValorizacionProveedor::where('proyecto_id', $p->id)->when(! $completo, fn ($q) => $q->where('estado', 'aprobada'))->with(['contrato.items.equipo.dato', 'contrato.moneda', 'items', 'proyecto', 'ordenes.tipoOrden'])->orderByDesc('numero')->orderByDesc('id')->get()->groupBy('contrato_alquiler_id');

        return [
            'opcion' => $opcion,
            'flujo' => $opcion ? [Flujo::NOMBRES[Flujo::OPCIONES[$opcion]['elabora']], ...array_map(fn ($x) => Flujo::NOMBRES[$x], Flujo::OPCIONES[$opcion]['aprueban'])] : [],
            'puede_elaborar' => $elabora,
            'contratos' => ContratoAlquiler::where('proyecto_id', $p->id)->with('moneda')->orderByDesc('desde')->orderByDesc('id')->get()->filter(fn ($c) => $completo || $todas->has($c->id))->values()->map(function (ContratoAlquiler $c) use ($todas, $elabora, $papeles) {
                $suyas = $todas[$c->id] ?? collect();

                return $c->only(['id', 'numero', 'proveedor', 'proveedor_ruc', 'descripcion']) + ['desde' => $c->desde->toDateString(), 'hasta' => $c->hasta->toDateString(), 'simbolo' => $c->moneda->simbolo,
                    'puede_crear' => $elabora && ! $suyas->contains(fn ($v) => ! in_array($v->estado, ValorizacionProveedor::TERMINADAS, true)),
                    'valorizaciones' => $suyas->map(function (ValorizacionProveedor $v) use ($papeles) {
                        $h = $v->hoja ?? HojaValorizacionProveedor::calcular($v);

                        return ['id' => $v->id, 'numero' => $v->numero, 'desde' => $h['desde'], 'hasta' => $h['hasta'], 'estado' => $v->estado, 'estado_texto' => ValorizacionProveedor::ESTADOS[$v->estado],
                            'horas' => round(array_sum(array_column($h['equipos'], 'horas')), 2), 'pagar' => $h['pie']['actual']['pagar'],
                            'le_toca' => $v->leToca() ? Flujo::NOMBRES[$v->leToca()] : null, 'me_toca' => in_array($v->leToca(), $papeles, true),
                            'enviada_proveedor_en' => $v->correo_enviado_en?->toIso8601String(), 'respuesta' => self::respuesta($v), 'orden' => self::orden($v), 'por_resolver' => $v->observada() && in_array(Flujo::GERENTE, $papeles, true), 'por_enviar' => $v->estado === 'aprobada' && $v->correo_enviado_en === null && in_array(Flujo::LOGISTICO, $papeles, true)];
                    })->values(),
                ];
            }),
        ];
    }

    /** Una valorización: la hoja, lo digitado, su historia y lo que puede hacer esa persona. */
    public static function abrir(CuentaEmpleado|User $actor, ValorizacionProveedor $v): array
    {
        $p = $v->proyecto;
        $editar = $v->abierta() && self::elabora($actor, $p);

        return self::formulario($v) + [
            'id' => $v->id, 'version' => $v->version, 'estado' => $v->estado, 'estado_texto' => ValorizacionProveedor::ESTADOS[$v->estado], 'elaborado_nombre' => $v->elaborado_nombre,
            'le_toca' => $v->leToca() ? Flujo::NOMBRES[$v->leToca()] : null,
            'puede_editar' => $editar, 'puede_decidir' => $v->leToca() !== null && in_array($v->leToca(), self::papeles($actor, $p), true),
            'puede_anular' => $v->estado === 'aprobada' && in_array(Flujo::GERENTE, self::papeles($actor, $p), true),
            // Si ya le llegó al proveedor, hay que saberlo al anularla.
            'enviada_a' => $v->correo_enviado_en ? ['cuando' => $v->correo_enviado_en->toIso8601String(), 'destino' => $v->correo_destino] : null,
            'proveedor_envio' => $v->estado !== 'aprobada' ? null : [
                'puede' => in_array(Flujo::LOGISTICO, self::papeles($actor, $p), true), 'correo' => self::correoProveedor($v),
                'enviado_en' => $v->correo_enviado_en?->toIso8601String(), 'destino' => $v->correo_destino, 'por' => $v->correo_enviado_por, 'error' => $v->correo_error,
            ],
            'respuesta' => self::respuesta($v),
            'orden' => self::orden($v),
            // Lo que observó el proveedor ya va en «respuesta».
            'motivo' => in_array($v->estado, ['devuelta', 'anulada'], true) && $v->pasos->last()?->accion !== 'observo' ? $v->pasos->last()?->motivo : null,
            'pasos' => $v->pasos->map(fn (ValorizacionProveedorPaso $x) => ['papel' => Flujo::NOMBRES[$x->papel] ?? 'Proveedor', 'accion' => ValorizacionProveedorPaso::ACCIONES[$x->accion], 'nombre' => $x->nombre, 'motivo' => $x->motivo, 'cuando' => $x->created_at->toIso8601String()]),
        ];
    }

    /** Lo que respondió el proveedor en su portal. */
    private static function respuesta(ValorizacionProveedor $v): ?array
    {
        return $v->proveedor_respuesta === null ? null : ['es' => $v->proveedor_respuesta, 'comentario' => $v->proveedor_comentario, 'cuando' => $v->proveedor_respondio_en->toIso8601String()];
    }

    /** La orden de servicio que Logística generó con ella, si no se anuló. */
    private static function orden(ValorizacionProveedor $v): ?array
    {
        $o = $v->ordenes->where('estado', '<>', Orden::ANULADA)->first();

        return $o ? ['numero' => $o->numeroConTipo(), 'estado' => $o->estado, 'estado_texto' => Orden::ESTADOS[$o->estado]] : null;
    }

    /** Lo que se necesita para empezar una nueva de ese contrato, con el periodo que sigue. */
    public static function nueva(CuentaEmpleado|User $actor, Proyecto $p, int $contratoId): array
    {
        self::exigirElabora($actor, $p);
        $c = self::contrato($p, $contratoId);
        $ultima = self::ultima($c, null);
        $hoy = ActividadesControl::hoy();
        if ($copia = self::copiaDeAnulada($p, $c, $ultima, $hoy)) {
            return $copia;
        }
        $v = new ValorizacionProveedor(['numero' => ($ultima?->numero ?? 0) + 1, 'fecha' => $hoy, 'adelanto' => 0, 'amortizacion' => 0, 'anterior_adelanto' => 0, 'anterior_amortizacion' => 0]);
        $desde = $ultima ? $ultima->hasta->copy()->addDay() : $c->desde;
        if ($desde->gt($c->hasta)) {
            self::error('desde', 'El contrato venció el '.$c->hasta->format('d/m/Y').' y ya está valorizado hasta ese día. Para seguir, hay que ampliar su vigencia en «Contratos de alquiler».');
        }
        // Un mes desde la última; en la primera, el mes que terminaría hoy.
        if (! $ultima) {
            $mes = CarbonImmutable::parse($hoy)->subMonthNoOverflow()->addDay();
            $desde = $mes->gt($c->desde) && $mes->lte($c->hasta) ? $mes : $c->desde;
        }
        $v->desde = $desde->toDateString();
        $hasta = $desde->copy()->addMonthNoOverflow()->subDay()->min($c->hasta)->toDateString();
        // La primera termina hoy como máximo: así ya se puede enviar.
        $v->hasta = ! $ultima && $hoy >= $v->desde->toDateString() ? min($hasta, $hoy) : $hasta;

        return self::formulario(self::unir($v, $p, $c, collect()));
    }

    /** Si la que seguía se anuló, se empieza con lo que tenía digitado; la tarifa sale del contrato de hoy. */
    private static function copiaDeAnulada(Proyecto $p, ContratoAlquiler $c, ?ValorizacionProveedor $ultima, string $hoy): ?array
    {
        $a = ValorizacionProveedor::where('contrato_alquiler_id', $c->id)->where('estado', 'anulada')->when($ultima, fn ($q) => $q->where('numero', '>', $ultima->numero))->with(['items', 'pasos'])->orderBy('numero')->orderByDesc('id')->first();
        if (! $a) {
            return null;
        }
        $v = new ValorizacionProveedor(['fecha' => $hoy, 'numero' => $ultima ? $ultima->numero + 1 : $a->numero] + $a->only($a->getFillable()));

        return ['copiada' => ['numero' => $a->numero, 'motivo' => $a->pasos->last()->motivo, 'observacion' => $a->proveedor_respuesta === 'observada' ? $a->proveedor_comentario : null]] + self::formulario(self::unir($v, $p, $c, $a->items));
    }

    // ── Guardar ──

    /** Calcula sin guardar, mientras se digita. */
    public static function calcular(CuentaEmpleado|User $actor, Proyecto $p, array $d): array
    {
        self::exigirElabora($actor, $p);
        $c = self::contrato($p, $d['contrato_id'] ?? null);
        $antes = is_numeric($d['id'] ?? null) ? ValorizacionProveedor::where('contrato_alquiler_id', $c->id)->find((int) $d['id']) : null;

        return ['hoja' => self::armar($p, $c, $antes, $d, false)[1]];
    }

    public static function guardar(CuentaEmpleado|User $actor, Proyecto $p, ?int $id, array $d): ValorizacionProveedor
    {
        self::exigirElabora($actor, $p);

        return DB::transaction(function () use ($actor, $p, $id, $d) {
            $antes = $id === null ? null : self::buscar($p, $id, $d['version'] ?? '');
            $c = self::contrato($p, $antes?->contrato_alquiler_id ?? $d['contrato_id'] ?? null, true);
            if ($antes && ! $antes->abierta()) {
                abort(409, 'Esta valorización ya se envió: no se puede cambiar.');
            }
            if (! $antes && ValorizacionProveedor::where('contrato_alquiler_id', $c->id)->whereNotIn('estado', ValorizacionProveedor::TERMINADAS)->exists()) {
                abort(409, 'Este contrato ya tiene una valorización sin terminar. Vuelve a abrir la página.');
            }
            [$armada, , $items] = self::armar($p, $c, $antes, $d);
            $v = $antes ?? new ValorizacionProveedor;
            $v->fill($armada->only($armada->getFillable()));
            $v->empresa_id = $p->empresa_id;
            $v->proyecto_id = $p->id;
            $v->contrato_alquiler_id = $c->id;
            $v->elaborado_nombre = self::nombre($actor);
            $v->version = $v->exists ? $v->version + 1 : 1;
            $v->save();
            foreach ($items as $i) {
                $v->items()->updateOrCreate(['contrato_alquiler_item_id' => $i['contrato_alquiler_item_id']], $i);
            }

            return $v->refresh();
        });
    }

    public static function quitar(CuentaEmpleado|User $actor, Proyecto $p, int $id, mixed $version): void
    {
        self::exigirElabora($actor, $p);
        DB::transaction(function () use ($p, $id, $version) {
            self::contrato($p, ValorizacionProveedor::where('proyecto_id', $p->id)->whereKey($id)->value('contrato_alquiler_id'), true);
            $v = self::buscar($p, $id, $version);
            abort_unless($v->abierta(), 409, 'Esta valorización ya se envió: no se puede borrar.');
            abort_if($v->proveedor_respuesta !== null, 409, 'El proveedor ya la vio y la observó: no se puede borrar. Corrígela y envíala.');
            $contrato = $v->contrato_alquiler_id;
            $v->delete();
            self::reabrirObservada($contrato);
        });
    }

    // ── Enviar y decidir ──

    public static function enviar(CuentaEmpleado|User $actor, Proyecto $p, int $id, mixed $version): ValorizacionProveedor
    {
        self::exigirElabora($actor, $p);

        return DB::transaction(function () use ($actor, $p, $id, $version) {
            $v = self::buscar($p, $id, $version);
            abort_unless($v->abierta(), 409, 'Esta valorización ya se envió.');
            self::contrato($p, $v->contrato_alquiler_id, true);
            if ($v->hasta->toDateString() > ActividadesControl::hoy()) {
                self::error('hasta', 'El periodo todavía no termina: se puede enviar desde el '.$v->hasta->format('d/m/Y').', o elige un periodo más corto.');
            }
            // El contrato pudo cambiar desde que se guardó: se revisa de nuevo.
            [, $hoja] = self::armar($p, $v->contrato, $v, self::formulario($v));
            if ($hoja['pie']['actual']['pagar'] <= 0) {
                self::error('hoja', 'El total a pagar es cero: no hay nada que enviar. Revisa el periodo y que los partes estén aprobados.');
            }
            $opcion = Flujo::opcionDe($p);
            foreach (Flujo::OPCIONES[$opcion]['aprueban'] as $papel) {
                if (Flujo::personas($papel, $p)->isEmpty()) {
                    self::error('hoja', 'Nadie puede aprobarla como '.Flujo::NOMBRES[$papel].': falta una persona con acceso.');
                }
            }
            $v->forceFill(['hoja' => $hoja, 'estado' => 'enviada', 'opcion' => $opcion, 'paso' => 0, 'version' => $v->version + 1, 'elaborado_nombre' => self::nombre($actor)])->save();
            $v->pasos()->create(['papel' => Flujo::OPCIONES[$opcion]['elabora'], 'accion' => 'envio', 'nombre' => self::nombre($actor)]);

            return $v->refresh();
        });
    }

    public static function aprobar(CuentaEmpleado|User $actor, Proyecto $p, int $id, mixed $version): ValorizacionProveedor
    {
        return DB::transaction(function () use ($actor, $p, $id, $version) {
            $v = self::decidir($actor, $p, $id, $version);
            // Si un parte se corrigió o se aprobó después de enviarla, las horas ya no son esas.
            $llaves = ['item_id', 'inicial', 'final', 'horometro', 'sistema', 'partes'];
            $enviados = array_column($v->hoja['equipos'], 'item_id');
            $de = fn (array $h) => collect($h['equipos'])->whereIn('item_id', $enviados)->map(fn ($e) => array_intersect_key($e, array_flip($llaves)))->values()->all();
            if ($de(HojaValorizacionProveedor::calcular($v)) != $de($v->hoja)) {
                self::error('hoja', 'Los partes diarios del periodo cambiaron después de enviarla. Devuélvela para que se calcule de nuevo.');
            }
            $papel = $v->leToca();
            $v->paso++;
            if ($v->paso >= count(Flujo::OPCIONES[$v->opcion]['aprueban'])) {
                $v->estado = 'aprobada';
                $v->aprobada_en = now();
            }
            $v->version++;
            $v->save();
            $v->pasos()->create(['papel' => $papel, 'accion' => 'aprobo', 'nombre' => self::nombre($actor)]);

            return $v->refresh();
        });
    }

    public static function devolver(CuentaEmpleado|User $actor, Proyecto $p, int $id, mixed $version, mixed $motivo): ValorizacionProveedor
    {
        $motivo = self::motivo($motivo, 'Escribe por qué la devuelves.');

        return DB::transaction(function () use ($actor, $p, $id, $version, $motivo) {
            $v = self::decidir($actor, $p, $id, $version);
            $papel = $v->leToca();
            $v->forceFill(['estado' => 'devuelta', 'hoja' => null, 'paso' => 0, 'version' => $v->version + 1])->save();
            $v->pasos()->create(['papel' => $papel, 'accion' => 'devolvio', 'nombre' => self::nombre($actor), 'motivo' => $motivo]);

            return $v->refresh();
        });
    }

    /**
     * Si la última del contrato está observada por el proveedor, vuelve a quien la
     * elabora para corregirla. Con otra después no se puede: su acumulado la cuenta.
     * Se llama con el contrato bloqueado.
     */
    public static function reabrirObservada(int $contratoId): void
    {
        $v = ValorizacionProveedor::where('contrato_alquiler_id', $contratoId)->where('estado', '!=', 'anulada')->orderByDesc('numero')->lockForUpdate()->first();
        if (! $v?->observada()) {
            return;
        }
        $v->forceFill(['estado' => 'devuelta', 'hoja' => null, 'paso' => 0, 'aprobada_en' => null, 'correo_enviado_en' => null, 'correo_destino' => null, 'correo_enviado_por' => null, 'correo_error' => null, 'version' => $v->version + 1])->save();
    }

    /** El gerente deja sin efecto una aprobada, para corregirla y volver a hacerla. */
    public static function anular(CuentaEmpleado|User $actor, Proyecto $p, int $id, mixed $version, mixed $motivo): ValorizacionProveedor
    {
        abort_unless(in_array(Flujo::GERENTE, self::papeles($actor, $p), true), 403, 'La anula el gerente.');
        $motivo = self::motivo($motivo, 'Escribe por qué la anulas.');

        return DB::transaction(function () use ($actor, $p, $id, $version, $motivo) {
            // Primero el contrato, como al guardar: que nadie empiece la siguiente mientras se anula.
            self::contrato($p, ValorizacionProveedor::where('proyecto_id', $p->id)->whereKey($id)->value('contrato_alquiler_id'), true);
            $v = self::buscar($p, $id, $version);
            abort_unless($v->estado === 'aprobada', 409, 'Solo se anula una valorización aprobada.');
            $orden = $v->ordenes()->where('estado', '<>', Orden::ANULADA)->with('tipoOrden')->first();
            abort_if($orden !== null, 409, 'Ya tiene la orden '.$orden?->numeroConTipo().'. Primero Logística debe anular esa orden.');
            $sigue = ValorizacionProveedor::where('contrato_alquiler_id', $v->contrato_alquiler_id)->where('estado', '!=', 'anulada')->whereKeyNot($v->id)->where('numero', '>', $v->numero)->orderByDesc('numero')->first();
            abort_if($sigue !== null, 409, $sigue?->estado === 'aprobada' ? "Primero hay que anular la n.º {$sigue->numero}: su acumulado cuenta esta." : "Ya se empezó la n.º {$sigue?->numero}, y su acumulado cuenta esta. Quien la elabora debe borrarla primero".($sigue?->estado === 'enviada' ? ', después de que se la devuelvan.' : '.'));
            $v->forceFill(['estado' => 'anulada', 'version' => $v->version + 1])->save();
            $v->pasos()->create(['papel' => Flujo::GERENTE, 'accion' => 'anulo', 'nombre' => self::nombre($actor), 'motivo' => $motivo]);
            self::reabrirObservada($v->contrato_alquiler_id);

            return $v->refresh();
        });
    }

    private static function motivo(mixed $texto, string $falta): string
    {
        $t = MasterEquipos::texto($texto);
        if ($t === null || mb_strlen($t) > 500) {
            self::error('motivo', $t === null ? $falta : 'Máximo 500 letras.');
        }

        return $t;
    }

    /** El logístico le manda al proveedor el PDF de la aprobada, al correo que tiene registrado. Se puede volver a enviar. */
    public static function enviarProveedor(CuentaEmpleado|User $actor, Proyecto $p, int $id): ValorizacionProveedor
    {
        abort_unless(in_array(Flujo::LOGISTICO, self::papeles($actor, $p), true), 403, 'La envía al proveedor el logístico.');
        $v = self::buscar($p, $id);
        abort_unless($v->estado === 'aprobada', 409, 'Solo se envía al proveedor una valorización aprobada.');
        $destino = self::correoProveedor($v);
        $error = $destino === null ? 'El proveedor no tiene un correo válido: corrígelo en «Relación de proveedores».'
            : app(CorreoEmpresa::class)->enviarValorizacionEquipos($v, $destino, app(ValorizacionProveedorDocumento::class)->archivoPdf($v));
        // El correo tarda: si mientras tanto el proveedor la observó o el gerente la anuló, eso vale.
        abort_if($v->refresh()->estado !== 'aprobada', 409, 'La valorización cambió mientras se enviaba. Vuelve a abrirla.');
        $v->forceFill($error === null
            ? ['correo_enviado_en' => now(), 'correo_destino' => $destino, 'correo_enviado_por' => mb_substr((string) self::nombre($actor), 0, 200), 'correo_error' => null]
                // La corregida se responde de nuevo; lo que había observado queda en la historia.
                + ($v->correo_enviado_en === null ? ['proveedor_respuesta' => null, 'proveedor_comentario' => null, 'proveedor_respondio_en' => null] : [])
            : ['correo_error' => mb_substr($error, 0, 300)])->save();
        if ($error !== null) {
            self::error('correo', $error);
        }

        return $v->refresh();
    }

    /** El correo con el que se registró el proveedor; si no está registrado, el del máster de equipos. */
    private static function correoProveedor(ValorizacionProveedor $v): ?string
    {
        $ruc = $v->contrato->proveedor_ruc;
        $correos = [$ruc ? Proveedor::where('empresa_id', $v->empresa_id)->where('ruc', $ruc)->value('correo') : null, ...$v->contrato->items->pluck('equipo.proveedor_correo')];

        return collect($correos)->first(fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL) !== false);
    }

    private static function decidir(CuentaEmpleado|User $actor, Proyecto $p, int $id, mixed $version): ValorizacionProveedor
    {
        $v = self::buscar($p, $id, $version);
        abort_unless($v->estado === 'enviada', 409, 'Esta valorización ya no está por aprobar.');
        abort_unless(in_array($v->leToca(), self::papeles($actor, $p), true), 403, 'Ahora le toca a: '.Flujo::NOMBRES[$v->leToca()].'.');

        return $v;
    }

    // ── Ayudas ──

    private static function formulario(ValorizacionProveedor $v): array
    {
        $c = $v->contrato;

        return [
            'contrato_id' => $c->id, 'numero' => $v->numero, 'fecha' => $v->fecha->toDateString(), 'desde' => $v->desde->toDateString(), 'hasta' => $v->hasta->toDateString(),
            'adelanto' => $v->adelanto, 'amortizacion' => $v->amortizacion, 'anterior_adelanto' => $v->anterior_adelanto, 'anterior_amortizacion' => $v->anterior_amortizacion,
            // Solo la primera del contrato lleva su número y lo cobrado antes de usar el sistema.
            'primera' => self::ultima($c, $v->id) === null,
            'items' => $c->items->map(fn ($i) => ['item_id' => $i->id] + array_merge(array_fill_keys(ValorizacionProveedorItem::CAMPOS, null), $v->items->firstWhere('contrato_alquiler_item_id', $i->id)?->only(ValorizacionProveedorItem::CAMPOS) ?? []))->values()->all(),
            'hoja' => $v->hoja ?? HojaValorizacionProveedor::calcular($v),
        ];
    }

    /**
     * Revisa lo digitado y calcula. Si no es estricto (mientras se digita), una
     * consideración a medio llenar todavía no cuenta ni da error.
     *
     * @return array{0: ValorizacionProveedor, 1: array, 2: list<array>}
     */
    private static function armar(Proyecto $p, ContratoAlquiler $c, ?ValorizacionProveedor $antes, array $d, bool $estricto = true): array
    {
        $err = [];
        $num = function (mixed $x, string $campo, float $max, mixed $vacio = 0) use (&$err) {
            $t = MasterEquipos::texto($x);
            if ($t === null) {
                return $vacio;
            }
            if (! preg_match('/^\d+(\.\d{1,2})?$/', $t) || (float) $t > $max) {
                $err[$campo] = preg_match('/^\d+(\.\d{1,2})?$/', $t) ? 'Máximo '.number_format($max, 2).'.' : 'Escribe un número con hasta dos decimales.';

                return $vacio;
            }

            return (float) $t;
        };
        $ultima = self::ultima($c, $antes?->id);
        $r = ['desde' => MasterEquipos::fecha($d['desde'] ?? null), 'hasta' => MasterEquipos::fecha($d['hasta'] ?? null), 'fecha' => MasterEquipos::fecha($d['fecha'] ?? null)];
        $dia = fn ($f) => $f->format('d/m/Y');
        $err += array_filter([
            'fecha' => $r['fecha'] === null ? 'Elige la fecha.' : null,
            'desde' => match (true) {
                $r['desde'] === null || $r['hasta'] === null => 'Elige desde y hasta qué fecha.',
                $r['desde'] > $r['hasta'] => 'La primera fecha debe ser antes que la segunda.',
                (strtotime($r['hasta']) - strtotime($r['desde'])) / 86400 >= self::MAX_DIAS => 'Máximo '.self::MAX_DIAS.' días.',
                $r['desde'] < $c->desde->toDateString() || $r['hasta'] > $c->hasta->toDateString() => "El contrato rige del {$dia($c->desde)} al {$dia($c->hasta)}. Elige un periodo dentro de esas fechas o amplía su vigencia en «Contratos de alquiler».",
                $ultima && $r['desde'] <= $ultima->hasta->toDateString() => "La valorización n.º {$ultima->numero} llega hasta el {$dia($ultima->hasta)}: esta debe empezar después.",
                default => null,
            },
        ]);
        if ($ultima) {
            $r['numero'] = $ultima->numero + 1;
        } else {
            $n = MasterEquipos::texto($d['numero'] ?? null);
            if ($n === null || ! preg_match('/^\d{1,4}$/', $n) || (int) $n < 1) {
                $err['numero'] = 'Escribe el número de la valorización.';
            }
            $r['numero'] = (int) $n;
        }
        $tope = 999999999;
        $r['adelanto'] = $num($d['adelanto'] ?? null, 'adelanto', $tope);
        $r['amortizacion'] = $num($d['amortizacion'] ?? null, 'amortizacion', $tope);
        $r['anterior_adelanto'] = $ultima ? 0 : $num($d['anterior_adelanto'] ?? null, 'anterior_adelanto', $tope);
        $r['anterior_amortizacion'] = $ultima ? 0 : $num($d['anterior_amortizacion'] ?? null, 'anterior_amortizacion', $tope);

        $filas = collect(is_array($d['items'] ?? null) ? $d['items'] : [])->filter(fn ($f) => is_array($f) && is_scalar($f['item_id'] ?? null))->keyBy('item_id');
        $items = [];
        foreach ($c->items as $k => $i) {
            $f = $filas[$i->id] ?? [];
            $obs = MasterEquipos::texto($f['observacion'] ?? null);
            if ($obs !== null && mb_strlen($obs) > 500) {
                $err["items.$k.observacion"] = 'Máximo 500 letras.';
            }
            $items[] = ['contrato_alquiler_item_id' => $i->id, 'dias_no_disponibles' => $num($f['dias_no_disponibles'] ?? null, "items.$k.dias_no_disponibles", self::MAX_DIAS), 'observacion' => $obs, 'consideraciones' => self::consideraciones($f['consideraciones'] ?? null, "items.$k.consideraciones", $num, $err, $estricto)]
                + collect(['calentamiento', 'mantenimiento', 'horas_pagadas', 'horas_minimas_pagar'])->mapWithKeys(fn ($x) => [$x => $num($f[$x] ?? null, "items.$k.$x", 9999, null)])->all()
                + ['anterior_horas' => $ultima ? 0 : $num($f['anterior_horas'] ?? null, "items.$k.anterior_horas", 999999), 'anterior_monto' => $ultima ? 0 : $num($f['anterior_monto'] ?? null, "items.$k.anterior_monto", $tope)];
        }
        if ($err !== []) {
            throw ValidationException::withMessages($err);
        }

        $v = self::unir(new ValorizacionProveedor($r), $p, $c, collect($items)->map(fn ($i) => new ValorizacionProveedorItem($i)));
        $v->id = $antes?->id;
        $hoja = HojaValorizacionProveedor::calcular($v);
        foreach ($hoja['equipos'] as $k => $e) {
            if ($e['dias_disponibles'] < 0) {
                $err["items.$k.dias_no_disponibles"] = "El periodo tiene {$e['dias']} días.";
            }
            if ($e['trabajadas'] < 0) {
                $err["items.$k.calentamiento"] = 'Se descuentan más horas de las que marcó el horómetro ('.number_format($e['horometro'], 2).').';
            } elseif ($e['neto'] < 0) {
                $err["items.$k.consideraciones"] = 'Se descuenta más de lo que se paga por este equipo.';
            }
        }
        $a = $hoja['pie']['acumulado'];
        if ($r['adelanto'] > 0 && $a['adelanto'] > (float) $c->adelanto) {
            $err['adelanto'] = 'El adelanto acumulado ('.number_format($a['adelanto'], 2).') pasa del acordado en el contrato ('.number_format((float) $c->adelanto, 2).').';
        }
        if ($a['amortizacion'] > $a['adelanto']) {
            $err['amortizacion'] = 'Se amortiza más ('.number_format($a['amortizacion'], 2).') de lo que se adelantó ('.number_format($a['adelanto'], 2).').';
        } elseif ($r['amortizacion'] > 0 && $hoja['pie']['actual']['facturar'] < 0) {
            $err['amortizacion'] = 'El total a facturar queda en negativo.';
        }
        if ($err !== []) {
            throw ValidationException::withMessages($err);
        }

        return [$v, $hoja, $items];
    }

    /** Otras consideraciones de un equipo. Las filas vacías no cuentan. @return list<array{tipo: string, descripcion: string, cantidad: float}> */
    private static function consideraciones(mixed $filas, string $campo, callable $num, array &$err, bool $estricto): array
    {
        $r = [];
        foreach (is_array($filas) ? array_values($filas) : [] as $n => $f) {
            $f = is_array($f) ? $f : [];
            $tipo = $f['tipo'] ?? null;
            $texto = MasterEquipos::texto($f['descripcion'] ?? null);
            $cantidad = $num($f['cantidad'] ?? null, "$campo.$n.cantidad", 9999999, null);
            if (isset($err["$campo.$n.cantidad"]) || ($texto === null && $cantidad === null)) {
                continue;
            }
            $falta = array_filter([
                'tipo' => is_string($tipo) && isset(ValorizacionProveedorItem::CONSIDERACIONES[$tipo]) ? null : 'Elige el tipo.',
                'descripcion' => $texto === null ? 'Escribe el motivo.' : (mb_strlen($texto) > 150 ? 'Máximo 150 letras.' : null),
                'cantidad' => $cantidad === null || $cantidad == 0 ? 'Escribe la cantidad.' : null,
            ]);
            if ($falta === []) {
                $r[] = ['tipo' => $tipo, 'descripcion' => $texto, 'cantidad' => $cantidad];
            } elseif ($estricto) {
                foreach ($falta as $k => $t) {
                    $err["$campo.$n.$k"] = $t;
                }
            }
        }
        if (count($r) > ValorizacionProveedorItem::MAX_CONSIDERACIONES) {
            $err[$campo] = 'Máximo '.ValorizacionProveedorItem::MAX_CONSIDERACIONES.' consideraciones por equipo.';
        }

        return $r;
    }

    /** Pone en la valorización sus datos relacionados sin guardarla. */
    private static function unir(ValorizacionProveedor $v, Proyecto $p, ContratoAlquiler $c, Collection $items): ValorizacionProveedor
    {
        $v->contrato_alquiler_id = $c->id;

        return $v->setRelation('contrato', $c)->setRelation('proyecto', $p)->setRelation('items', $items);
    }

    /** La última aprobada del contrato (sin contar esa). */
    private static function ultima(ContratoAlquiler $c, ?int $sin): ?ValorizacionProveedor
    {
        return ValorizacionProveedor::where('contrato_alquiler_id', $c->id)->where('estado', 'aprobada')->whereKeyNot($sin ?? 0)->orderByDesc('numero')->first();
    }

    private static function contrato(Proyecto $p, mixed $id, bool $bloquear = false): ContratoAlquiler
    {
        return ContratoAlquiler::where('proyecto_id', $p->id)->when($bloquear, fn ($q) => $q->lockForUpdate())->with(['items.equipo.dato', 'moneda'])->find(is_numeric($id) ? (int) $id : 0) ?? abort(404, 'Ese contrato ya no existe.');
    }

    public static function buscar(Proyecto $p, int $id, mixed $version = null): ValorizacionProveedor
    {
        $v = ValorizacionProveedor::where('proyecto_id', $p->id)->when($version !== null, fn ($q) => $q->lockForUpdate())->with(['contrato.items.equipo.dato', 'contrato.moneda', 'items', 'proyecto', 'pasos'])->find($id) ?? abort(404, 'Esa valorización ya no existe.');
        abort_if($version !== null && (! is_scalar($version) || (string) $v->version !== (string) $version), 409, 'Alguien cambió esta valorización mientras la tenías abierta. Vuelve a abrirla.');

        return $v;
    }

    private static function exigirElabora(CuentaEmpleado|User $actor, Proyecto $p): void
    {
        abort_if(Flujo::opcionDe($p) === null, 409, 'El gerente todavía no elige quién elabora y aprueba en este proyecto («Quién aprueba» › «Valorización a proveedores»).');
        abort_unless(self::elabora($actor, $p), 403, 'La elabora: '.Flujo::NOMBRES[Flujo::OPCIONES[Flujo::opcionDe($p)]['elabora']].'.');
    }

    private static function nombre(CuentaEmpleado|User $actor): string
    {
        return $actor instanceof User ? $actor->name : $actor->empleadosActivos()->value('nombre_completo');
    }

    private static function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
