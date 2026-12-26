import request from '@/utils/request'

// «Paradas de equipo» del operador o conductor.
const BASE = '/trabajador/paradas'

/** { ahora, equipos: [{ asignacion_id, equipo, codigo, operador, turno, proyecto, parado }], paradas: [resumen] } */
export function verParadas() {
  return request({ url: BASE, method: 'get' })
}
export function verParada(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}
/** datos: { asignacion_id, inicio, fin, motivos, motivo_detalle } */
export function empezarParada(datos) {
  return request({ url: BASE, method: 'post', data: datos })
}
/** datos: { inicio, fin, motivos, motivo_detalle, comentario, items, accesorios, terminar, version } */
export function guardarParada(id, datos) {
  return request({ url: `${BASE}/${id}`, method: 'put', data: datos })
}
export function borrarParada(id) {
  return request({ url: `${BASE}/${id}`, method: 'delete' })
}
/** Acepta la hoja que llenó el controlador por él. */
export function aceptarParada(id, version) {
  return request({ url: `${BASE}/${id}/aceptar`, method: 'post', data: { version } })
}

// ── «Paradas de equipos» del personal de la obra ──
const OBRA = '/empleado/paradas-equipos'

/** { ahora, hoy, dias_controlador, proyectos: [{ id, codigo, nombre, llena, aprueban: [texto] }] } */
export function opcionesParadasObra() {
  return request({ url: `${OBRA}/opciones`, method: 'get' })
}
export function paradasPorAprobar() {
  return request({ url: `${OBRA}/por-aprobar`, method: 'get' })
}
export function listaParadasObra(proyectoId, params) {
  return request({ url: `${OBRA}/proyecto/${proyectoId}`, method: 'get', params })
}
/** Equipos con operador ese día (controlador). */
export function equiposPorParar(proyectoId, fecha) {
  return request({ url: `${OBRA}/proyecto/${proyectoId}/por-parar`, method: 'get', params: { fecha } })
}
export function empezarParadaObra(proyectoId, datos) {
  return request({ url: `${OBRA}/proyecto/${proyectoId}`, method: 'post', data: datos })
}
export function verParadaObra(id) {
  return request({ url: `${OBRA}/${id}`, method: 'get' })
}
export function guardarParadaObra(id, datos) {
  return request({ url: `${OBRA}/${id}`, method: 'put', data: datos })
}
export function borrarParadaObra(id) {
  return request({ url: `${OBRA}/${id}`, method: 'delete' })
}
/** accion: 'aprobar' | 'devolver' (con motivo) | 'aceptar' (el jefe, por un operador que ya no puede) */
export function decidirParadaObra(id, accion, datos) {
  return request({ url: `${OBRA}/${id}/${accion}`, method: 'post', data: datos })
}
/** soluciones: [{ item_id, solucion }], solo las que cambian */
export function guardarSoluciones(id, soluciones) {
  return request({ url: `${OBRA}/${id}/soluciones`, method: 'put', data: { soluciones } })
}
