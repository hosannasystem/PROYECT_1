import request from '@/utils/request'

// «Valorización a proveedores»: quién la elabora y quién la aprueba en cada proyecto (gerente).

/** { opciones: [{ valor, elabora, aprueban }], proyectos: [{ id, codigo, nombre, opcion, opcion_efectiva, elabora: { texto, personas }, aprueban }] } */
export function verFlujoValorizacionProveedor() {
  return request({ url: '/staff/flujo-valorizacion-proveedor', method: 'get' })
}

/** opcion: 'A'…'E', o null en un adicional para usar la de su proyecto principal. */
export function guardarFlujoValorizacionProveedor(proyectoId, opcion) {
  return request({ url: `/staff/flujo-valorizacion-proveedor/${proyectoId}`, method: 'put', data: { opcion } })
}

// «Valorización de equipos»: elaborar, enviar, aprobar y devolver. quien: 'empleado' | 'staff' (gerente).
const base = (quien, proyectoId) => `/${quien}/valorizaciones-equipos/${proyectoId}`

/** { proyectos: [{ id, codigo, nombre, pendientes }] } */
export const opcionesValorizacionEquipos = (quien) => request({ url: base(quien, 'opciones'), method: 'get' })
/** { opcion, flujo, puede_elaborar, contratos: [{ …, puede_crear, valorizaciones }] } */
export const listaValorizacionEquipos = (quien, proyectoId) => request({ url: base(quien, proyectoId), method: 'get' })
export const nuevaValorizacionEquipos = (quien, proyectoId, contratoId) => request({ url: `${base(quien, proyectoId)}/nueva/${contratoId}`, method: 'get' })
export const verValorizacionEquipos = (quien, proyectoId, id) => request({ url: `${base(quien, proyectoId)}/${id}`, method: 'get' })
/** { hoja } sin guardar */
export const calcularValorizacionEquipos = (quien, proyectoId, data) => request({ url: `${base(quien, proyectoId)}/calcular`, method: 'post', data })
export const guardarValorizacionEquipos = (quien, proyectoId, id, data) => request({ url: `${base(quien, proyectoId)}${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data })
export const quitarValorizacionEquipos = (quien, proyectoId, v) => request({ url: `${base(quien, proyectoId)}/${v.id}`, method: 'delete', params: { version: v.version } })
/** formato: 'pdf' | 'excel'. Devuelve el archivo. */
export const descargarValorizacionEquipos = (quien, proyectoId, id, formato) => request({ url: `${base(quien, proyectoId)}/${id}/${formato}`, method: 'get', responseType: 'blob', timeout: 120000 })
/** El logístico manda la aprobada al correo del proveedor. */
export const enviarValorizacionAlProveedor = (quien, proyectoId, id) => request({ url: `${base(quien, proyectoId)}/${id}/proveedor`, method: 'post', timeout: 120000 })
/** accion: 'enviar' | 'aprobar' | 'devolver' | 'anular' (estas dos, con motivo) */
export const accionValorizacionEquipos = (quien, proyectoId, v, accion, motivo) => request({ url: `${base(quien, proyectoId)}/${v.id}/${accion}`, method: 'post', data: { version: v.version, motivo } })
