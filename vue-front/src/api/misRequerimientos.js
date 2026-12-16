import request from '@/utils/request'

// Requerimientos del empleado que entró.

const BASE = '/empleado/mis-requerimientos'

export function opcionesRequerimiento() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

export function buscarMateriales(buscar) {
  return request({ url: `${BASE}/materiales`, method: 'get', params: { buscar } })
}

export function listarMisRequerimientos(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verMiRequerimiento(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

export function crearRequerimiento(datos) {
  return request({ url: BASE, method: 'post', data: datos })
}

export function anularRequerimiento(id, motivo) {
  return request({ url: `${BASE}/${id}/anular`, method: 'post', data: { motivo } })
}
