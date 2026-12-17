import request from '@/utils/request'

// Todos los requerimientos de la empresa: actor 'staff' (gerente) o 'empleado' (Logística / Administración).

const base = (actor) => (actor === 'staff' ? '/staff/requerimientos' : '/empleado/requerimientos')

export function opcionesRequerimientos(actor) {
  return request({ url: `${base(actor)}/opciones`, method: 'get' })
}

export function listarRequerimientos(actor, params) {
  return request({ url: base(actor), method: 'get', params })
}

export function verRequerimiento(actor, id) {
  return request({ url: `${base(actor)}/${id}`, method: 'get' })
}

/** Comentario del gerente o del administrador corporativo. Devuelve { comentarios }. */
export function comentarRequerimiento(actor, id, texto) {
  return request({ url: `${base(actor)}/${id}/comentarios`, method: 'post', data: { texto } })
}

// Envío a proveedores (Bloque E1, solo Logística).
export function proveedoresParaEnviar(buscar) {
  return request({ url: '/empleado/requerimientos/proveedores', method: 'get', params: { buscar: buscar || undefined } })
}

export function verEnvioRequerimiento(id) {
  return request({ url: `/empleado/requerimientos/${id}/envio`, method: 'get' })
}

/** asignaciones = [{ item_id, proveedor_id }] */
export function enviarRequerimiento(id, asignaciones) {
  // Puede tardar: envía un correo a cada proveedor.
  return request({ url: `/empleado/requerimientos/${id}/enviar`, method: 'post', data: { asignaciones }, timeout: 120000 })
}

/** Envía (otra vez) el correo con el PDF al proveedor de ese envío. */
export function correoEnvio(id, envioId) {
  return request({ url: `/empleado/requerimientos/${id}/envios/${envioId}/correo`, method: 'post', timeout: 60000 })
}

/** Devuelve { url } de WhatsApp con el mensaje ya escrito. */
export function whatsappEnvio(id, envioId) {
  return request({ url: `/empleado/requerimientos/${id}/envios/${envioId}/whatsapp`, method: 'post' })
}

/**
 * PDF de un requerimiento con el formato de la empresa. `desde` dice por
 * qué pantalla se pide (cada una revisa si el usuario puede verlo):
 * 'staff' | 'empleado' (todos) · 'mis' (solicitante) · 'aprobar-staff' | 'aprobar-empleado'.
 */
export function pdfRequerimiento(desde, id) {
  const rutas = {
    staff: '/staff/requerimientos',
    empleado: '/empleado/requerimientos',
    mis: '/empleado/mis-requerimientos',
    'aprobar-staff': '/staff/por-aprobar',
    'aprobar-empleado': '/empleado/por-aprobar',
  }
  return request({ url: `${rutas[desde]}/${id}/pdf`, method: 'get', responseType: 'blob' })
}
