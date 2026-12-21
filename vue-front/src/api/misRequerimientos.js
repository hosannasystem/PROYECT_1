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

// Requerimientos GUARDADOS por un DIGITADOR (los envía el jefe de su área).
const B = '/empleado/borradores-requerimiento'

/** vista: 'mios' (digitador) | 'revisar' (jefe). → { data, por_revisar, estados } */
export function listarGuardados(vista, estado) {
  return request({ url: B, method: 'get', params: { vista, estado: estado || undefined } })
}

export function verGuardado(id) {
  return request({ url: `${B}/${id}`, method: 'get' })
}

/** datos: { empleado_id, tipo_requerimiento_id, items } */
export function crearGuardado(datos) {
  return request({ url: B, method: 'post', data: datos })
}

/** datos: { tipo_requerimiento_id, items } */
export function corregirGuardado(id, datos) {
  return request({ url: `${B}/${id}`, method: 'put', data: datos })
}

export function borrarGuardado(id) {
  return request({ url: `${B}/${id}`, method: 'delete' })
}

export function descartarGuardado(id, motivo) {
  return request({ url: `${B}/${id}/descartar`, method: 'post', data: { motivo } })
}
