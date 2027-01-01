<?php

namespace App\Services;

use App\Models\PedidoAlimentacion;
use App\Models\ValorizacionAlimentacion;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** La valorización de alimentación en PDF y en Excel, con lo que se envió (hoja). */
class ValorizacionAlimentacionDocumento
{
    private static function archivo(ValorizacionAlimentacion $v): string
    {
        return 'valorizacion-alimentacion-'.$v->proyecto->codigo.'-'.$v->numero_texto;
    }

    public static function html(ValorizacionAlimentacion $v): string
    {
        $v->loadMissing(['empresa', 'proyecto', 'proveedor']);

        return view('documentos.valorizacion-alimentacion', ['v' => $v, 'h' => $v->hoja, 'empresa' => $v->empresa, 'logo' => ReporteListadoPdf::logoEnLinea($v->empresa), 'comidas' => PedidoAlimentacion::COMIDAS])->render();
    }

    public static function pdf(ValorizacionAlimentacion $v): Response
    {
        return response(ResumenMetradosDocumento::imprimir(self::html($v), false), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.self::archivo($v).'.pdf"']);
    }

    public static function libro(ValorizacionAlimentacion $v): Spreadsheet
    {
        $v->loadMissing(['empresa', 'proyecto']);
        $h = $v->hoja;
        $libro = new Spreadsheet;
        $tabla = app(ConsultaEquiposDocumento::class)->tabla(...);
        $col = fn (string $titulo, int $ancho, string $clase = 'texto') => compact('titulo', 'ancho', 'clase');
        $hoja = $libro->getActiveSheet()->setTitle('VALORIZACIÓN');
        foreach (['VALORIZACIÓN DE ALIMENTACIÓN N.º '.$v->numero_texto.($v->estado === 'aprobada' ? '' : ' — '.mb_strtoupper(ValorizacionAlimentacion::ESTADOS[$v->estado])), "{$v->empresa->razon_social} · RUC {$v->empresa->ruc}", "PROVEEDOR: {$h['proveedor']} · RUC {$h['ruc']}", "PROYECTO: {$v->proyecto->codigo} — {$v->proyecto->nombre}",
            "MES: {$v->mes_texto} · DEL {$v->desde->format('d/m/Y')} AL {$v->hasta->format('d/m/Y')}"] as $i => $t) {
            $hoja->setCellValueExplicit('A'.($i + 1), $t, DataType::TYPE_STRING)->getStyle('A'.($i + 1))->getFont()->setBold($i === 0);
        }
        $igv = rtrim(rtrim($h['igv_pct'], '0'), '.');
        $tabla($hoja, 7, [$col('ÍTEM', 6, 'numero'), $col('DESCRIPCIÓN', 20), $col('UNIDAD', 8), $col('PLATOS', 8, 'numero'), $col('PRECIO S/', 9, 'dinero'), $col('IMPORTE S/', 10, 'dinero')],
            array_map(fn ($r, $i) => [$i + 1, $r['texto'], 'PLATOS', $r['platos'], (float) $r['precio'], (float) $r['importe']], $h['resumen'], array_keys($h['resumen'])),
            [[null, 'SUBTOTAL', null, $h['platos'], null, (float) $h['subtotal']], [null, "IGV ($igv%)", null, null, null, (float) $h['igv']], [null, 'TOTAL A PAGAR', null, null, null, (float) $h['total']]]);
        $dias = $libro->createSheet()->setTitle('DETALLE POR DÍA');
        $tabla($dias, 1, [$col('FECHA', 8, 'fecha'), $col('PEDIDO', 8), $col('COMIDA', 9), $col('PEDIDOS', 7, 'numero'), $col('CONFORMES', 8, 'numero'), $col('VALORIZAR', 8), $col('COMENTARIO', 20), $col('PLATOS A PAGAR', 8, 'numero'), $col('PRECIO S/', 8, 'dinero'), $col('IMPORTE S/', 9, 'dinero')],
            array_map(fn ($f) => [$f['fecha'], $f['pedido'], PedidoAlimentacion::COMIDAS[$f['comida']], $f['pedidos'], $f['conforme'], $f['valorizar'] ? 'SI' : 'NO', $f['comentario'], $f['platos'], $f['precio'] === null ? null : (float) $f['precio'], (float) $f['importe']], $h['filas']),
            [['TOTAL', null, null, array_sum(array_column($h['filas'], 'pedidos')), array_sum(array_column($h['filas'], 'conforme')), null, null, $h['platos'], null, array_sum(array_map('floatval', array_column($h['filas'], 'importe')))]]);
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    public static function excel(ValorizacionAlimentacion $v): StreamedResponse
    {
        $libro = self::libro($v);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), self::archivo($v).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
