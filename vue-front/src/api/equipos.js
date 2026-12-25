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
