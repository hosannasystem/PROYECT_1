import request from '@/utils/request'

// Empleados de la empresa del usuario.

/** `proyectoId` null/omitido = corporativos (oficina central). */
export function listarEmpleados(proyectoId = null) {
  return request({ url: '/staff/empleados', method: 'get', params: proyectoId ? { proyecto: proyectoId } : {} })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id) de un
 * lugar: corporativo (`proyectoId` null) o un proyecto/adicional.
 * Todo o nada: errores con claves `filas.N.campo`. Devuelve la lista al día.
 */
export function guardarLoteEmpleados(proyectoId, filas) {
  return request({ url: '/staff/empleados/lote', method: 'put', data: { proyecto_id: proyectoId, filas } })
}

/** Proyectos de la empresa, cada uno con sus adicionales y cuántos empleados activos tiene. */
export function listarLugaresDeTrabajo() {
  return request({ url: '/staff/empleados/lugares', method: 'get' })
}

/** PDF del personal (Blob): corporativo si `proyectoId` es null. */
export function imprimirEmpleados(proyectoId = null) {
  return request({ url: '/staff/empleados/pdf', method: 'get', params: proyectoId ? { proyecto: proyectoId } : {}, responseType: 'blob' })
}
