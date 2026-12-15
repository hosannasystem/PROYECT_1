import request from '@/utils/request'

// Áreas de la empresa: dos listas (tipo 'corporativo' / 'proyecto').

export function listarAreas() {
  return request({ url: '/staff/areas', method: 'get' })
}

export function crearArea(tipo, nombre) {
  return request({ url: '/staff/areas', method: 'post', data: { tipo, nombre } })
}

export function renombrarArea(id, nombre) {
  return request({ url: `/staff/areas/${id}`, method: 'put', data: { nombre } })
}

/** Módulos que usa el área: lista de claves (ej.: ['almacen']). */
export function cambiarModulosArea(id, modulos) {
  return request({ url: `/staff/areas/${id}/modulos`, method: 'put', data: { modulos } })
}

export function cambiarEstadoArea(id, activo) {
  return request({ url: `/staff/areas/${id}/estado`, method: 'patch', data: { activo } })
}
