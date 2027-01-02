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
