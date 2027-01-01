<?php

namespace App\Services;

use App\Models\Empresa;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

/** Los préstamos (Prestamos::completo) en Excel: uno por uno y cuota por cuota. No se guarda en el servidor. */
class PrestamosDocumento
{
    public function __construct(private ConsultaEquiposDocumento $tablas) {}

    public function excel(Empresa $empresa, array $d): Response
    {
        $libro = new Spreadsheet;
        $t = fn (string $titulo, int $ancho, string $clase = 'texto') => ['titulo' => $titulo, 'ancho' => $ancho, 'clase' => $clase];
        $hojas = [
            'PRÉSTAMOS' => [[$t('ÍTEM', 6, 'numero'), $t('DESCRIPCIÓN', 24), $t('DNI O RUC', 8), $t('RAZÓN SOCIAL', 22), $t('FECHA EN QUE SE RECIBIÓ', 8, 'fecha'), $t('MONEDA', 5), $t('MONTO', 9, 'dinero'), $t('DESCRIPCIÓN DE FIN', 20), $t('TIEMPO', 8), $t('CUOTAS', 6, 'numero'), $t('CUOTAS PAGADAS', 6, 'numero'), $t('INTERÉS', 9, 'dinero'), $t('TOTAL DEUDA', 9, 'dinero'), $t('PAGADO', 9, 'dinero'), $t('FALTA PAGAR', 9, 'dinero'), $t('PRÓXIMO VENCIMIENTO', 8, 'fecha'), $t('ESTADO', 9), $t('MOTIVO DE ANULACIÓN', 14), $t('REGISTRÓ', 14)],
                $d['data']->map(fn ($x) => [$x['item'], $x['descripcion'], $x['documento'], $x['cliente'], $x['fecha'], $x['moneda'], $x['monto'], $x['fin'], $x['tiempo'], $x['cuotas'], $x['pagadas'], $x['interes'], $x['deuda'], $x['pagado'], $x['falta'], $x['estado'] === 'anulado' ? null : $x['vence'], Prestamos::ESTADOS[$x['estado']], $x['anulado_motivo'], $x['registrado']])->all(),
                $d['totales']->map(fn ($x) => ['TOTAL', null, null, null, null, $x['moneda'], $x['monto'], null, null, null, null, $x['interes'], $x['deuda'], $x['pagado'], $x['falta']])->all()],
            'CUOTAS' => [[$t('RAZÓN SOCIAL', 22), $t('DESCRIPCIÓN', 24), $t('CUOTA', 6, 'numero'), $t('VENCIMIENTO', 8, 'fecha'), $t('MONEDA', 5), $t('MONTO', 9, 'dinero'), $t('INTERÉS', 9, 'dinero'), $t('MONTO TOTAL', 9, 'dinero'), $t('ESTADO', 8), $t('FECHA DE PAGO', 8, 'fecha'), $t('CUENTA', 14), $t('N.º DE OPERACIÓN', 10), $t('SALIÓ DE LA CUENTA', 9, 'dinero')],
                $d['data']->flatMap(fn ($p) => $d['cuotas'][$p['id']]->map(fn ($k) => [$p['cliente'], $p['descripcion'], $k['numero'], $k['vencimiento'], $p['moneda'], $k['monto'], $k['interes'], $k['total'],
                    $p['estado'] === 'anulado' ? 'ANULADO' : ($k['pagada'] ? 'PAGADA' : ($k['dias'] < 0 ? 'VENCIDA' : 'PENDIENTE')), $k['pago']['fecha'] ?? null, $k['pago']['cuenta'] ?? null, $k['pago']['operacion'] ?? null, $k['pago']['monto'] ?? null]))->all(),
                $d['totales']->map(fn ($x) => ['TOTAL', null, null, null, $x['moneda'], $x['monto'], $x['interes'], $x['deuda']])->all()],
        ];
        foreach ($hojas as $nombre => [$columnas, $filas, $pie]) {
            $h = ($nombre === 'PRÉSTAMOS' ? $libro->getActiveSheet() : $libro->createSheet())->setTitle($nombre);
            foreach ([$nombre === 'PRÉSTAMOS' ? 'PRÉSTAMOS' : 'CUOTAS DE LOS PRÉSTAMOS', "{$empresa->razon_social} · RUC {$empresa->ruc}", $d['filtros']] as $i => $texto) {
                $h->setCellValueExplicit('A'.($f = $i + 1), $texto, DataType::TYPE_STRING);
                $h->getStyle("A$f")->getFont()->setBold(true)->setSize($i ? 11 : 14);
            }
            $this->tablas->tabla($h, 5, $columnas, $filas, $pie);
            $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), 'prestamos.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
