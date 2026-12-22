import request from '@/utils/request'

// «Mi tareo» del trabajador (entra con su DNI).

/** { meses: [{ tareo_id, anio, mes, proyecto, regimen_texto, estado_texto }], por_responder, plazo, hoy } */
export function misMesesTareo() {
  return request({ url: '/trabajador/tareo', method: 'get' })
}

export function verMiTareo(tareoId) {
  return request({ url: `/trabajador/tareo/${tareoId}`, method: 'get' })
}

/** Justifica la falta de un día (dentro del plazo). */
export function justificarFalta(tareoId, fecha, texto) {
  return request({ url: `/trabajador/tareo/${tareoId}/justificar`, method: 'post', data: { fecha, texto } })
}

/** Responde en la conversación de una justificación. */
export function escribirJustificacion(justificacionId, texto) {
  return request({ url: `/trabajador/justificaciones/${justificacionId}/mensajes`, method: 'post', data: { texto } })
}
