import request from '@/utils/request'

// Bandeja «Por aprobar»: actor 'staff' (gerente) o 'empleado'.

const base = (actor) => (actor === 'staff' ? '/staff/por-aprobar' : '/empleado/por-aprobar')

export function resumenPorAprobar(actor) {
  return request({ url: `${base(actor)}/resumen`, method: 'get' })
}

/** vista: 'pendientes' | 'decididos' */
export function listarPorAprobar(actor, params) {
  return request({ url: base(actor), method: 'get', params })
}

export function verPorAprobar(actor, id) {
  return request({ url: `${base(actor)}/${id}`, method: 'get' })
}

export function aprobarRequerimiento(actor, id) {
  return request({ url: `${base(actor)}/${id}/aprobar`, method: 'post' })
}

export function rechazarRequerimiento(actor, id, motivo) {
  return request({ url: `${base(actor)}/${id}/rechazar`, method: 'post', data: { motivo } })
}
