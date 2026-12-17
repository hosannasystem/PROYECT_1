<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\CotizacionPrecio;
use App\Models\CotizacionPrecioEnvio;
use App\Models\CotizacionProveedor;
use App\Models\Proveedor;
use App\Services\PreciosProveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * «Precios a cotizar» del proveedor que entró (actor «proveedor»): las
 * listas que Logística le envió, con sus precios. Ve también las anuladas
 * (solo para consulta). Pone precios, los corrige antes de que los
 * aprueben y los actualiza con motivo; también por Excel.
 */
class PreciosCotizarController extends Controller
{
    private const TITULOS = ['ITEM', 'DESCRIPCIÓN', 'UNIDAD DE MEDIDA', 'CANTIDAD', 'COMENTARIO', 'PRECIO INCLUIDO IGV', 'PRECIO MÁS IGV', 'SUGERENCIA', 'MOTIVO (SOLO SI ACTUALIZA)', 'ESTADO'];

    public function index(Request $request)
    {
        $proveedor = $this->proveedor($request);
        $filtros = $request->validate(['estado' => ['nullable', 'in:enviada,anulada'], 'por_pagina' => ['nullable', 'integer', 'min:5', 'max:100']]);

        $pagina = CotizacionProveedor::where('proveedor_id', $proveedor->id)->whereNotNull('enviado_en')
            ->whereHas('cotizacion', fn ($q) => $q->when($filtros['estado'] ?? null, fn ($w, $e) => $w->where('estado', $e)))
            ->with(['cotizacion' => fn ($q) => $q->withCount('items')->with('moneda:id,codigo,simbolo')])
            ->orderByDesc('enviado_en')->orderByDesc('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 20));

        $avance = $this->avance($pagina->getCollection()->pluck('id')->all());
        $pagina->getCollection()->transform(fn (CotizacionProveedor $cp) => [
            'id' => $cp->cotizacion_id,
            'numero' => $cp->cotizacion->numero,
            'fecha' => $cp->cotizacion->fecha?->toDateString(),
            'estado' => $cp->cotizacion->estado,
            'moneda' => $cp->cotizacion->moneda,
            'items' => $cp->cotizacion->items_count,
            'recibida_en' => $cp->enviado_en,
            'avance' => $avance[$cp->id] ?? ['cotizados' => 0, 'por_aprobar' => 0, 'aprobados' => 0, 'no_aceptados' => 0],
        ]);

        return response()->json($pagina);
    }

    public function show(Request $request, Cotizacion $cotizacion)
    {
        return response()->json(['data' => PreciosProveedor::detalle($this->suya($request, $cotizacion))]);
    }

    /** «Guardar»: primer envío, corrección o actualización, según cómo esté cada ítem. */
    public function guardar(Request $request, Cotizacion $cotizacion)
    {
        $cp = $this->suya($request, $cotizacion);
        $this->puedeEnviar($request);
        $data = $request->validate([
            'precios' => ['required', 'array', 'min:1', 'max:500'],
            'precios.*' => ['array'],
            'precios.*.cotizacion_item_id' => ['required', 'integer'],
            'precios.*.precio' => ['nullable'],
            'precios.*.incluye_igv' => ['required', 'boolean'],
            'precios.*.sugerencia' => ['nullable', 'string', 'max:200'],
            'precios.*.motivo' => ['nullable', 'string', 'max:300'],
        ], [
            'precios.required' => 'Escribe al menos un precio.',
            'precios.min' => 'Escribe al menos un precio.',
            'precios.*.incluye_igv.required' => 'Indica si el precio incluye IGV.',
        ]);

        $cuenta = PreciosProveedor::guardar($cp, $data['precios']);
        $partes = array_filter([
            $cuenta['nuevos'] ? "{$cuenta['nuevos']} enviado(s)" : null,
            $cuenta['editados'] ? "{$cuenta['editados']} corregido(s)" : null,
            $cuenta['actualizados'] ? "{$cuenta['actualizados']} actualizado(s)" : null,
        ]);

        return response()->json([
            'message' => $partes ? 'Precios guardados: '.implode(', ', $partes).'.' : 'No había cambios.',
            'cuenta' => $cuenta,
            'data' => PreciosProveedor::detalle($cp->fresh()),
        ]);
    }

    /** Su lista en Excel, con los precios de ahora, para llenarla y subirla. */
    public function excel(Request $request, Cotizacion $cotizacion)
    {
        $detalle = PreciosProveedor::detalle($this->suya($request, $cotizacion));

        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Precios');
        $hoja->setCellValue('A1', "LISTA {$detalle['numero']} · {$detalle['empresa']} · MONEDA: {$detalle['moneda']['codigo']} ({$detalle['moneda']['simbolo']})");
        $hoja->getStyle('A1')->getFont()->setBold(true);
        $hoja->fromArray(self::TITULOS, null, 'A3');
        $hoja->getStyle('A3:J3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '002060']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $fila = 4;
        foreach ($detalle['items'] as $i) {
            $u = $i['ultimo'];
            $hoja->fromArray([
                $i['item'], $i['descripcion'], $i['unidad'], (float) $i['cantidad'], $i['comentario'],
                $u && $u['incluye_igv'] ? (float) $u['precio'] : null,
                $u && ! $u['incluye_igv'] ? (float) $u['precio'] : null,
                $u['sugerencia'] ?? null, null,
                $u ? mb_strtoupper($u['estado_texto']) : 'SIN PRECIO',
            ], null, "A{$fila}", true);
            $fila++;
        }
        foreach (['A' => 7, 'B' => 45, 'C' => 18, 'D' => 11, 'E' => 26, 'F' => 16, 'G' => 16, 'H' => 24, 'I' => 30, 'J' => 14] as $col => $ancho) {
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        // Lo del logístico va en gris; lo que llena el proveedor, en blanco.
        if ($fila > 4) {
            $hoja->getStyle('A4:E'.($fila - 1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDEDED');
            $hoja->getStyle('J4:J'.($fila - 1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDEDED');
            $hoja->getStyle('F4:I'.($fila - 1))->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        }
        $hoja->freezePane('A4');

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
        }, "precios-{$detalle['numero']}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Lee su Excel y dice qué haría con cada ítem (no guarda: luego pulsa
     * «Guardar»). Filas sin precio, o con el mismo precio que ya tienen, se saltan.
     */
    public function importar(Request $request, Cotizacion $cotizacion)
    {
        $cp = $this->suya($request, $cotizacion);
        $request->validate(['archivo' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt']], [
            'archivo.required' => 'Elige el archivo de Excel.',
            'archivo.max' => 'El archivo pesa demasiado (máximo 5 MB).',
            'archivo.mimes' => 'El archivo debe ser de Excel (.xlsx o .xls) o .csv.',
        ]);
        $detalle = PreciosProveedor::detalle($cp);
        $porNumero = collect($detalle['items'])->keyBy('item');
        $leidas = $this->leer($request->file('archivo')->getRealPath());

        $filas = [];
        $conErrores = 0;
        $vistos = [];
        foreach ($leidas as $l) {
            $errores = [];
            $item = ctype_digit($l['item']) ? $porNumero->get((int) $l['item']) : null;
            $fila = ['fila' => $l['fila'], 'item' => $l['item'], 'cotizacion_item_id' => $item['id'] ?? null, 'descripcion' => $item['descripcion'] ?? null,
                'accion' => null, 'precio' => null, 'incluye_igv' => null, 'sugerencia' => null, 'motivo' => null];
            if (! $item) {
                $errores['item'] = "El ítem «{$l['item']}» no está en esta lista.";
            } elseif (isset($vistos[$item['id']])) {
                $errores['item'] = "El ítem {$l['item']} está repetido en el archivo.";
            }
            $con = $l['con_igv'];
            $mas = $l['mas_igv'];
            if ($con !== '' && $mas !== '') {
                $errores['precio'] = 'Escribe el precio en una sola columna: «incluido IGV» o «más IGV».';
            } elseif ($con === '' && $mas === '') {
                if (! $errores) {
                    continue; // sin precio: no se toca
                }
            } else {
                $fila['precio'] = PreciosProveedor::precio($con !== '' ? $con : $mas);
                $fila['incluye_igv'] = $con !== '';
                if ($fila['precio'] === null) {
                    $errores['precio'] = 'El precio «'.($con !== '' ? $con : $mas).'» no es válido (número mayor que 0).';
                }
            }
            $fila['sugerencia'] = $l['sugerencia'] === '' ? null : mb_strtoupper(preg_replace('/\s+/u', ' ', $l['sugerencia']));
            $fila['motivo'] = $l['motivo'] === '' ? null : mb_strtoupper(preg_replace('/\s+/u', ' ', $l['motivo']));

            if ($item && ! $errores) {
                $vistos[$item['id']] = true;
                $u = $item['ultimo'];
                $igual = $u && (float) $u['precio'] === $fila['precio'] && $u['incluye_igv'] === $fila['incluye_igv']
                    && $u['sugerencia'] === $fila['sugerencia'] && $fila['motivo'] === null;
                if ($igual) {
                    continue; // lo mismo que ya tiene
                }
                $fila['accion'] = $item['accion'];
                if ($item['accion'] === PreciosProveedor::BLOQUEADO) {
                    $errores['precio'] = 'Este precio ya está en aprobación: espera la decisión antes de cambiarlo.';
                } elseif ($item['accion'] === PreciosProveedor::ACTUALIZAR && $fila['motivo'] === null) {
                    $errores['motivo'] = 'Este precio ya fue decidido: para cambiarlo escribe el motivo de la actualización.';
                }
            }
            $conErrores += $errores ? 1 : 0;
            $filas[] = $fila + ['errores' => (object) $errores];
        }

        return response()->json(['filas' => $filas, 'total' => count($filas), 'con_errores' => $conErrores]);
    }

    // ---------- Ayudas ----------

    private function leer(string $ruta): array
    {
        try {
            $hoja = IOFactory::load($ruta)->getSheet(0);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archivo' => ['No se pudo leer el archivo. Usa el Excel que descargas en esta pantalla.']]);
        }
        $ultimaFila = $hoja->getHighestDataRow();
        $ultimaColumna = min(Coordinate::columnIndexFromString($hoja->getHighestDataColumn()), 30);
        $celda = fn ($c, $f) => $hoja->getCell(Coordinate::stringFromColumnIndex($c).$f);
        $texto = fn ($c, $f) => trim((string) $celda($c, $f)->getFormattedValue());
        $numero = function ($c, $f) use ($celda) {
            $v = $celda($c, $f)->getCalculatedValue();

            return is_numeric($v) ? (string) $v : trim((string) $v);
        };

        $col = null;
        $filaTitulos = null;
        for ($f = 1; $f <= min(10, $ultimaFila); $f++) {
            $col = [];
            for ($c = 1; $c <= $ultimaColumna; $c++) {
                $t = trim(preg_replace('/\s+/', ' ', mb_strtoupper(Str::ascii($texto($c, $f)))));
                match (true) {
                    $t === 'ITEM' => $col['item'] ??= $c,
                    str_starts_with($t, 'PRECIO INCLUIDO') => $col['con_igv'] ??= $c,
                    str_starts_with($t, 'PRECIO MAS') => $col['mas_igv'] ??= $c,
                    str_starts_with($t, 'SUGERENCIA') => $col['sugerencia'] ??= $c,
                    str_starts_with($t, 'MOTIVO') => $col['motivo'] ??= $c,
                    default => null,
                };
            }
            if (isset($col['item'], $col['con_igv'], $col['mas_igv'])) {
                $filaTitulos = $f;
                break;
            }
        }
        if ($filaTitulos === null) {
            throw ValidationException::withMessages(['archivo' => ['No encontré las columnas «ITEM», «PRECIO INCLUIDO IGV» y «PRECIO MÁS IGV». Usa el Excel que descargas en esta pantalla.']]);
        }

        $filas = [];
        for ($f = $filaTitulos + 1; $f <= $ultimaFila; $f++) {
            $l = [
                'fila' => $f,
                'item' => $texto($col['item'], $f),
                'con_igv' => $numero($col['con_igv'], $f),
                'mas_igv' => $numero($col['mas_igv'], $f),
                'sugerencia' => isset($col['sugerencia']) ? $texto($col['sugerencia'], $f) : '',
                'motivo' => isset($col['motivo']) ? $texto($col['motivo'], $f) : '',
            ];
            if ($l['item'] === '' && $l['con_igv'] === '' && $l['mas_igv'] === '') {
                continue;
            }
            $filas[] = $l;
        }

        return $filas;
    }

    /** Por proveedor de la lista: cuántos ítems cotizó y cómo está el último envío de cada uno. */
    private function avance(array $cpIds): array
    {
        $r = [];
        CotizacionPrecio::whereIn('cotizacion_proveedor_id', $cpIds)->with('ultimoEnvio')->get()
            ->each(function (CotizacionPrecio $p) use (&$r) {
                if (! $p->ultimoEnvio) {
                    return;
                }
                $r[$p->cotizacion_proveedor_id] ??= ['cotizados' => 0, 'por_aprobar' => 0, 'aprobados' => 0, 'no_aceptados' => 0];
                $r[$p->cotizacion_proveedor_id]['cotizados']++;
                $r[$p->cotizacion_proveedor_id][match ($p->ultimoEnvio->estado) {
                    CotizacionPrecioEnvio::APROBADO => 'aprobados',
                    CotizacionPrecioEnvio::NO_ACEPTADO => 'no_aceptados',
                    default => 'por_aprobar',
                }]++;
            });

        return $r;
    }

    /** La lista debe habérsele enviado a este proveedor; si no, 404. */
    private function suya(Request $request, Cotizacion $cotizacion): CotizacionProveedor
    {
        $cp = CotizacionProveedor::where('cotizacion_id', $cotizacion->id)
            ->where('proveedor_id', $this->proveedor($request)->id)->whereNotNull('enviado_en')->first();
        abort_if($cp === null, 404);

        return $cp;
    }

    /** Mientras su cuenta está pendiente (ej. cambió sus cuentas bancarias) ve, pero no envía precios. */
    private function puedeEnviar(Request $request): void
    {
        abort_unless($this->proveedor($request)->estaAprobado(), 403,
            'Tu cuenta está pendiente de aprobación por Logística: podrás enviar precios cuando la aprueben.');
    }

    private function proveedor(Request $request): Proveedor
    {
        $p = $request->user();
        abort_unless($p instanceof Proveedor, 403);

        return $p;
    }
}
