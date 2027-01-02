import request from '@/utils/request'
import { useAuthStore } from '@/stores/AuthStore'

// Requerimientos de personal: la misma pantalla para el empleado que pide y el gerente.
const base = () => `/${useAuthStore().actor === 'staff' ? 'staff' : 'empleado'}/requerimientos-personal`

export const opcionesPersonal = () => request({ url: `${base()}/opciones`, method: 'get' })
/** { total } que esperan mi aprobación. */
export const personalPorAprobar = () => request({ url: `${base()}/resumen`, method: 'get' })
export const listarPersonal = (params) => request({ url: base(), method: 'get', params })
export const verPersonal = (id) => request({ url: `${base()}/${id}`, method: 'get' })
export const crearPersonal = (data) => request({ url: base(), method: 'post', data })
export const aprobarPersonal = (id) => request({ url: `${base()}/${id}/aprobar`, method: 'post' })
export const rechazarPersonal = (id, motivo) => request({ url: `${base()}/${id}/rechazar`, method: 'post', data: { motivo } })
export const anularPersonal = (id, motivo) => request({ url: `${base()}/${id}/anular`, method: 'post', data: { motivo } })
export const pdfPersonal = (id) => request({ url: `${base()}/${id}/pdf`, method: 'get', responseType: 'blob' })
