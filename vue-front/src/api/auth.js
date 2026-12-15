import request from '@/utils/request'

export function loginStaff(data) {
  return request({ url: '/auth/staff/login', method: 'post', data })
}

export function fetchStaffUser() {
  return request({ url: '/auth/staff/user', method: 'get' })
}

export function logoutStaff() {
  return request({ url: '/auth/staff/logout', method: 'post' })
}

export function actualizarPerfilStaff(data) {
  return request({ url: '/auth/staff/perfil', method: 'put', data })
}

export function loginEmpleado(data) {
  return request({ url: '/auth/empleado/login', method: 'post', data })
}

export function fetchEmpleado() {
  return request({ url: '/auth/empleado/empleado', method: 'get' })
}

/** Cambia la clave del empleado (obligatorio la primera vez). Devuelve su perfil. */
export function cambiarPasswordEmpleado(data) {
  return request({ url: '/auth/empleado/password', method: 'put', data })
}

export function logoutEmpleado() {
  return request({ url: '/auth/empleado/logout', method: 'post' })
}
