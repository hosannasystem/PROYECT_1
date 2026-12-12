import request from '@/utils/request'

export function listarPermisos() {
  return request({ url: '/staff/permisos', method: 'get' })
}
