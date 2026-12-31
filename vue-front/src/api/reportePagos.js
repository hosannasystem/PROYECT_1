import request from '@/utils/request'

/** «Reporte de pagos». quien: 'empleado' | 'staff'. filtro: { desde, hasta, proveedor_id, proyecto_id, cuenta_id, tipo: de comprobante, pago: 'proveedor' | 'detraccion', buscar, pagina } (0 = los que no tienen proyecto o cuenta) */
export function verReportePagos(quien, filtro) {
  return request({ url: `/${quien}/reporte-pagos`, method: 'get', params: filtro })
}

/** formato: 'pdf' | 'excel' */
export function descargarReportePagos(quien, formato, filtro) {
  return request({ url: `/${quien}/reporte-pagos/${formato}`, method: 'get', params: filtro, responseType: 'blob', timeout: 120000 })
}
