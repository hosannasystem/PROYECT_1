import request from '@/utils/request'

// Proyectos y adicionales de la empresa del usuario.

export function listarModalidades() {
  return request({ url: '/staff/proyectos/modalidades', method: 'get' })
}

/** Proyectos principales (cada uno con `adicionales_count`). */
export function listarProyectos() {
  return request({ url: '/staff/proyectos', method: 'get' })
}

export function listarAdicionales(proyectoId) {
  return request({ url: `/staff/proyectos/${proyectoId}/adicionales`, method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id).
 * `proyectoPadreId` null = proyectos; con valor = adicionales de ese proyecto.
 * Todo o nada: si una fila tiene error no se guarda ninguna
 * (errores con claves `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteProyectos(proyectoPadreId, filas) {
  return request({ url: '/staff/proyectos/lote', method: 'put', data: { proyecto_padre_id: proyectoPadreId, filas } })
}

/** PDF de los proyectos (Blob). */
export function imprimirProyectos() {
  return request({ url: '/staff/proyectos/pdf', method: 'get', responseType: 'blob' })
}

/** PDF de los adicionales de un proyecto (Blob). */
export function imprimirAdicionales(proyectoId) {
  return request({ url: `/staff/proyectos/${proyectoId}/adicionales/pdf`, method: 'get', responseType: 'blob' })
}

/** Estados del proyecto o adicional: [{ valor, texto }]. */
export function listarEstados() {
  return request({ url: '/staff/proyectos/estados', method: 'get' })
}
