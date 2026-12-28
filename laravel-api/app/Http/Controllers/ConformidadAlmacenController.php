<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\EnvioAlmacen;
use App\Models\EnvioAlmacenItem;
use App\Models\ReingresoAlmacen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Conformidad de almacén» de solo lectura (Bloque F, hojas «Parte de
 * administrador» y «Parte de gerente»): por producto enviado a almacén,
 * n.º de requerimiento, área, estado del material en almacén (CONFORME /
 * OBSERVADO), detalle (FALTANTE), fecha de reingreso y estado del
 * reingreso. La ven el gerente (permiso almacenes.administrar, rutas
 * /staff) y los empleados con el módulo Administración (rutas /empleado),
 * solo de su empresa. Nadie cambia nada aquí.
 */
class ConformidadAlmacenController extends Controller
{
    /** Pestañas → estados de los productos. */
    private const VER = [
        'observados' => [EnvioAlmacenItem::OBSERVADO, EnvioAlmacenItem::REINGRESO_EN_RUTA],
        'en_ruta' => [EnvioAlmacenItem::EN_RUTA],
        'conformes' => [EnvioAlmacenItem::CONFORME, EnvioAlmacenItem::CERRADO],
    ];

    public function index(Request $request)
    {
        $empresaId = $this->empresaDelUsuario($request);
        $request->validate([
            'ver' => ['nullable', Rule::in(['todos', ...array_keys(self::VER)])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'almacen_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $base = $this->base($empresaId, $request);
        $ver = $request->query('ver', 'todos');

        $pagina = (clone $base)
            ->when($ver !== 'todos', fn ($q) => $q->whereIn('estado', self::VER[$ver]))
            ->with(['envio.requerimiento:id,correlativo,codigo_area,anio,area_nombre,proyecto_id', 'envio.requerimiento.proyecto:id,codigo,nombre',
                'envio.orden:id,correlativo,anio,tipo_orden_id', 'envio.orden.tipoOrden:id,abreviatura', 'ordenItemGenerado.orden.tipoOrden:id,abreviatura', 'envio.proveedor:id,razon_social',
                'envio.almacen:id,nombre', 'unidadMedida:id,abreviatura', 'reingresos'])
            ->orderByDesc(EnvioAlmacen::select('enviado_en')->whereColumn('envios_almacen.id', 'envio_almacen_items.envio_almacen_id'))
            ->orderBy('envio_almacen_id')->orderBy('item')
            ->paginate((int) $request->query('por_pagina', 30));

        $cuenta = fn (array $estados) => (clone $base)->whereIn('estado', $estados)->count();

        return response()->json([
            'data' => collect($pagina->items())->map(fn (EnvioAlmacenItem $i) => $this->fila($i))->values(),
            'total' => $pagina->total(),
            'resumen' => [
                'todos' => (clone $base)->count(),
                'observados' => $cuenta(self::VER['observados']),
                'en_ruta' => $cuenta(self::VER['en_ruta']),
                'conformes' => $cuenta(self::VER['conformes']),
            ],
            'almacenes' => Almacen::where('empresa_id', $empresaId)->orderBy('nombre')->get(['id', 'nombre', 'codigo']),
        ]);
    }

    /** Productos de envíos a almacén ya en ruta (no borradores ni anulados) de la empresa. */
    private function base(int $empresaId, Request $request): Builder
    {
        $buscar = trim((string) $request->query('buscar'));

        return EnvioAlmacenItem::query()
            ->whereHas('envio', fn ($q) => $q->where('empresa_id', $empresaId)->where('estado', EnvioAlmacen::EN_RUTA)
                ->when($request->query('almacen_id'), fn ($w, $id) => $w->where('almacen_id', $id)))
            ->where('estado', '<>', EnvioAlmacenItem::ANULADO)
            ->when($buscar !== '', function ($q) use ($buscar) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($buscar)).'%';
                $q->where(fn ($w) => $w->where('descripcion', 'like', $like)
                    ->orWhereHas('envio.requerimiento', fn ($r) => $r->where(fn ($x) => $x
                        ->whereRaw("LPAD(correlativo::text, 4, '0') || '-' || LPAD(codigo_area::text, 4, '0') || '-' || anio LIKE ?", [$like])
                        ->orWhereRaw('UPPER(area_nombre) LIKE ?', [$like])))
                    ->orWhereHas('envio.orden', fn ($o) => $o->whereRaw("LPAD(correlativo::text, 5, '0') || '-' || anio LIKE ?", [$like]))
                    ->orWhereHas('ordenItemGenerado.orden', fn ($o) => $o->whereRaw("LPAD(correlativo::text, 5, '0') || '-' || anio LIKE ?", [$like]))
                    ->orWhereHas('envio.proveedor', fn ($p) => $p->whereRaw('UPPER(razon_social) LIKE ?', [$like])));
            });
    }

    private function fila(EnvioAlmacenItem $i): array
    {
        $e = $i->envio;
        $req = $e->requerimiento;
        $recibido = $i->cantidadTotalRecibida();
        $abierto = $i->reingresos->firstWhere('estado', '<>', ReingresoAlmacen::RECIBIDO);
        $recibidos = $i->reingresos->where('estado', ReingresoAlmacen::RECIBIDO)->values();
        $ultimo = $recibidos->last();

        // Estado del reingreso, como lo pide la hoja.
        [$reingresoEstado, $reingresoTexto] = match (true) {
            $abierto?->estado === ReingresoAlmacen::EN_RUTA => ['en_ruta', 'En ruta (guía '.$abierto->guia.')'],
            $abierto !== null => ['borrador', 'El proveedor lo está preparando'],
            $i->estado === EnvioAlmacenItem::OBSERVADO => ['pendiente', 'Pendiente del proveedor'],
            $ultimo !== null => ['recibido', 'Recibido'],
            default => ['ninguno', null],
        };

        return [
            'id' => $i->id,
            'item' => $i->item,
            'requerimiento_numero' => $req?->numero,
            'area' => $req?->area_nombre,
            'proyecto' => $req?->proyecto ? $req->proyecto->codigo.' · '.$req->proyecto->nombre : null,
            'orden_numero' => $i->numeroOrden(),
            'proveedor' => $e->proveedor?->razon_social,
            'almacen' => $e->almacen?->nombre,
            'guia' => $e->guia,
            'descripcion' => $i->descripcion,
            'unidad' => $i->unidadMedida?->abreviatura,
            'cantidad' => (float) $i->cantidad,
            'recibido' => $recibido,
            'faltante' => $i->recibido_en ? max(0.0, round((float) $i->cantidad - $recibido, 3)) : null,
            'estado' => $i->estado,
            'conformidad' => match ($i->estado) {
                EnvioAlmacenItem::CONFORME => 'CONFORME',
                EnvioAlmacenItem::CERRADO => 'FALTANTE CERRADO',
                EnvioAlmacenItem::EN_RUTA => null,
                default => 'OBSERVADO',
            },
            'cierre_cantidad' => $i->cierre_cantidad === null ? null : (float) $i->cierre_cantidad,
            'cierre_motivo' => $i->cierre_motivo,
            'fecha_ingreso' => $i->fecha_ingreso?->format('Y-m-d'),
            // Lo último que registró el almacén (el ingreso o el último reingreso).
            'estado_material' => EnvioAlmacenItem::ESTADOS_MATERIAL[$ultimo?->estado_material ?? $i->estado_material] ?? null,
            'detalle' => ($ultimo?->resultado ?? $i->resultado) === EnvioAlmacenItem::FALTANTE ? 'FALTANTE' : (($ultimo?->resultado ?? $i->resultado) ? 'OK' : null),
            'comentario' => $i->comentario,
            'fecha_reingreso' => $ultimo?->fecha_reingreso?->format('Y-m-d'),
            'fecha_compromiso' => $abierto?->fecha_compromiso?->format('Y-m-d'),
            'reingreso_estado' => $reingresoEstado,
            'reingreso_texto' => $reingresoTexto,
            'reingresos' => $recibidos->count(),
        ];
    }

    private function empresaDelUsuario(Request $request): int
    {
        $empresaId = $request->user()->empresa_id;
        abort_if($empresaId === null, 403, 'Solo los usuarios de una empresa pueden ver la conformidad de almacén.');

        return $empresaId;
    }
}
