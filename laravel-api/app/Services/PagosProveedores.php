<?php

namespace App\Services;

use App\Models\Comprobante;
use App\Models\CondicionPago;
use App\Models\CuentaEmpleado;
use App\Models\EnvioAlmacen;
use App\Models\Orden;
use App\Models\ProgramacionPago;
use App\Models\Requerimiento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Programar pagos» de Logística: los comprobantes que enviaron los
 * proveedores y todavía no se pagan. Solo se programa lo que aprobó el
 * administrador corporativo (RevisionComprobantes), una vez por comprobante.
 * El vencimiento corre desde la emisión, con los días de la condición de
 * pago de la orden.
 */
class PagosProveedores
{
    /** Situación de cada comprobante => cómo se lee. */
    public const SITUACIONES = ['por_revisar' => 'Por revisar', 'por_programar' => 'Por programar', 'programado' => 'Programado', 'rechazada' => 'Rechazada'];

    /** Días antes del vencimiento en que ya se avisa. */
    public const AVISO = 7;

    public static function lista(int $empresaId, string $buscar = ''): array
    {
        $todas = Comprobante::where('empresa_id', $empresaId)->where('estado', Comprobante::ENVIADO)
            ->with(['proveedor:id,codigo,ruc,razon_social', 'moneda:id,codigo,simbolo', 'programacion',
                'orden' => fn ($q) => $q->with(['tipoOrden:id,nombre,abreviatura', 'requerimiento:id,correlativo,codigo_area,anio,area_nombre', 'valorizacion:id,numero', 'proyecto:id,codigo,nombre', 'envioAlmacen', 'enviosAlmacen'])])
            ->get();
        $dias = CondicionPago::where('empresa_id', $empresaId)->pluck('dias', 'id');
        $texto = mb_strtoupper(trim($buscar));
        // Primero lo que vence antes.
        $filas = $todas->map(fn (Comprobante $c) => self::fila($c, $dias))
            ->filter(fn ($f) => $texto === '' || collect([$f['registro'], $f['serie'].'-'.$f['numero'], $f['orden']['numero'], $f['origen'], $f['proveedor'], $f['ruc'], $f['proyecto'], $f['programacion']['numero'] ?? ''])->contains(fn ($x) => str_contains(mb_strtoupper((string) $x), $texto)))
            ->sortBy([['vencimiento', 'asc'], ['id', 'asc']])->values();

        return ['data' => $filas, 'conteo' => $filas->countBy('situacion'), 'totales' => self::totales($filas), 'hoy' => self::hoy(), 'aviso' => self::AVISO];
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
            // Cambiar la fecha no cambia el número.
            $p->forceFill(['fecha' => $fecha, 'programado_por' => $quien->id, 'programado_nombre' => $quien->nombre_completo])->save();

            return $c;
        });

        return self::una($c->id);
    }

    /** Deja el comprobante otra vez por programar; su número no se vuelve a usar si ya hay otro después. */
    public static function quitar(int $empresaId, int $id): array
    {
        DB::transaction(function () use ($empresaId, $id) {
            $c = self::buscar($empresaId, $id, true);
            abort_unless($c->programacion !== null, 409, 'Este comprobante no tiene su pago programado.');
            $c->programacion->delete();
        });

        return self::una($id);
    }

    public static function buscar(int $empresaId, int $id, bool $bloquear = false): Comprobante
    {
        return Comprobante::where('empresa_id', $empresaId)->where('estado', '<>', Comprobante::BORRADOR)->when($bloquear, fn ($q) => $q->lockForUpdate())->find($id) ?? abort(404, 'Ese comprobante no existe.');
    }

    private static function una(int $id): array
    {
        $c = Comprobante::findOrFail($id);

        return self::fila($c, CondicionPago::where('empresa_id', $c->empresa_id)->pluck('dias', 'id'));
    }

    private static function fila(Comprobante $c, Collection $dias): array
    {
        $o = $c->orden;
        $p = $c->programacion;
        $credito = (int) ($dias[$o->condicion_pago_id] ?? 0);
        $vence = $p?->vencimiento->toDateString() ?? self::vencimiento($c, $credito);
        $situacion = match (true) {
            $p !== null => 'programado',
            $c->revision === Comprobante::RECHAZADA => 'rechazada',
            $c->revision === Comprobante::APROBADA => 'por_programar',
            default => 'por_revisar',
        };

        return [
            'id' => $c->id,
            'situacion' => $situacion, 'situacion_texto' => self::SITUACIONES[$situacion],
            'origen' => $o->origen(), 'requerimiento' => $o->requerimiento?->numero, 'valorizacion' => $o->valorizacion?->nombreCorto(),
            'area' => $o->requerimiento?->area_nombre ?? ($o->valorizacion_proveedor_id ? 'EQUIPOS ALQUILADOS' : null),
            'proyecto' => $o->proyecto?->codigo,
            'orden' => ['tipo' => $o->tipoOrden?->abreviatura, 'numero' => $o->numero],
            'proveedor' => $c->proveedor->razon_social, 'ruc' => $c->proveedor->ruc,
            'registro' => $c->numero_registro, 'registrado_en' => $c->created_at?->toIso8601String(), 'enviado_en' => $c->enviado_en?->toIso8601String(),
            'tipo' => $c->tipo_comprobante, 'serie' => $c->serie, 'numero' => $c->numero, 'emision' => $c->fecha_emision->toDateString(),
            'condicion' => $o->condicion_pago, 'dias' => $credito, 'vencimiento' => $vence,
            // Lo que se paga al proveedor: la detracción va a su cuenta del Banco de la Nación.
            'moneda' => $c->moneda->simbolo, 'monto' => (float) $c->monto, 'detraccion' => $c->detraccion === null ? null : (float) $c->detraccion, 'detraccion_tasa' => $c->detraccion_tasa === null ? null : (float) $c->detraccion_tasa,
            'detraccion_cuenta' => $c->detraccion_cuenta, 'a_pagar' => (float) ($c->corriente ?? $c->monto),
            'guias_proveedor' => collect($c->guia_serie === null ? [] : [['serie' => $c->guia_serie, 'numero' => $c->guia_numero, 'fecha' => $c->guia_fecha?->toDateString()]])->values(),
            'informe' => $c->informe_numero === null ? null : ['numero' => $c->informe_numero, 'fecha' => $c->informe_fecha->toDateString()],
            'guias_empresa' => $o->enviosAlmacen->concat([$o->envioAlmacen])->filter(fn (?EnvioAlmacen $e) => $e && $e->guia_serie !== null && $e->estado !== EnvioAlmacen::ANULADO)->unique('id')
                ->map(fn (EnvioAlmacen $e) => ['serie' => $e->guia_serie, 'numero' => $e->guia_numero, 'fecha' => $e->guia_fecha?->toDateString()])->values(),
            'revision' => $c->revision ? ['es' => $c->revision, 'motivo' => $c->revision_motivo, 'por' => $c->revisado_nombre, 'cuando' => $c->revisado_en->toIso8601String()] : null,
            'programacion' => $p ? ['numero' => $p->numero, 'fecha' => $p->fecha->toDateString(), 'por' => $p->programado_nombre] : null,
        ];
    }

    /** Lo que se paga a los proveedores, por moneda. Lo rechazado no se cuenta. */
    private static function totales(Collection $filas): Collection
    {
        $hoy = self::hoy();
        $suma = fn (Collection $f) => ['monto' => round($f->sum('a_pagar'), 2), 'cantidad' => $f->count()];

        return $filas->where('situacion', '<>', 'rechazada')->groupBy('moneda')->sortKeys()->map(fn (Collection $f, string $moneda) => ['moneda' => $moneda,
            'por_revisar' => $suma($f->where('situacion', 'por_revisar')), 'por_programar' => $suma($f->where('situacion', 'por_programar')), 'programado' => $suma($f->where('situacion', 'programado')),
            'vencido' => $suma($f->filter(fn ($x) => $x['vencimiento'] < $hoy)), 'detraccion' => round($f->sum('detraccion'), 2)])->values();
    }

    private static function vencimiento(Comprobante $c, int $dias): string
    {
        return $c->fecha_emision->copy()->addDays($dias)->toDateString();
    }

    private static function diasDe(Orden $o): int
    {
        return (int) CondicionPago::whereKey($o->condicion_pago_id)->value('dias');
    }

    private static function hoy(): string
    {
        return Carbon::now(Requerimiento::ZONA)->toDateString();
    }
}
