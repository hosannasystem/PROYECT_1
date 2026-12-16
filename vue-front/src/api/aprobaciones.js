import request from '@/utils/request'

// Aprobación de requerimientos (solo el gerente): flujos y reemplazos.

export function listarFlujosAprobacion() {
  return request({ url: '/staff/flujos-aprobacion', method: 'get' })
}

/** niveles: lista de area_id en orden (nivel 1, 2, 3). */
export function guardarFlujoAprobacion(ambito, proyectoId, niveles) {
  return request({ url: '/staff/flujos-aprobacion', method: 'put', data: { ambito, proyecto_id: proyectoId, niveles } })
}

export function eliminarFlujoAprobacion(id) {
  return request({ url: `/staff/flujos-aprobacion/${id}`, method: 'delete' })
}

export function listarReemplazos() {
  return request({ url: '/staff/reemplazos-aprobacion', method: 'get' })
}

export function crearReemplazo(datos) {
  return request({ url: '/staff/reemplazos-aprobacion', method: 'post', data: datos })
}

export function actualizarReemplazo(id, datos) {
  return request({ url: `/staff/reemplazos-aprobacion/${id}`, method: 'put', data: datos })
}

export function eliminarReemplazo(id) {
  return request({ url: `/staff/reemplazos-aprobacion/${id}`, method: 'delete' })
}

// Precios de proveedores (Bloque D): quién los aprueba.

export function verAprobacionPrecios() {
  return request({ url: '/staff/aprobacion-precios', method: 'get' })
}

/** modo: gerente | administrador | ambos */
export function guardarAprobacionPrecios(modo) {
  return request({ url: '/staff/aprobacion-precios', method: 'put', data: { modo } })
}
