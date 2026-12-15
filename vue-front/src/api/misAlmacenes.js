import request from '@/utils/request'

/** Almacenes de los que el empleado que entró es responsable (sin los cerrados). */
export function listarMisAlmacenes() {
  return request({ url: '/empleado/almacenes', method: 'get' })
}
