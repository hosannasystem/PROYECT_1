import request from '@/utils/request'

// Unidades de medida de la empresa (UNIDAD, BOLSA, MILLAR...), para el catálogo de materiales.
// Solo las administran los empleados con el módulo Logística.

/** [{ id, nombre, abreviatura, activo }] */
export function listarUnidadesMedida() {
  return request({ url: '/empleado/unidades-medida', method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteUnidadesMedida(filas) {
  return request({ url: '/empleado/unidades-medida/lote', method: 'put', data: { filas } })
}
