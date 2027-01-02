import request from '@/utils/request'

/** «Valorización de hospedaje». quien: 'empleado' | 'staff' (gerente) | 'proveedor' (el hotel: solo las suyas). */
const base = (quien) => (quien === 'proveedor' ? '/proveedor/hospedaje/valorizaciones' : `/${quien}/valorizacion-hospedaje`)

/** params: { proyecto_id, estado, pagina } → { data, total, por_valorizar, pendientes, sin_flujo, proyectos, estados, max_noches, hoy } */
export function listarValorizaciones(quien, params) {
  return request({ url: base(quien), method: 'get', params })
}

/** Solo el gerente: { total } de las que esperan su aprobación. */
export function valorizacionesHospedajePendientes() {
  return request({ url: `${base('staff')}/pendientes`, method: 'get' })
}

export function verValorizacion(quien, id) {
  return request({ url: `${base(quien)}/${id}`, method: 'get' })
}

/** datos: { proyecto_id, proveedor_id, desde, hasta } → { hoja, avisos, errores }, sin guardar. */
export function calcularValorizacion(quien, datos) {
  return request({ url: `${base(quien)}/calcular`, method: 'post', data: datos })
}

/** datos: los de calcular y el total que se tenía a la vista. */
export function enviarValorizacion(quien, datos) {
  return request({ url: base(quien), method: 'post', data: datos })
}

/** accion: 'reenviar' ({ desde, hasta, total }) | 'aprobar' | 'devolver' | 'anular' ({ motivo }); siempre con version. */
export function accionValorizacion(quien, id, accion, datos) {
  return request({ url: `${base(quien)}/${id}/${accion}`, method: 'post', data: datos })
}

/** formato: 'pdf' | 'excel' */
export function documentoValorizacion(quien, id, formato) {
  return request({ url: `${base(quien)}/${id}/${formato}`, method: 'get', responseType: 'blob' })
}

// ── El hotel ──

/** { data: [{ hoja, situacion: 'por_responder' | 'aprobada' | 'observada' | 'anulada', … }], por_responder } */
export function misValorizacionesHospedaje() {
  return request({ url: base('proveedor'), method: 'get' })
}

/** datos: { version, respuesta: 'aprobar' | 'observar', motivo } */
export function responderValorizacionHospedaje(id, datos) {
  return request({ url: `${base('proveedor')}/${id}/responder`, method: 'post', data: datos })
}
