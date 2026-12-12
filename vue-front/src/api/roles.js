import request from '@/utils/request'

export function listarRoles() {
  return request({ url: '/staff/roles', method: 'get' })
}

export function crearRol(data) {
  return request({ url: '/staff/roles', method: 'post', data })
}

export function actualizarRol(id, data) {
  return request({ url: `/staff/roles/${id}`, method: 'put', data })
}

export function eliminarRol(id) {
  return request({ url: `/staff/roles/${id}`, method: 'delete' })
}
