import request from '@/utils/request'

export function listarEmpresas() {
  return request({ url: '/staff/empresas', method: 'get' })
}

/** `data` es un FormData: viaja con el logo (opcional) y los datos del gerente. */
export function crearEmpresa(data) {
  return request({ url: '/staff/empresas', method: 'post', data })
}

export function actualizarEmpresa(id, data) {
  return request({ url: `/staff/empresas/${id}`, method: 'put', data })
}

export function subirLogoEmpresa(id, archivo) {
  const data = new FormData()
  data.append('logo', archivo)
  return request({ url: `/staff/empresas/${id}/logo`, method: 'post', data })
}

export function quitarLogoEmpresa(id) {
  return request({ url: `/staff/empresas/${id}/logo`, method: 'delete' })
}

export function cambiarEstadoEmpresa(id, activo) {
  return request({ url: `/staff/empresas/${id}/estado`, method: 'patch', data: { activo } })
}

/** Nueva contraseña temporal para el gerente: la respuesta la trae una sola vez. */
export function restablecerPasswordGerente(id) {
  return request({ url: `/staff/empresas/${id}/gerente/restablecer-password`, method: 'post' })
}
