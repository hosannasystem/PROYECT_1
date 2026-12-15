import request from '@/utils/request'

// Grupos de material de la empresa (CONSTRUCCIÓN, ÚTILES DE OFICINA...), para el catálogo de materiales.
// Solo las administran los empleados con el módulo Logística.

/** [{ id, nombre, activo }], ordenados por nombre. */
export function listarGruposMaterial() {
  return request({ url: '/empleado/grupos-material', method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteGruposMaterial(filas) {
  return request({ url: '/empleado/grupos-material/lote', method: 'put', data: { filas } })
}
