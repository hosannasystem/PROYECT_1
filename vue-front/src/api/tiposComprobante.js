import request from '@/utils/request'

// Tipos de comprobante de la empresa (FACTURA, BOLETA, RECIBO POR
// HONORARIOS, OTROS...). Por ahora solo los administra el gerente.

/** [{ id, nombre, activo }] */
export function listarTiposComprobante() {
  return request({ url: '/staff/tipos-comprobante', method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteTiposComprobante(filas) {
  return request({ url: '/staff/tipos-comprobante/lote', method: 'put', data: { filas } })
}
