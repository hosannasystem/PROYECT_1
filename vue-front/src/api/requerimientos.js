import request from '@/utils/request'

// Todos los requerimientos de la empresa: actor 'staff' (gerente) o 'empleado' (Logística / Administración).

const base = (actor) => (actor === 'staff' ? '/staff/requerimientos' : '/empleado/requerimientos')

export function opcionesRequerimientos(actor) {
  return request({ url: `${base(actor)}/opciones`, method: 'get' })
}

export function listarRequerimientos(actor, params) {
  return request({ url: base(actor), method: 'get', params })
}

export function verRequerimiento(actor, id) {
  return request({ url: `${base(actor)}/${id}`, method: 'get' })
}

export function pasarEnProceso(id) {
  return request({ url: `/empleado/requerimientos/${id}/en-proceso`, method: 'post' })
}

export function marcarAtendido(id) {
  return request({ url: `/empleado/requerimientos/${id}/atendido`, method: 'post' })
}

/**
 * PDF de un requerimiento con el formato de la empresa. `desde` dice por
 * qué pantalla se pide (cada una revisa si el usuario puede verlo):
 * 'staff' | 'empleado' (todos) · 'mis' (solicitante) · 'aprobar-staff' | 'aprobar-empleado'.
 */
export function pdfRequerimiento(desde, id) {
  const rutas = {
    staff: '/staff/requerimientos',
    empleado: '/empleado/requerimientos',
    mis: '/empleado/mis-requerimientos',
    'aprobar-staff': '/staff/por-aprobar',
    'aprobar-empleado': '/empleado/por-aprobar',
  }
  return request({ url: `${rutas[desde]}/${id}/pdf`, method: 'get', responseType: 'blob' })
}
