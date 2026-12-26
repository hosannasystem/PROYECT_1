import request from '@/utils/request'

// «Puntos de engrase». Todas devuelven
// { puede_digitar, puede_aprobar, hoy, dias, equipos: [{ id, codigo, nombre, tipo, actual }], hojas: [{ id, codigo, equipo, fecha, version, aprobado, items }] }
const BASE = '/empleado/engrases-equipos'

export function verEngrases(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}`, method: 'get' })
}
/** datos: { equipo_id, fecha, items: [{ material_id, cantidad, descripcion, hora_inicio, hora_final, lectura }] } */
export function crearEngrase(proyectoId, datos) {
  return request({ url: `${BASE}/${proyectoId}`, method: 'post', data: datos })
}
/** datos: { fecha, items, version } */
export function guardarEngrase(id, datos) {
  return request({ url: `${BASE}/hoja/${id}`, method: 'put', data: datos })
}
/** filas: [{ id, cada }]; cada vacío = sin aviso */
export function guardarAvisosEngrase(proyectoId, filas) {
  return request({ url: `${BASE}/${proyectoId}/avisos`, method: 'put', data: { filas } })
}
export function borrarEngrase(id, version) {
  return request({ url: `${BASE}/hoja/${id}`, method: 'delete', data: { version } })
}
export function aprobarEngrase(id, version) {
  return request({ url: `${BASE}/hoja/${id}/aprobar`, method: 'post', data: { version } })
}
