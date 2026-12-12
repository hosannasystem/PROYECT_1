import request from '@/utils/request'

export function listarEmpleados() {
  return request({ url: '/staff/empleados', method: 'get' })
}
