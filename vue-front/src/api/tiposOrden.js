import request from '@/utils/request'

// Tipos de orden de la empresa (COMPRA, SERVICIO, MANTENIMIENTO...).
// `actor`: 'staff' (gerente) o 'empleado' (área con el módulo Logística):
// la misma lista, cada uno por su ruta.

/** [{ id, nombre, abreviatura, activo }] */
export function listarTiposOrden(actor = 'staff') {
  return request({ url: `/${actor}/tipos-orden`, method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteTiposOrden(filas, actor = 'staff') {
  return request({ url: `/${actor}/tipos-orden/lote`, method: 'put', data: { filas } })
}
