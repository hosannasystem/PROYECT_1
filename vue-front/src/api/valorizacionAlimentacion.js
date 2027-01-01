import request from '@/utils/request'

/** «Valorización de alimentación» y sus precios. quien: 'empleado' | 'staff' (gerente). */
const base = (quien) => `/${quien}/valorizacion-alimentacion`

/** params: { proyecto_id, estado, pagina } → { data, total, por_valorizar, elabora, pendientes, sin_flujo, proyectos, estados } */
export function listarValorizaciones(quien, params) {
  return request({ url: base(quien), method: 'get', params })
}

/** Solo el gerente: { total } de las que esperan su aprobación. */
export function valorizacionesPendientes() {
  return request({ url: `${base('staff')}/pendientes`, method: 'get' })
}

export function verValorizacion(quien, id) {
  return request({ url: `${base(quien)}/${id}`, method: 'get' })
}

/** datos: { proyecto_id, proveedor_id, mes: 'AAAA-MM' } → { hoja, avisos, errores }, sin guardar. */
export function calcularValorizacion(quien, datos) {
  return request({ url: `${base(quien)}/calcular`, method: 'post', data: datos })
}

/** datos: los de calcular y el total que se tenía a la vista. */
export function enviarValorizacion(quien, datos) {
  return request({ url: base(quien), method: 'post', data: datos })
}

/** accion: 'reenviar' ({ total }) | 'aprobar' | 'devolver' | 'anular' ({ motivo }); siempre con version. */
export function accionValorizacion(quien, id, accion, datos) {
  return request({ url: `${base(quien)}/${id}/${accion}`, method: 'post', data: datos })
}

/** formato: 'pdf' | 'excel' */
export function documentoValorizacion(quien, id, formato) {
  return request({ url: `${base(quien)}/${id}/${formato}`, method: 'get', responseType: 'blob' })
}

/** { registra, precios, proyectos, proveedores } */
export function listarPrecios(quien) {
  return request({ url: `${base(quien)}/precios`, method: 'get' })
}

/** datos: { proyecto_id, proveedor_id (al crear), desde, desayuno, almuerzo, cena (null: no da), incluye_igv, igv_pct } */
export function guardarPrecio(quien, id, datos) {
  return request({ url: `${base(quien)}/precios${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data: datos })
}

export function quitarPrecio(quien, id) {
  return request({ url: `${base(quien)}/precios/${id}`, method: 'delete' })
}

// ── El proveedor ──

/** { data: [{ hoja, situacion: 'por_responder' | 'aprobada' | 'observada' | 'anulada', … }], por_responder } */
export function misValorizacionesAlimentacion() {
  return request({ url: '/proveedor/alimentacion/valorizaciones', method: 'get' })
}

/** datos: { version, respuesta: 'aprobar' | 'observar', motivo } */
export function responderValorizacionAlimentacion(id, datos) {
  return request({ url: `/proveedor/alimentacion/valorizaciones/${id}/responder`, method: 'post', data: datos })
}

export function pdfMiValorizacionAlimentacion(id) {
  return request({ url: `/proveedor/alimentacion/valorizaciones/${id}/pdf`, method: 'get', responseType: 'blob' })
}
