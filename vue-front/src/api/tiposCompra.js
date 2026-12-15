import request from '@/utils/request'

// Tipos de compra de la empresa (ACTIVOS FIJOS, MERCADERÍAS, BIENES
// INMUEBLES...). `actor`: 'staff' (gerente) o 'empleado' (área con el
// módulo Administración): la misma lista, cada uno por su ruta.

/** [{ id, nombre, codigo, activo }], ordenados por código. */
export function listarTiposCompra(actor = 'staff') {
  return request({ url: `/${actor}/tipos-compra`, method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día, ordenada por código.
 */
export function guardarLoteTiposCompra(filas, actor = 'staff') {
  return request({ url: `/${actor}/tipos-compra/lote`, method: 'put', data: { filas } })
}
