import request from '@/utils/request'

// Monedas de la empresa (PEN, USD...). Por ahora solo las administra el
// gerente.

/** [{ id, codigo, nombre, simbolo, activo }] */
export function listarMonedas() {
  return request({ url: '/staff/monedas', method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteMonedas(filas) {
  return request({ url: '/staff/monedas/lote', method: 'put', data: { filas } })
}
