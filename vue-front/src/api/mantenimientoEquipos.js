import request from '@/utils/request'

// «Mantenimiento de equipos» del área de equipos. Todas devuelven
// { puede_editar, equipos: [{ id, codigo, nombre, tipo, actual, actividades, version, enviado, por_enviar, avisos… }], reportes }
const OBRA = '/empleado/mantenimiento-equipos'

export function verMantenimientos(proyectoId) {
  return request({ url: `${OBRA}/${proyectoId}`, method: 'get' })
}
/** actividades: [{ clase, descripcion, cada, ingreso: { fecha, lectura }, hechos: [{ fecha, lectura }] }] */
export function guardarCronograma(equipoId, actividades, version) {
  return request({ url: `${OBRA}/equipo/${equipoId}`, method: 'put', data: { actividades, version } })
}
export function enviarCronograma(equipoId, version) {
  return request({ url: `${OBRA}/equipo/${equipoId}/enviar`, method: 'post', data: { version } })
}
export function atenderReporte(id, respuesta, version) {
  return request({ url: `${OBRA}/reporte/${id}/atender`, method: 'post', data: { respuesta, version } })
}

// «Mantenimiento» del operador o conductor. Todas devuelven { equipos, reportes }
const MIO = '/trabajador/mantenimiento'

export function miMantenimiento() {
  return request({ url: MIO, method: 'get' })
}
/** items: [{ descripcion, unidad, cantidad }] */
export function reportarEquipo(asignacionId, items) {
  return request({ url: `${MIO}/reportes`, method: 'post', data: { asignacion_id: asignacionId, items } })
}
export function corregirReporte(id, items, version) {
  return request({ url: `${MIO}/reportes/${id}`, method: 'put', data: { items, version } })
}
export function borrarReporte(id) {
  return request({ url: `${MIO}/reportes/${id}`, method: 'delete' })
}
