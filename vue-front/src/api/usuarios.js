import request from '@/utils/request'

export function listarUsuarios() {
  return request({ url: '/staff/usuarios', method: 'get' })
}

export function crearUsuario(data) {
  return request({ url: '/staff/usuarios', method: 'post', data })
}

export function actualizarUsuario(id, data) {
  return request({ url: `/staff/usuarios/${id}`, method: 'put', data })
}

export function eliminarUsuario(id) {
  return request({ url: `/staff/usuarios/${id}`, method: 'delete' })
}
