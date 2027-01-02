<?php

namespace App\Services;

use App\Models\Comprobante;
use App\Models\CondicionPago;
use App\Models\CuentaEmpleado;
use App\Models\EnvioAlmacen;
use App\Models\Orden;
use App\Models\PagoProveedor;
use App\Models\ProgramacionPago;
use App\Models\Requerimiento;
use App\Models\TipoComprobante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Programar pagos» de Logística: los comprobantes que enviaron los
 * proveedores y todavía no se pagan. Solo se programa lo que aprobó el
 * administrador corporativo (RevisionComprobantes), una vez por comprobante.
 * El vencimiento corre desde la emisión, con los días de la condición de
 * pago de la orden. Lo que ya pagó Tesorería (PagosTesoreria) sale de la lista.
 */
class PagosProveedores
{
    /** Situación de cada comprobante => cómo se lee. */
    public const SITUACIONES = ['por_revisar' => 'Por revisar', 'por_programar' => 'Por programar', 'programado' => 'Programado', 'rechazada' => 'Rechazada'];

    /** Días antes del vencimiento en que ya se avisa. */
    public const AVISO = 7;

    public static function lista(int $empresaId, string $buscar = ''): array
    {
        // Primero lo que vence antes.
        $filas = self::filas(self::base($empresaId)->whereDoesntHave('programacion', fn ($q) => $q->whereNotNull('pagado_en'))->get(), $empresaId, $buscar)
            ->sortBy([['vencimiento', 'asc'], ['id', 'asc']])->values();

        return ['data' => $filas, 'conteo' => $filas->countBy('situacion'), 'totales' => self::totales($filas), 'hoy' => self::hoy(), 'aviso' => self::AVISO];
    }

    /** Los comprobantes que enviaron los proveedores, con todo lo que usa cada fila. */
    public static function base(int $empresaId): Builder
    {
        return Comprobante::where('empresa_id', $empresaId)->where('estado', Comprobante::ENVIADO)
            ->with(['proveedor:id,codigo,ruc,razon_social', 'moneda:id,codigo,simbolo', 'programacion', 'pagos.cuentaEmpresa',
                'orden' => fn ($q) => $q->with(['tipoOrden:id,nombre,abreviatura', 'requerimiento:id,correlativo,codigo_area,anio,area_nombre', 'valorizacion:id,numero', 'valorizacionAlimentacion:id,numero', 'valorizacionHospedaje:id,numero', 'proyecto:id,codigo,nombre', 'envioAlmacen', 'enviosAlmacen', 'items'])]);
    }

    public static function filas(Collection $todas, int $empresaId, string $buscar): Collection
    {
        $dias = CondicionPago::where('empresa_id', $empresaId)->pluck('dias', 'id');
        $texto = mb_strtoupper(trim($buscar));

        return $todas->map(fn (Comprobante $c) => self::fila($c, $dias))
            ->filter(fn ($f) => $texto === '' || collect([$f['registro'], $f['serie'].'-'.$f['numero'], $f['orden']['numero'], $f['origen'], $f['proveedor'], $f['ruc'], $f['proyecto'], $f['glosa_completa'], $f['programacion']['numero'] ?? '', $f['pagos']['proveedor']['operacion'] ?? '', $f['pagos']['detraccion']['operacion'] ?? ''])->contains(fn ($x) => str_contains(mb_strtoupper((string) $x), $texto)));
    }

    /** Para filtrar por tipo de comprobante: los activos y los que ya se usaron (aunque se desactivaran o cambiaran de nombre). */
    public static function tiposComprobante(int $empresaId): Collection
    {
        return TipoComprobante::where('empresa_id', $empresaId)->where('activo', true)->orderBy('id')->pluck('nombre')
            ->concat(Comprobante::where('empresa_id', $empresaId)->where('estado', Comprobante::ENVIADO)->distinct()->orderBy('tipo_comprobante')->pluck('tipo_comprobante'))->unique()->values();
    }

    public static function programar(CuentaEmpleado $cuenta, int $id, string $fecha): array
    {
        $quien = $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', 'logistica'))->orderBy('id')->firstOrFail();
        if ($fecha < self::hoy()) {
            throw ValidationException::withMessages(['fecha' => ['La fecha de pago no puede ser anterior a hoy.']]);
        }
        $c = DB::transaction(function () use ($cuenta, $id, $fecha, $quien) {
            $c = self::buscar($cuenta->empresa_id, $id, true);
            abort_unless($c->estado === Comprobante::ENVIADO, 409, 'El proveedor anuló este comprobante.');
            abort_unless($c->revision === Comprobante::APROBADA, 409, $c->revision === Comprobante::RECHAZADA ? 'El administrador rechazó este comprobante: no se programa.' : 'Falta que el administrador corporativo apruebe este comprobante.');
            $p = $c->programacion ?? new ProgramacionPago;
            if (! $p->exists) {
                $anio = (int) substr(self::hoy(), 0, 4);
                $p->forceFill(['empresa_id' => $c->empresa_id, 'comprobante_id' => $c->id, 'anio' => $anio, 'correlativo' => ProgramacionPago::siguienteCorrelativo($c->empresa_id, $anio), 'vencimiento' => self::vencimiento($c, self::diasDe($c->orden))]);
            }
            abort_if($c->pagos->isNotEmpty(), 409, 'Tesorería ya registró un pago de este comprobante.');
            abort_if($p->reprogramada_para !== null, 409, 'Tesorería ya reprogramó este pago: la fecha la cambia Tesorería.');
            // Cambiar la fecha no cambia el número.
            $p->forceFill(['fecha' => $fecha, 'programado_por' => $quien->id, 'programado_nombre' => $quien->nombre_completo])->save();

            return $c;
        });

        return self::una($c->id);
    }

    /** Logística escribe la glosa a su gusto, también si ya se pagó (es solo el texto); vacía (o igual a la de la orden) vuelve a salir la de la orden. */
    public static function glosa(int $empresaId, int $id, string $texto): array
    {
        DB::transaction(function () use ($empresaId, $id, $texto) {
            $c = self::buscar($empresaId, $id, true);
            abort_unless($c->estado === Comprobante::ENVIADO, 409, 'El proveedor anuló este comprobante.');
            $texto = trim(preg_replace('/\s+/u', ' ', $texto));
            // La de la orden puede ser más larga (muchos productos): esa no se guarda, sale sola.
            $propia = $texto !== '' && $texto !== trim(preg_replace('/\s+/u', ' ', (string) $c->orden->glosa(null)));
            if ($propia && mb_strlen($texto) > 200) {
                throw ValidationException::withMessages(['glosa' => ['La glosa va hasta 200 letras.']]);
            }
            $c->forceFill(['glosa' => $propia ? $texto : null])->save();
        });

        return self::una($id);
    }

    /** Deja el comprobante otra vez por programar; su número no se vuelve a usar si ya hay otro después. */
    public static function quitar(int $empresaId, int $id): array
    {
        DB::transaction(function () use ($empresaId, $id) {
            $c = self::buscar($empresaId, $id, true);
            abort_unless($c->programacion !== null, 409, 'Este comprobante no tiene su pago programado.');
            abort_if($c->pagos->isNotEmpty(), 409, 'Tesorería ya registró un pago de este comprobante.');
            $c->programacion->delete();
        });

        return self::una($id);
    }

    public static function buscar(int $empresaId, int $id, bool $bloquear = false): Comprobante
    {
        return Comprobante::where('empresa_id', $empresaId)->where('estado', '<>', Comprobante::BORRADOR)->when($bloquear, fn ($q) => $q->lockForUpdate())->find($id) ?? abort(404, 'Ese comprobante no existe.');
    }

    public static function una(int $id): array
    {
        $c = Comprobante::findOrFail($id);

        return self::fila($c, CondicionPago::where('empresa_id', $c->empresa_id)->pluck('dias', 'id'));
    }

    private static function fila(Comprobante $c, Collection $dias): array
    {
        $o = $c->orden;
        $p = $c->programacion;
        $pago = fn (string $tipo) => ($x = $c->pagoVigente($tipo)) ? ['fecha' => $x->fecha->toDateString(), 'monto' => (float) $x->monto, 'banco' => $x->banco, 'cuenta' => $x->cuenta, 'operacion' => $x->operacion, 'sale_de' => $x->cuentaEmpresa?->corta, 'por' => $x->registrado_nombre] : null;
        $pagos = ['proveedor' => $pago(PagoProveedor::PROVEEDOR), 'detraccion' => $pago(PagoProveedor::DETRACCION)];
        $credito = (int) ($dias[$o->condicion_pago_id] ?? 0);
        $vence = $p?->vencimiento->toDateString() ?? self::vencimiento($c, $credito);
        $segunOrden = self::segunOrden($c, $credito);
        $situacion = match (true) {
            $p !== null => 'programado',
            $c->revision === Comprobante::RECHAZADA => 'rechazada',
            $c->revision === Comprobante::APROBADA => 'por_programar',
            default => 'por_revisar',
        };

        return [
            'id' => $c->id,
            'situacion' => $situacion, 'situacion_texto' => self::SITUACIONES[$situacion],
            'origen' => $o->origen(), 'requerimiento' => $o->requerimiento?->numero, 'valorizacion' => $o->deValorizacion() ? $o->origen() : null,
            'area' => $o->requerimiento?->area_nombre ?? match (true) {
                $o->valorizacion_proveedor_id !== null => 'EQUIPOS ALQUILADOS', $o->valorizacion_alimentacion_id !== null => Orden::ALIMENTACION, $o->valorizacion_hospedaje_id !== null => Orden::HOSPEDAJE, default => null
            },
            'proyecto' => $o->proyecto?->codigo,
            'glosa' => $c->textoGlosa(),
            'glosa_completa' => $c->textoGlosa(null),
            'glosa_orden' => $o->glosa(null),
            'orden' => ['tipo' => $o->tipoOrden?->abreviatura, 'numero' => $o->numero],
            'proveedor' => $c->proveedor->razon_social, 'ruc' => $c->proveedor->ruc,
            'registro' => $c->numero_registro, 'registrado_en' => $c->created_at?->toIso8601String(), 'enviado_en' => $c->enviado_en?->toIso8601String(),
            'tipo' => $c->tipo_comprobante, 'serie' => $c->serie, 'numero' => $c->numero, 'emision' => $c->fecha_emision->toDateString(),
            'condicion' => $o->condicion_pago, 'dias' => $credito, 'vencimiento' => $vence,
            // Si lo escribió el proveedor, y qué fecha saldría de la condición de pago.
            'vence_proveedor' => $c->fecha_vencimiento !== null, 'vence_orden' => $segunOrden,
            // Lo que se paga al proveedor: la detracción va a su cuenta del Banco de la Nación.
            'moneda' => $c->moneda->simbolo, 'monto' => (float) $c->monto, 'detraccion' => $c->detraccion === null ? null : (float) $c->detraccion, 'detraccion_tasa' => $c->detraccion_tasa === null ? null : (float) $c->detraccion_tasa,
            'detraccion_cuenta' => $c->detraccion_cuenta, 'a_pagar' => (float) ($c->corriente ?? $c->monto),
            'guias_proveedor' => collect($c->guia_serie === null ? [] : [['serie' => $c->guia_serie, 'numero' => $c->guia_numero, 'fecha' => $c->guia_fecha?->toDateString()]])->values(),
            'informe' => $c->informe_numero === null ? null : ['numero' => $c->informe_numero, 'fecha' => $c->informe_fecha->toDateString()],
            'guias_empresa' => $o->enviosAlmacen->concat([$o->envioAlmacen])->filter(fn (?EnvioAlmacen $e) => $e && $e->guia_serie !== null && $e->estado !== EnvioAlmacen::ANULADO)->unique('id')
                ->map(fn (EnvioAlmacen $e) => ['serie' => $e->guia_serie, 'numero' => $e->guia_numero, 'fecha' => $e->guia_fecha?->toDateString()])->values(),
            'revision' => $c->revision ? ['es' => $c->revision, 'motivo' => $c->revision_motivo, 'por' => $c->revisado_nombre, 'cuando' => $c->revisado_en->toIso8601String()] : null,
            'programacion' => $p ? ['numero' => $p->numero, 'fecha' => $p->fecha->toDateString(), 'por' => $p->programado_nombre] : null,
            'reprogramacion' => $p?->reprogramada_para ? ['fecha' => $p->reprogramada_para->toDateString(), 'comentario' => $p->comentario, 'por' => $p->reprogramada_nombre, 'cuando' => $p->reprogramada_en->toIso8601String()] : null,
            'fecha_pago' => $p?->fechaDePago(), 'pagos' => $pagos, 'pagado' => $p?->pagado_en !== null,
            'por_pagar' => $pagos['proveedor'] ? 0.0 : (float) ($c->corriente ?? $c->monto), 'detraccion_por_pagar' => $c->detraccion === null || $pagos['detraccion'] ? 0.0 : (float) $c->detraccion,
        ];
    }

    /** Lo que se paga a los proveedores, por moneda. Lo rechazado no se cuenta. */
    private static function totales(Collection $filas): Collection
    {
        $hoy = self::hoy();
        $suma = fn (Collection $f) => ['monto' => round($f->sum('por_pagar'), 2), 'cantidad' => $f->count()];

        return $filas->where('situacion', '<>', 'rechazada')->groupBy('moneda')->sortKeys()->map(fn (Collection $f, string $moneda) => ['moneda' => $moneda,
            'por_revisar' => $suma($f->where('situacion', 'por_revisar')), 'por_programar' => $suma($f->where('situacion', 'por_programar')), 'programado' => $suma($f->where('situacion', 'programado')),
            'vencido' => $suma($f->filter(fn ($x) => $x['vencimiento'] < $hoy && $x['por_pagar'] > 0)), 'detraccion' => round($f->sum('detraccion'), 2)])->values();
    }

    /** El que escribió el proveedor; en los comprobantes antiguos, el que sale de la condición de pago. */
    private static function vencimiento(Comprobante $c, int $dias): string
    {
        return $c->fecha_vencimiento?->toDateString() ?? self::segunOrden($c, $dias);
    }

    private static function segunOrden(Comprobante $c, int $dias): string
    {
        return $c->fecha_emision->copy()->addDays($dias)->toDateString();
    }

    private static function diasDe(Orden $o): int
    {
        return (int) CondicionPago::whereKey($o->condicion_pago_id)->value('dias');
    }

    public static function hoy(): string
    {
        return Carbon::now(Requerimiento::ZONA)->toDateString();
    }
}
