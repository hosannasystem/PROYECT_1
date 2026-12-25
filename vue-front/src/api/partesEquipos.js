import request from '@/utils/request'

// «Partes diarios» del operador o conductor.
const BASE = '/trabajador/partes'

/** { hoy, por_hacer: [{ asignacion_id, fecha, turno, tipo, equipo, codigo, proyecto }], partes: [resumen] } */
export function verPartes() {
  return request({ url: BASE, method: 'get' })
}

export function verParte(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

export function empezarParte(asignacionId, fecha) {
  return request({ url: BASE, method: 'post', data: { asignacion_id: asignacionId, fecha } })
}

/** datos: { lectura_inicial, lectura_final, combustible, viajes, abastecimientos, observaciones, terminar } */
export function guardarParte(id, datos) {
  return request({ url: `${BASE}/${id}`, method: 'put', data: datos })
}

export function borrarParte(id) {
  return request({ url: `${BASE}/${id}`, method: 'delete' })
}
