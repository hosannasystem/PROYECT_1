import request from '@/utils/request'

/** «Pedidos de alimentación». quien: 'empleado' (las áreas de obra piden; residente y administradores ven) | 'staff' (gerente, solo ve). */
const base = (quien) => `/${quien}/pedidos-alimentacion`

/** params: { buscar, proyecto_id, desde, hasta, anulados, pagina } */
export function listarPedidos(quien, params) {
  return request({ url: base(quien), method: 'get', params })
}

/** { lugares, proveedores, fases, requerimientos } para el formulario. */
export function opcionesPedido() {
  return request({ url: `${base('empleado')}/opciones`, method: 'get' })
}

/** datos: { empleado_id (al crear), proveedor_id, fase_proyecto_id, requerimiento_id, desde, hasta, dias: [{ fecha, desayuno, almuerzo, cena }], obs_desayuno, obs_almuerzo, obs_cena } */
export function guardarPedido(id, datos) {
  return request({ url: id ? `${base('empleado')}/${id}` : base('empleado'), method: id ? 'put' : 'post', data: datos })
}

export function anularPedido(id, motivo) {
  return request({ url: `${base('empleado')}/${id}/anular`, method: 'post', data: { motivo } })
}

export function pdfPedido(quien, id) {
  return request({ url: `${base(quien)}/${id}/pdf`, method: 'get', responseType: 'blob' })
}
