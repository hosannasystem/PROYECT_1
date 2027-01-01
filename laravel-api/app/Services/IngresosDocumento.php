<?php

namespace App\Services;

use App\Models\Empresa;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** Los ingresos (Ingresos::completo) en Excel: uno por uno y por cliente. No se guarda en el servidor. */
class IngresosDocumento
{
    public function __construct(private ConsultaEquiposDocumento $tablas) {}

    public function excel(Empresa $empresa, array $d): Response
    {
        $libro = new Spreadsheet;
        $t = fn (string $titulo, int $ancho, string $clase = 'texto') => ['titulo' => $titulo, 'ancho' => $ancho, 'clase' => $clase];
        $montos = [$t('TOTAL DE FACTURA', 9, 'dinero'), $t('CORRIENTE', 9, 'dinero'), $t('DETRACCIÓN', 9, 'dinero'), $t('COBRADO', 9, 'dinero'), $t('FALTA COBRAR', 9, 'dinero')];
        $suma = fn (array $x) => [$x['total'], $x['corriente'], $x['detraccion'], $x['cobrado'], $x['falta']];
        $hojas = [
            'INGRESOS' => [[$t('ÍTEM', 6, 'numero'), $t('TIPO', 13), $t('DESCRIPCIÓN', 28), $t('RUC O DNI', 8), $t('RAZÓN SOCIAL', 22), $t('FACTURA', 8), $t('FECHA DE EMISIÓN', 7, 'fecha'), $t('FECHA DE VENCIMIENTO', 8, 'fecha'), $t('MONEDA', 5), ...$montos, $t('ESTADO', 8), $t('FECHA DEL ÚLTIMO PAGO', 7, 'fecha'), $t('MOTIVO DE ANULACIÓN', 14), $t('REGISTRÓ', 14)],
                $d['data']->map(fn ($x) => [$x['item'], $x['tipo_texto'], $x['descripcion'], $x['documento'], $x['cliente'], $x['factura'], $x['fecha_emision'], $x['fecha_vencimiento'], $x['moneda'], ...$suma($x), Ingresos::ESTADOS[$x['estado']], $x['fecha_pago'], $x['anulado_motivo'], $x['registrado']])->all(),
                $d['totales']->map(fn ($x) => ['TOTAL', null, null, null, null, null, null, null, $x['moneda'], ...$suma($x)])->all()],
        ];
        if ($d['clientes']->isNotEmpty()) {
            $hojas['POR CLIENTE'] = [[$t('RAZÓN SOCIAL', 26), $t('RUC O DNI', 8), $t('MONEDA', 5), $t('INGRESOS', 6, 'numero'), ...$montos], $d['clientes']->map(fn ($x) => [$x['cliente'], $x['documento'], $x['moneda'], $x['ingresos'], ...$suma($x)])->all(),
                $d['totales']->map(fn ($x) => ['TOTAL', null, $x['moneda'], $x['ingresos'], ...$suma($x)])->all()];
        }
        foreach ($hojas as $nombre => [$columnas, $filas, $pie]) {
            $h = ($nombre === 'INGRESOS' ? $libro->getActiveSheet() : $libro->createSheet())->setTitle($nombre);
            foreach ([$nombre === 'INGRESOS' ? 'INGRESOS' : 'INGRESOS POR CLIENTE', "{$empresa->razon_social} · RUC {$empresa->ruc}", $d['filtros']] as $i => $texto) {
                $h->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
                $h->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
            }
            $this->tablas->tabla($h, 5, $columnas, $filas, $pie);
            $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), 'ingresos.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
