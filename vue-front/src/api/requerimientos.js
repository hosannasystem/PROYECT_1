import request from '@/utils/request'

// Requerimientos: actor 'staff' (gerente) o 'empleado' (Logística / Administración) ven todos;
// 'almacen' (almacenero) ve los de sus almacenes («Requerimientos del proyecto»).

const BASES = { staff: '/staff/requerimientos', empleado: '/empleado/requerimientos', almacen: '/empleado/requerimientos-almacen' }
const base = (actor) => BASES[actor] || BASES.empleado

export function opcionesRequerimientos(actor) {
  return request({ url: `${base(actor)}/opciones`, method: 'get' })
}

export function listarRequerimientos(actor, params) {
  return request({ url: base(actor), method: 'get', params })
}

export function verRequerimiento(actor, id) {
  return request({ url: `${base(actor)}/${id}`, method: 'get' })
}

/** Comentario del gerente, del administrador corporativo o del almacenero. Devuelve { comentarios }. */
export function comentarRequerimiento(actor, id, texto) {
  return request({ url: `${base(actor)}/${id}/comentarios`, method: 'post', data: { texto } })
}

// Envío a proveedores (Bloque E1, solo Logística).
export function proveedoresParaEnviar(buscar, rubroId) {
  return request({ url: '/empleado/requerimientos/proveedores', method: 'get', params: { buscar: buscar || undefined, rubro_id: rubroId || undefined } })
}

export function verEnvioRequerimiento(id) {
  return request({ url: `/empleado/requerimientos/${id}/envio`, method: 'get' })
}

/** asignaciones = [{ item_id, proveedor_id }] */
export function enviarRequerimiento(id, asignaciones) {
  // Puede tardar: envía un correo a cada proveedor.
  return request({ url: `/empleado/requerimientos/${id}/enviar`, method: 'post', data: { asignaciones }, timeout: 120000 })
}

/** Cambia cuándo se genera la orden: 'antes' | 'despues' de recibir en almacén. Devuelve { message, data }. */
export function cambiarOrdenMomento(id, ordenMomento, motivo) {
  return request({ url: `/empleado/requerimientos/${id}/orden-momento`, method: 'put', data: { orden_momento: ordenMomento, motivo } })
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
 * 'staff' | 'empleado' (todos) · 'almacen' (almacenero) · 'mis' (solicitante) · 'aprobar-staff' | 'aprobar-empleado'.
 */
export function pdfRequerimiento(desde, id) {
  const rutas = {
    staff: '/staff/requerimientos',
    empleado: '/empleado/requerimientos',
    almacen: '/empleado/requerimientos-almacen',
    mis: '/empleado/mis-requerimientos',
    'aprobar-staff': '/staff/por-aprobar',
    'aprobar-empleado': '/empleado/por-aprobar',
  }
  return request({ url: `${rutas[desde]}/${id}/pdf`, method: 'get', responseType: 'blob' })
}
