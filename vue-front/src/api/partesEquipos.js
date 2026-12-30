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

/** La hoja en PDF. quien: 'trabajador' (el suyo) | 'empleado' (los de su obra) */
export function partePdf(quien, id) {
  return request({ url: `${quien === 'trabajador' ? BASE : OBRA}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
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

/** Acepta el parte que llenó el controlador por él. */
export function aceptarParte(id, version) {
  return request({ url: `${BASE}/${id}/aceptar`, method: 'post', data: { version } })
}

// ── «Partes de equipos» del personal de la obra ──
const OBRA = '/empleado/partes-equipos'

/** { hoy, dias_controlador, proyectos: [{ id, codigo, nombre, llena, aprueban: [texto] }] } */
export function opcionesPartesObra() {
  return request({ url: `${OBRA}/opciones`, method: 'get' })
}
export function partesPorAprobar() {
  return request({ url: `${OBRA}/por-aprobar`, method: 'get' })
}
export function listaPartesObra(proyectoId, params) {
  return request({ url: `${OBRA}/proyecto/${proyectoId}`, method: 'get', params })
}
/** Equipos asignados ese día que todavía no tienen parte (controlador). */
export function partesPorLlenar(proyectoId, fecha) {
  return request({ url: `${OBRA}/proyecto/${proyectoId}/por-llenar`, method: 'get', params: { fecha } })
}
export function empezarParteObra(proyectoId, asignacionId, fecha) {
  return request({ url: `${OBRA}/proyecto/${proyectoId}`, method: 'post', data: { asignacion_id: asignacionId, fecha } })
}
export function verParteObra(id) {
  return request({ url: `${OBRA}/${id}`, method: 'get' })
}
export function guardarParteObra(id, datos) {
  return request({ url: `${OBRA}/${id}`, method: 'put', data: datos })
}
export function borrarParteObra(id) {
  return request({ url: `${OBRA}/${id}`, method: 'delete' })
}
/** accion: 'aprobar' | 'devolver' (con motivo) | 'aceptar' (el jefe, por un operador que ya no puede) */
export function decidirParteObra(id, accion, datos) {
  return request({ url: `${OBRA}/${id}/${accion}`, method: 'post', data: datos })
}
