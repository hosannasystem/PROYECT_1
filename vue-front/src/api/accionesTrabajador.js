import request from '@/utils/request'

// «Acciones del trabajador»: conducta del personal de obra.
// quien: 'empleado' (áreas de la obra, RRHH, administrador corporativo) | 'staff' (gerente).
const base = (quien) => `/${quien}/acciones-trabajador`

/** { proyectos: [{ id, codigo, nombre, ve_todo, areas: [{ area_id, area, produccion }], sin_dni }], indicadores, puntajes, hoy } */
export function opcionesAcciones(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** filtros: { buscar, desde, hasta, indicador_id, tipo, estado: 'por_conciliar' | 'cerrada' }. { data: [acción], total, pagina, por_pagina } */
export function listarAcciones(quien, proyectoId, page = 1, filtros = {}) {
  return request({ url: base(quien), method: 'get', params: { proyecto_id: proyectoId, page, ...filtros } })
}

/** A quién se puede registrar desde esa área: { data: [{ dni, nombre_completo, cargo, tipo, activo }], total } */
export function personasAcciones(quien, proyectoId, areaId, buscar) {
  return request({ url: `${base(quien)}/personas`, method: 'get', params: { proyecto_id: proyectoId, area_id: areaId ?? undefined, buscar } })
}

/** datos: { proyecto_id, area_id, dni, fecha, rrhh_indicador_id, puntaje, observacion, documento } */
export function registrarAccion(quien, datos) {
  return request({ url: base(quien), method: 'post', data: datos })
}

/** datos: { fecha, rrhh_indicador_id, puntaje, observacion, documento, version } */
export function corregirAccion(quien, id, datos) {
  return request({ url: `${base(quien)}/${id}`, method: 'put', data: datos })
}

/** datos: { accion_tomada, respuesta, comentario, version }. Queda cerrada. */
export function conciliarAccion(quien, id, datos) {
  return request({ url: `${base(quien)}/${id}/conciliar`, method: 'put', data: datos })
}

export function borrarAccion(quien, id, version) {
  return request({ url: `${base(quien)}/${id}`, method: 'delete', params: { version } })
}

/** { data: [{ id, campo, antes, despues, nombre, en }] } */
export function cambiosAccion(quien, id) {
  return request({ url: `${base(quien)}/${id}/cambios`, method: 'get' })
}
