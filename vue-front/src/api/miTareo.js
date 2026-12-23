import request from '@/utils/request'

// «Mi tareo» del trabajador (entra con su DNI) y del empleado del staff.
// quien: 'trabajador' | 'empleado'.
const BASE = { trabajador: '/trabajador/tareo', empleado: '/empleado/mi-tareo' }
const JUSTIFICACIONES = { trabajador: '/trabajador/justificaciones', empleado: '/empleado/mi-tareo/justificaciones' }

/** { meses: [{ tareo_id, anio, mes, proyecto, regimen_texto, estado_texto }], por_responder, plazo, hoy } */
export function misMesesTareo(quien) {
  return request({ url: BASE[quien], method: 'get' })
}

export function verMiTareo(quien, tareoId) {
  return request({ url: `${BASE[quien]}/${tareoId}`, method: 'get' })
}

/** Justifica la falta de un día (dentro del plazo). */
export function justificarFalta(quien, tareoId, fecha, texto) {
  return request({ url: `${BASE[quien]}/${tareoId}/justificar`, method: 'post', data: { fecha, texto } })
}

/** Responde en la conversación de una justificación. */
export function escribirJustificacion(quien, justificacionId, texto) {
  return request({ url: `${JUSTIFICACIONES[quien]}/${justificacionId}/mensajes`, method: 'post', data: { texto } })
}
