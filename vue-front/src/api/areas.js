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

/** Código del área (va en el número del requerimiento: 0001-0007-2026). */
export function cambiarCodigoArea(id, codigo) {
  return request({ url: `/staff/areas/${id}/codigo`, method: 'put', data: { codigo } })
}

export function cambiarEstadoArea(id, activo) {
  return request({ url: `/staff/areas/${id}/estado`, method: 'patch', data: { activo } })
}
