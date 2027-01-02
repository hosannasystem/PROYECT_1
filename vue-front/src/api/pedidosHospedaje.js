import request from '@/utils/request'

/** «Pedidos de hospedaje». quien: 'empleado' (pide el responsable que designa el gerente; residente y administradores ven) | 'staff' (gerente, solo ve). */
const base = (quien) => `/${quien}/pedidos-hospedaje`

/** params: { buscar, proyecto_id, desde, hasta, anulados, pagina } */
export function listarPedidos(quien, params) {
  return request({ url: base(quien), method: 'get', params })
}

/** { lugares (con su personal), proveedores, fases, requerimientos } para el formulario. */
export function opcionesPedido() {
  return request({ url: `${base('empleado')}/opciones`, method: 'get' })
}

/** datos: { proyecto_id (al crear), proveedor_id, fase_proyecto_id, requerimiento_id, desde, hasta, hora_salida, hora_entrada, condiciones, habitaciones: [{ tipo, cantidad, personas: [clave] }] } */
export function guardarPedido(id, datos) {
  return request({ url: id ? `${base('empleado')}/${id}` : base('empleado'), method: id ? 'put' : 'post', data: datos })
}

export function anularPedido(id, motivo) {
  return request({ url: `${base('empleado')}/${id}/anular`, method: 'post', data: { motivo } })
}

export function pdfPedido(quien, id) {
  return request({ url: `${base(quien)}/${id}/pdf`, method: 'get', responseType: 'blob' })
}

/** Solo el gerente: a quién designa en cada obra. { proyectos } */
export function listarResponsables() {
  return request({ url: '/staff/responsables-hospedaje', method: 'get' })
}

/** empleadoId null: la obra queda sin responsable. */
export function guardarResponsable(proyectoId, empleadoId) {
  return request({ url: `/staff/responsables-hospedaje/${proyectoId}`, method: 'put', data: { empleado_id: empleadoId } })
}

/** Quién elabora y aprueba la valorización: 'A' | 'B'; null, en un adicional: la de su proyecto principal. */
export function guardarFlujoHospedaje(proyectoId, opcion) {
  return request({ url: `/staff/responsables-hospedaje/${proyectoId}/valorizacion`, method: 'put', data: { opcion } })
}

// «Cuadro de habitaciones»: lo escribe el hotel en su portal; no necesita aprobación.

/** params: { vista: 'todos' | 'por_llenar', pagina } */
export function listarHospedajeProveedor(params) {
  return request({ url: '/proveedor/hospedaje', method: 'get', params })
}

/** Todas sus habitaciones ocupadas entre dos días: { data: [{ numero, tipo_nombre, personas, pedido, obra, desde, hasta }] } */
export function cuadroPeriodo(desde, hasta) {
  return request({ url: '/proveedor/hospedaje/cuadro', method: 'get', params: { desde, hasta } })
}

/** cuartos: [{ tipo, numero, personas: [clave] }]; huella: la del pedido que está viendo. */
export function guardarCuadro(id, huella, cuartos) {
  return request({ url: `/proveedor/hospedaje/${id}/cuadro`, method: 'put', data: { huella, cuartos } })
}

export function pdfHospedajeProveedor(id) {
  return request({ url: `/proveedor/hospedaje/${id}/pdf`, method: 'get', responseType: 'blob' })
}

/** «Conformidad»: filas [{ fecha, tipo, cantidad, conforme (null = quitarla), comentario, valorizar, no_conformes: [número] }] */
export function guardarConformidad(id, filas) {
  return request({ url: `${base('empleado')}/${id}/conformidad`, method: 'put', data: { filas } })
}
