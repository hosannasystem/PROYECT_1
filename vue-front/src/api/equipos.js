import request from '@/utils/request'

// «Aprobación de equipos» (solo el gerente): quién aprueba los partes diarios
// y las hojas de parada de cada proyecto.

/** { opciones: [{ valor: 'A', pasos: [{ valor, texto }] }], proyectos: [{ id, codigo, opcion, opcion_efectiva, pasos: [{ texto, personas }] }] } */
export function verAprobacionEquipos() {
  return request({ url: '/staff/aprobacion-equipos', method: 'get' })
}

/** opcion: 'A' | 'B' | 'C'; null (solo en un adicional) = la de su proyecto principal. */
export function guardarAprobacionEquipos(proyectoId, opcion) {
  return request({ url: `/staff/aprobacion-equipos/${proyectoId}`, method: 'put', data: { opcion } })
}

/** Correo al que se envían las actas de inspección del proyecto; vacío lo quita. */
export function guardarCorreoEquipos(proyectoId, correo) {
  return request({ url: `/staff/aprobacion-equipos/${proyectoId}/correo`, method: 'put', data: { correo } })
}

// «Equipos» del proyecto (jefe de equipos, asistente y controlador). En cada
// guardado: filas = la lista en pantalla; quitar = ids que se eliminan.

/** { proyectos, condiciones: [{ valor, texto, codigo }], tipos: [{ valor, texto }] } */
export function opcionesEquipos() {
  return request({ url: '/empleado/equipos/opciones', method: 'get' })
}

/** { puede_editar, datos: [...], equipos: [{ ..., accesorios: [...] }], tiempos: [...] } */
export function verEquipos(proyectoId) {
  return request({ url: `/empleado/equipos/${proyectoId}`, method: 'get' })
}

/** Excel del máster guardado, con sus accesorios en otra hoja (Blob). */
export function descargarMasterEquipos(proyectoId) {
  return request({ url: `/empleado/equipos/${proyectoId}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function guardarDatosEquipos(proyectoId, filas, quitar) {
  return request({ url: `/empleado/equipos/${proyectoId}/datos`, method: 'put', data: { filas, quitar } })
}

export function guardarMasterEquipos(proyectoId, filas, quitar) {
  return request({ url: `/empleado/equipos/${proyectoId}/master`, method: 'put', data: { filas, quitar } })
}

export function guardarAccesoriosEquipo(proyectoId, equipoId, filas, quitar) {
  return request({ url: `/empleado/equipos/${proyectoId}/master/${equipoId}/accesorios`, method: 'put', data: { filas, quitar } })
}
