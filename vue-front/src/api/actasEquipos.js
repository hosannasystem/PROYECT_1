import request from '@/utils/request'

// «Actas de inspección» de los equipos: ingreso, mensual y salida.
// quien: 'empleado' | 'staff' (el gerente solo mira).

/** { proyectos: [{ id, codigo, nombre }] } */
export function opcionesActas(quien) {
  return request({ url: `/${quien}/actas-equipos/opciones`, method: 'get' })
}

/** { puede_editar, secciones, clases, correo, hoy, equipos, actas, modelos: { pesado, liviano } } */
export function verActas(quien, proyectoId) {
  return request({ url: `/${quien}/actas-equipos/proyecto/${proyectoId}`, method: 'get' })
}

/** datos: { equipo_id, clase, fecha }. Devuelve { message, acta, ... } */
export function crearActa(proyectoId, datos) {
  return request({ url: `/empleado/actas-equipos/proyecto/${proyectoId}`, method: 'post', data: datos })
}

/** Lista modelo de equipo «pesado» o «liviano». Devuelve lo mismo que verActas. */
export function guardarModeloActa(proyectoId, tipo, contenido, version) {
  return request({ url: `/empleado/actas-equipos/proyecto/${proyectoId}/modelo/${tipo}`, method: 'put', data: { contenido, version } })
}

/** { puede_editar, secciones, hoy, acta: { ..., contenido: { seccion: [filas] }, observaciones, version } } */
export function verActa(quien, id) {
  return request({ url: `/${quien}/actas-equipos/${id}`, method: 'get' })
}

/** datos: { fecha, contenido, observaciones, version } */
export function guardarActa(id, datos) {
  return request({ url: `/empleado/actas-equipos/${id}`, method: 'put', data: datos })
}

export function borrarActa(id, version) {
  return request({ url: `/empleado/actas-equipos/${id}`, method: 'delete', data: { version } })
}
