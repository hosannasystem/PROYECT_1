import request from '@/utils/request'

/** «Pedidos de alimentación». quien: 'empleado' (pide el responsable que designa el gerente; residente y administradores ven) | 'staff' (gerente, solo ve). */
const base = (quien) => `/${quien}/pedidos-alimentacion`

/** params: { buscar, proyecto_id, desde, hasta, anulados, pagina } */
export function listarPedidos(quien, params) {
  return request({ url: base(quien), method: 'get', params })
}

/** { lugares, proveedores, fases, requerimientos } para el formulario. */
export function opcionesPedido() {
  return request({ url: `${base('empleado')}/opciones`, method: 'get' })
}

/** datos: { proyecto_id (al crear), proveedor_id, fase_proyecto_id, requerimiento_id, desde, hasta, dias: [{ fecha, desayuno, almuerzo, cena }], obs_desayuno, obs_almuerzo, obs_cena } */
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
  return request({ url: '/staff/responsables-alimentacion', method: 'get' })
}

/** empleadoId null: la obra queda sin responsable. */
export function guardarResponsable(proyectoId, empleadoId) {
  return request({ url: `/staff/responsables-alimentacion/${proyectoId}`, method: 'put', data: { empleado_id: empleadoId } })
}

// «Rol de alimentación»: lo escribe el proveedor; lo aprueba u observa quien eligió el gerente para la obra (A a D).

/** cual: 'rol' (A a D) | 'valorizacion' (A o B). opcion null, solo en un adicional: la de su proyecto principal. */
export function guardarFlujoAlimentacion(proyectoId, cual, opcion) {
  return request({ url: `/staff/responsables-alimentacion/${proyectoId}/${cual}`, method: 'put', data: { opcion } })
}

/** Solo el gerente: { total } de roles que esperan su aprobación. */
export function rolesPendientes() {
  return request({ url: `${base('staff')}/pendientes`, method: 'get' })
}

/** enviadoEn: el envío que se tiene a la vista; motivo null = aprobar. */
export function decidirRol(quien, id, enviadoEn, motivo) {
  return request({ url: `${base(quien)}/${id}/rol/${motivo === null ? 'aprobar' : 'observar'}`, method: 'post', data: { enviado_en: enviadoEn, motivo } })
}

/** params: { vista: 'por_llenar' | 'todos', pagina } → { data, total, resumen: { por_llenar, todos } } */
export function listarAlimentacionProveedor(params) {
  return request({ url: '/proveedor/alimentacion', method: 'get', params })
}

/** platos: [{ fecha, desayuno, almuerzo, cena }]; enviar: true lo manda para aprobación, false solo lo guarda. */
export function guardarRol(id, platos, enviar) {
  return request({ url: `/proveedor/alimentacion/${id}/rol`, method: 'put', data: { platos, enviar } })
}

export function pdfAlimentacionProveedor(id) {
  return request({ url: `/proveedor/alimentacion/${id}/pdf`, method: 'get', responseType: 'blob' })
}

/** «Conformidad»: filas [{ fecha, comida, cantidad, conforme (null = quitarla), comentario, valorizar }] */
export function guardarConformidad(id, filas) {
  return request({ url: `${base('empleado')}/${id}/conformidad`, method: 'put', data: { filas } })
}
