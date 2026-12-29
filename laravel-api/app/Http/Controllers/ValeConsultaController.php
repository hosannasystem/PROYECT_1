<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\TrasladoAlmacenSalida;
use App\Models\ValeEntrada;
use App\Models\ValeEntradaItem;
use App\Models\ValeSalida;
use App\Models\ValeSalidaItem;
use App\Services\ActividadesControl;
use App\Services\AlcanceStock;
use App\Services\PendientesTrabajador;
use App\Services\ValeEntradaPdf;
use App\Services\ValeSalidaPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * «Consulta de vales» (solo ver, con Excel y PDF): vales de salida, vales
 * de entrada y herramientas por devolver. Mismo alcance que la consulta de
 * stock: gerente y administrador corporativo → todos los almacenes;
 * residente y administrador de obra → los de su proyecto; el logístico →
 * todos los de su empresa; y Control de proyecto, los de sus proyectos. No se ven los borradores.
 */
class ValeConsultaController extends Controller
{
    public function opciones(Request $request)
    {
        $lista = fn (array $a) => collect($a)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values();

        return response()->json([
            'almacenes' => $this->almacenes($request)->map(fn (Almacen $a) => ['id' => $a->id, 'codigo' => $a->codigo, 'nombre' => $a->nombre, 'proyecto' => $a->proyecto?->codigo])->values(),
            'estados_salida' => $lista(array_diff_key(ValeSalida::ESTADOS, [ValeSalida::BORRADOR => 1])),
            'estados_entrada' => $lista(array_diff_key(ValeEntrada::ESTADOS, [ValeEntrada::BORRADOR => 1])),
            'tipos_salida' => $lista(ValeSalida::TIPOS),
            'tipos_entrada' => $lista(ValeEntrada::TIPOS),
        ]);
    }

    // ───────────────────────── Vales de salida ─────────────────────────

    public function salidas(Request $request)
    {
        $q = $this->consultaSalidas($request);
        $porEstado = (clone $q)->reorder()->select('estado')->selectRaw('COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado');
        $this->filtrarSalidas($q, $request);
        $pagina = $q->with(['items.unidadMedida:id,nombre,abreviatura', 'items.material:id,codigo', 'items.requerimientoItem.requerimiento', 'items.responsables'])
            ->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (ValeSalida $v) => $this->filaSalida($v))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $porEstado,
        ]);
    }

    public function salidasExcel(Request $request)
    {
        $q = $this->consultaSalidas($request);
        $this->filtrarSalidas($q, $request);
        $q->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo', 'items.unidadMedida:id,nombre,abreviatura', 'items.material:id,codigo', 'items.requerimientoItem.requerimiento', 'items.responsables']);
        $titulos = ['N.° DE VALE', 'TIPO', 'ESTADO', 'OBRA', 'ALMACÉN', 'ÁREA', 'SOLICITADO POR', 'DIGITADO POR', 'FECHA DE SOLICITUD', 'AUTORIZADO POR',
            'FECHA DE DEVOLUCIÓN', 'ÍTEM', 'CÓDIGO', 'DESCRIPCIÓN', 'U.M.', 'CÓDIGO DE INVENTARIO', 'UBICACIÓN', 'REQUERIMIENTO', 'PARTIDA', 'CENTRO DE COSTO', 'SE PIDIÓ PARA', 'MOTIVO DEL CAMBIO DE PARTIDA',
            'CANTIDAD PEDIDA', 'CANTIDAD ENTREGADA', 'FALTA ENTREGAR', 'RESPONSABLES', 'REPOSICIÓN', 'SALIDAS (FECHA)', 'MOTIVO (RECHAZO / ANULACIÓN / CIERRE)'];

        return $this->excel('Vales de salida', 'vales-de-salida.xlsx', $titulos, $q, function (ValeSalida $v) {
            $salidas = $v->despachos()->orderBy('numero')->get()->map(fn ($d) => 'SALIDA '.$d->numero.' ('.self::fecha($d->fecha).')')->implode(', ');
            $motivo = $v->motivo_rechazo ?? $v->motivo_anulacion ?? $v->motivo_cierre;

            return $v->items->map(fn (ValeSalidaItem $i) => [
                $v->numero, mb_strtoupper(ValeSalida::TIPOS[$v->tipo] ?? $v->tipo), mb_strtoupper(ValeSalida::ESTADOS[$v->estado] ?? $v->estado),
                $v->proyecto?->codigo, $v->almacen?->codigo, $v->area?->nombre, $v->solicitante_nombre, $v->digitado_por_nombre, self::fecha($v->solicitado_en?->setTimezone('America/Lima')),
                $v->autorizado_nombre, self::fecha($v->fecha_devolucion), $i->item, $i->material?->codigo, $i->descripcion,
                $i->unidadMedida?->abreviatura ?? $i->unidadMedida?->nombre, $i->codigo_inventario, $i->ubicacion,
                $i->requerimientoItem ? $i->requerimientoItem->requerimiento?->numero.' (ÍTEM '.$i->requerimientoItem->item.')' : null,
                $i->partida_item ? $i->partida_item.' '.$i->partida_descripcion : ($i->partida_pedida ? 'OTRO FIN' : 'SIN PARTIDA'), $i->centro_costo, $i->partida_pedida, $i->motivo_partida,
                (float) $i->cantidad, (float) $i->cantidad_entregada, max(0, (float) $i->cantidad - (float) $i->cantidad_entregada),
                $i->responsables->map(fn ($r) => $r->trabajador_codigo.' '.$r->trabajador_nombre.': '.self::numero($r->cantidad_entregada).' de '.self::numero($r->cantidad))->implode(', ') ?: null,
                $i->reposicion_de_id ? 'SÍ' : null, $salidas ?: null, $motivo,
            ])->all();
        }, ['A', 'L', 'M', 'P']);
    }

    /** PDF de un vale de salida que ve, como se pidió. */
    public function pedidoPdf(Request $request, ValeSalida $vale, ValeSalidaPdf $pdf)
    {
        abort_unless($this->consultaSalidas($request)->whereKey($vale->id)->exists(), 404);

        return $pdf->generar($vale);
    }

    /** PDF de la salida N de un vale de salida que ve. */
    public function salidaPdf(Request $request, ValeSalida $vale, int $numero, ValeSalidaPdf $pdf)
    {
        abort_unless($this->consultaSalidas($request)->whereKey($vale->id)->exists(), 404);

        return $pdf->generar($vale, $vale->despachos()->where('numero', $numero)->firstOrFail());
    }

    // ───────────────────────── Vales de entrada ─────────────────────────

    public function entradas(Request $request)
    {
        $q = $this->consultaEntradas($request);
        $porEstado = (clone $q)->reorder()->select('estado')->selectRaw('COUNT(*) AS n')->groupBy('estado')->pluck('n', 'estado');
        $this->filtrarEntradas($q, $request);
        $pagina = $q->paginate((int) ($request->query('por_pagina') ?: 20));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (ValeEntrada $v) => ValeEntradaController::datos($v))->values(),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'por_pagina' => $pagina->perPage(),
            'por_estado' => $porEstado,
        ]);
    }

    public function entradasExcel(Request $request)
    {
        $q = $this->consultaEntradas($request);
        $this->filtrarEntradas($q, $request);
        $q->with(['salida:id,correlativo,anio', 'area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo', 'items.salidaItem.unidadMedida:id,nombre,abreviatura', 'items.salidaItem.material:id,codigo', 'items.reposicion']);
        $titulos = ['N.° DE VALE DE ENTRADA', 'TIPO', 'ESTADO', 'VALE DE SALIDA', 'OBRA', 'ALMACÉN', 'ÁREA', 'SOLICITADO POR', 'DIGITADO POR', 'FECHA DE SOLICITUD',
            'AUTORIZADO POR', 'RECIBIDO POR', 'FECHA DE DEVOLUCIÓN', 'ÍTEM', 'CÓDIGO', 'DESCRIPCIÓN', 'U.M.', 'CÓDIGO DE INVENTARIO', 'RESPONSABLE',
            'CANTIDAD A DEVOLVER', 'COMENTARIO', 'CANTIDAD RECIBIDA', 'ESTADO DE INGRESO', 'CONDICIÓN', 'UBICACIÓN', 'COMENTARIO DE ALMACÉN', 'REPOSICIÓN', 'MOTIVO (RECHAZO / ANULACIÓN)'];

        return $this->excel('Vales de entrada', 'vales-de-entrada.xlsx', $titulos, $q, function (ValeEntrada $v) {
            return $v->items->map(function (ValeEntradaItem $i) use ($v) {
                $s = $i->salidaItem;

                return [
                    $v->numero, $v->tipo ? mb_strtoupper(ValeEntrada::TIPOS[$v->tipo]) : null, mb_strtoupper(ValeEntrada::ESTADOS[$v->estado] ?? $v->estado), $v->salida?->numero,
                    $v->proyecto?->codigo, $v->almacen?->codigo, $v->area?->nombre, $v->solicitante_nombre, $v->digitado_por_nombre, self::fecha($v->solicitado_en?->setTimezone('America/Lima')),
                    $v->autorizado_nombre, $v->recibido_nombre, self::fecha($v->fecha_devolucion), $i->item, $s->material?->codigo, $s->descripcion,
                    $s->unidadMedida?->abreviatura ?? $s->unidadMedida?->nombre, $s->codigo_inventario, $i->trabajador_codigo.' '.$i->trabajador_nombre,
                    (float) $i->cantidad, $i->comentario, $i->cantidad_recibida === null ? null : (float) $i->cantidad_recibida,
                    $i->estado_material ? mb_strtoupper(TrasladoAlmacenSalida::ESTADOS_MATERIAL[$i->estado_material] ?? $i->estado_material) : null,
                    $i->condicion ? mb_strtoupper(TrasladoAlmacenSalida::CONDICIONES[$i->condicion] ?? $i->condicion) : null,
                    $i->ubicacion, $i->comentario_almacen,
                    $i->reposicion ? 'ÍTEM '.$i->reposicion->item.' DEL VALE DE SALIDA ('.($i->reposicion->codigo_inventario ?? 'SIN CÓDIGO').')' : null,
                    $v->motivo_rechazo ?? $v->motivo_anulacion,
                ];
            })->all();
        }, ['A', 'D', 'O', 'R']);
    }

    public function entradaPdf(Request $request, ValeEntrada $vale, ValeEntradaPdf $pdf)
    {
        abort_unless($this->consultaEntradas($request)->whereKey($vale->id)->exists(), 404);

        return $pdf->generar($vale);
    }

    // ───────────────────────── Herramientas por devolver ─────────────────────────

    public function porDevolver(Request $request)
    {
        $request->validate(PendientesTrabajador::REGLAS);

        return response()->json(PendientesTrabajador::respuesta($this->salidasDeAlcance($request), $request));
    }

    public function porDevolverExcel(Request $request)
    {
        $request->validate(PendientesTrabajador::REGLAS);
        $r = PendientesTrabajador::respuesta($this->salidasDeAlcance($request), $request);
        $titulos = ['CÓDIGO', 'RESPONSABLE', 'ACTIVO', 'VALE DE SALIDA', 'ÍTEM', 'OBRA', 'ALMACÉN', 'ÁREA', 'CÓDIGO DE MATERIAL', 'DESCRIPCIÓN', 'U.M.',
            'CÓDIGO DE INVENTARIO', 'REPOSICIÓN', 'FECHA DE ENTREGA', 'FECHA DE DEVOLUCIÓN', 'ENTREGADO', 'DEVUELTO', 'EN TRÁMITE', 'POR DEVOLVER', 'DÍAS DE ATRASO', 'TIPO'];
        $filas = collect($r['data'])->flatMap(fn ($g) => $g['filas']);

        return $this->excel('Herramientas por devolver', 'herramientas-por-devolver.xlsx', $titulos, $filas, fn ($f) => [[
            $f['trabajador_codigo'], $f['trabajador_nombre'], $f['trabajador_activo'] ? 'SÍ' : 'NO', $f['vale_numero'], $f['item'], $f['proyecto'], $f['almacen'], $f['area'],
            $f['codigo'], $f['descripcion'], $f['unidad'], $f['codigo_inventario'], $f['es_reposicion'] ? 'SÍ' : null, self::fecha($f['fecha_entrega']),
            self::fecha($f['fecha_devolucion']), $f['entregado'], $f['devuelto'], $f['en_tramite'], $f['por_devolver'], $f['dias_atraso'] ?: null, $f['es_staff'] ? 'STAFF' : 'TRABAJADOR',
        ]], ['A', 'D', 'I', 'L']);
    }

    // ───────────────────────── Ayudas ─────────────────────────

    /** Almacenes de obra que ve (los vales solo son de almacenes de obra). */
    private function almacenes(Request $request): Collection
    {
        $actor = $request->user();
        if ($actor instanceof CuentaEmpleado && ! AlcanceStock::puedeConsultar($actor)) {
            // El logístico: todos los almacenes de su empresa; Control de proyecto: los de sus proyectos.
            abort_unless(($todos = $actor->usaModulo('logistica')) || $actor->usaModulo(Area::MODULO_CONTROL_PROYECTO), 403, 'No tienes acceso a esta consulta.');
            $almacenes = Almacen::where('empresa_id', $actor->empresa_id)->when(! $todos, fn ($q) => $q->whereIn('proyecto_id', ActividadesControl::proyectosQueEdita($actor)->pluck('id')))->with('proyecto:id,codigo')->get()->keyBy('id');
        } else {
            $alcance = AlcanceStock::de($actor, 'consulta');
            abort_unless($alcance, 403, 'No tienes acceso a esta consulta.');
            $almacenes = $alcance->almacenes;
        }

        return $almacenes->where('tipo', 'proyecto')->sortBy('codigo');
    }

    /** Los almacenes elegidos: todos los que ve, o uno de ellos (?almacen_id). */
    private function almacenIds(Request $request): array
    {
        $ids = $this->almacenes($request)->keys();
        if ($request->query('almacen_id')) {
            $ids = $ids->intersect([(int) $request->query('almacen_id')]);
        }

        return $ids->values()->all();
    }

    private function salidasDeAlcance(Request $request): Builder
    {
        return ValeSalida::whereIn('almacen_id', $this->almacenIds($request));
    }

    private function consultaSalidas(Request $request): Builder
    {
        $request->validate([
            'almacen_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(array_keys(ValeSalida::ESTADOS))],
            'tipo' => ['nullable', Rule::in(array_keys(ValeSalida::TIPOS))],
            'partida' => ['nullable', Rule::in(['sin', 'otra'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->salidasDeAlcance($request)->where('estado', '<>', ValeSalida::BORRADOR)
            ->with(['area:id,nombre', 'proyecto:id,codigo', 'almacen:id,codigo'])->withCount(['items', 'despachos'])
            ->orderByDesc('solicitado_en')->orderByDesc('id');
    }

    private function filtrarSalidas(Builder $q, Request $request): void
    {
        $q->when($request->query('estado'), fn ($w, $e) => $w->where('estado', $e))
            ->when($request->query('tipo'), fn ($w, $t) => $w->where('tipo', $t))
            // Con algún material sin partida, o usado en otra partida que la que se pidió o para otro fin.
            ->when($request->query('partida'), fn ($w, $p) => $w->whereHas('items', fn ($i) => $p === 'sin' ? $i->whereNull('presupuesto_partida_id') : $i->whereNotNull('partida_pedida')))
            ->when($request->query('desde'), fn ($w, $d) => $w->whereRaw("(solicitado_en AT TIME ZONE 'UTC' AT TIME ZONE 'America/Lima')::date >= ?", [$d]))
            ->when($request->query('hasta'), fn ($w, $d) => $w->whereRaw("(solicitado_en AT TIME ZONE 'UTC' AT TIME ZONE 'America/Lima')::date <= ?", [$d]));
        if ($b = trim((string) $request->query('buscar'))) {
            $q->where(function (Builder $w) use ($b) {
                $w->where('solicitante_nombre', 'ilike', "%$b%")->orWhere('digitado_por_nombre', 'ilike', "%$b%")
                    ->orWhereHas('area', fn ($a) => $a->where('nombre', 'ilike', "%$b%"))
                    ->orWhereHas('items', fn ($i) => $i->where('descripcion', 'ilike', "%$b%")->orWhere('codigo_inventario', 'ilike', "%$b%"))
                    ->orWhereHas('items.responsables', fn ($r) => $r->where('trabajador_nombre', 'ilike', "%$b%")->orWhere('trabajador_codigo', 'ilike', $b));
                if (preg_match('/^(\d{1,6})(?:-(\d{4}))?$/', $b, $m)) {
                    $w->orWhere(fn ($n) => $n->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($y) => $y->where('anio', (int) $m[2])));
                }
            });
        }
    }

    private function consultaEntradas(Request $request): Builder
    {
        $request->validate([
            'almacen_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(array_keys(ValeEntrada::ESTADOS))],
            'tipo' => ['nullable', Rule::in(array_keys(ValeEntrada::TIPOS))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);

        return ValeEntrada::whereIn('almacen_id', $this->almacenIds($request))->where('estado', '<>', ValeEntrada::BORRADOR)
            ->withCount('items')->orderByDesc('solicitado_en')->orderByDesc('id');
    }

    private function filtrarEntradas(Builder $q, Request $request): void
    {
        $q->when($request->query('estado'), fn ($w, $e) => $w->where('estado', $e))
            ->when($request->query('tipo'), fn ($w, $t) => $w->where('tipo', $t))
            ->when($request->query('desde'), fn ($w, $d) => $w->whereRaw("(solicitado_en AT TIME ZONE 'UTC' AT TIME ZONE 'America/Lima')::date >= ?", [$d]))
            ->when($request->query('hasta'), fn ($w, $d) => $w->whereRaw("(solicitado_en AT TIME ZONE 'UTC' AT TIME ZONE 'America/Lima')::date <= ?", [$d]));
        if ($b = trim((string) $request->query('buscar'))) {
            $q->where(function (Builder $w) use ($b) {
                $w->where('solicitante_nombre', 'ilike', "%$b%")->orWhere('recibido_nombre', 'ilike', "%$b%")
                    ->orWhereHas('area', fn ($a) => $a->where('nombre', 'ilike', "%$b%"))
                    ->orWhereHas('items', fn ($i) => $i->where('trabajador_nombre', 'ilike', "%$b%")->orWhere('trabajador_codigo', 'ilike', $b))
                    ->orWhereHas('items.salidaItem', fn ($i) => $i->where('descripcion', 'ilike', "%$b%")->orWhere('codigo_inventario', 'ilike', "%$b%"));
                if (preg_match('/^(\d{1,6})(?:-(\d{4}))?$/', $b, $m)) {
                    $num = fn ($n) => $n->where('correlativo', (int) $m[1])->when(isset($m[2]), fn ($y) => $y->where('anio', (int) $m[2]));
                    // El número del vale de entrada o el de su vale de salida.
                    $w->orWhere($num)->orWhereHas('salida', $num);
                }
            });
        }
    }

    /** Una fila de la lista de vales de salida: el resumen, los ítems, las entregas y sus vales de entrada. */
    private function filaSalida(ValeSalida $v): array
    {
        return [
            'id' => $v->id,
            'numero' => $v->numero,
            'tipo' => $v->tipo,
            'tipo_texto' => ValeSalida::TIPOS[$v->tipo] ?? $v->tipo,
            'estado' => $v->estado,
            'estado_texto' => ValeSalida::ESTADOS[$v->estado] ?? $v->estado,
            'area' => $v->area?->nombre,
            'proyecto' => $v->proyecto?->codigo,
            'almacen' => $v->almacen?->codigo,
            'solicitante_nombre' => $v->solicitante_nombre,
            'digitado_por_nombre' => $v->digitado_por_nombre,
            'autorizado_nombre' => $v->autorizado_nombre,
            'solicitado_en' => $v->solicitado_en?->toIso8601String(),
            'fecha_devolucion' => $v->fecha_devolucion?->toDateString(),
            'observaciones' => $v->observaciones,
            'motivo' => $v->motivo_rechazo ?? $v->motivo_anulacion ?? $v->motivo_cierre,
            'items_count' => $v->items_count,
            'despachos_count' => $v->despachos_count,
            'items' => $v->items->map(fn (ValeSalidaItem $i) => [
                'id' => $i->id,
                'item' => $i->item,
                'codigo' => $i->material?->codigo,
                'descripcion' => $i->descripcion,
                'unidad' => $i->unidadMedida?->abreviatura ?? $i->unidadMedida?->nombre,
                'codigo_inventario' => $i->codigo_inventario,
                'requerimiento' => $i->requerimientoItem ? $i->requerimientoItem->requerimiento?->numero.' (ítem '.$i->requerimientoItem->item.')' : null,
                'partida_item' => $i->partida_item,
                'partida_descripcion' => $i->partida_descripcion,
                'centro_costo' => $i->centro_costo,
                'partida_pedida' => $i->partida_pedida,
                'motivo_partida' => $i->motivo_partida,
                'cantidad' => (float) $i->cantidad,
                'cantidad_entregada' => (float) $i->cantidad_entregada,
                'es_reposicion' => $i->reposicion_de_id !== null,
                'responsables' => $i->responsables->map(fn ($r) => ['codigo' => $r->trabajador_codigo, 'nombre' => $r->trabajador_nombre, 'cantidad' => (float) $r->cantidad, 'entregada' => (float) $r->cantidad_entregada])->values(),
            ])->values(),
            'despachos' => ValeDespachoController::despachos($v),
            'entradas' => $v->tipo === ValeSalida::RETORNABLE
                ? $v->entradas()->where('estado', '<>', ValeEntrada::BORRADOR)->get()->map(fn ($e) => ['id' => $e->id, 'numero' => $e->numero, 'estado' => $e->estado, 'estado_texto' => ValeEntrada::ESTADOS[$e->estado] ?? $e->estado])->values()
                : [],
        ];
    }

    /**
     * Libro de Excel de una hoja: títulos azules y una o más filas por
     * registro ($filas devuelve una lista de filas). $texto: columnas que van
     * como texto (números de vale, ítems y códigos).
     */
    private function excel(string $hojaNombre, string $archivo, array $titulos, Builder|Collection $registros, callable $filas, array $texto)
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle(mb_substr($hojaNombre, 0, 31));
        $columnas = [];
        for ($c = 'A'; count($columnas) < count($titulos); $c++) {
            $columnas[] = $c;
        }
        $ultima = end($columnas);
        $hoja->fromArray($titulos, null, 'A1');
        $hoja->getStyle("A1:{$ultima}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0070C0']],
        ]);
        $n = 2;
        $escribir = function ($registro) use ($hoja, $filas, $texto, &$n) {
            foreach ($filas($registro) as $fila) {
                $hoja->fromArray($fila, null, "A{$n}", true);
                foreach ($texto as $col) {
                    $valor = $hoja->getCell("{$col}{$n}")->getValue();
                    if ($valor !== null && $valor !== '') {
                        $hoja->getCell("{$col}{$n}")->setValueExplicit((string) $valor, DataType::TYPE_STRING);
                    }
                }
                $n++;
            }
        };
        if ($registros instanceof Builder) {
            $registros->chunk(200, fn ($lote) => $lote->each($escribir));
        } else {
            $registros->each($escribir);
        }
        $hoja->getStyle('A1:'.$ultima.max(1, $n - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach ($columnas as $col) {
            $hoja->getColumnDimension($col)->setAutoSize(true);
        }
        $hoja->freezePane('A2');

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, $archivo, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** «dd/mm/aaaa». Las fechas con hora llegan ya en hora de Lima; las de solo día, tal cual. */
    private static function fecha($d): ?string
    {
        if (! $d) {
            return null;
        }
        $s = $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);

        return implode('/', array_reverse(explode('-', $s)));
    }

    private static function numero($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    }
}
