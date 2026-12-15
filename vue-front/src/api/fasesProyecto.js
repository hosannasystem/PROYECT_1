import request from '@/utils/request'

// Fases de proyecto de la empresa (ESTUDIO, EJECUCIÓN, LIQUIDACIÓN...).
// Por ahora solo las administra el gerente.

/** [{ id, nombre, codigo, activo }], ordenadas por código. */
export function listarFasesProyecto() {
  return request({ url: '/staff/fases-proyecto', method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día, ordenada por código.
 */
export function guardarLoteFasesProyecto(filas) {
  return request({ url: '/staff/fases-proyecto/lote', method: 'put', data: { filas } })
}
