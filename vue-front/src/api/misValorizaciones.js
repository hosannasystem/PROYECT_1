import request from '@/utils/request'

// «Mis valorizaciones» del proveedor: las de sus equipos alquilados que le envió el logístico.
const base = '/proveedor/valorizaciones'

/** params: { vista: 'por_responder' | 'todas', page, por_pagina } → { data, total, resumen: { por_responder, todas } } */
export const listarMisValorizaciones = (params) => request({ url: base, method: 'get', params })
export const verMiValorizacion = (id) => request({ url: `${base}/${id}`, method: 'get' })
export const pdfMiValorizacion = (id) => request({ url: `${base}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 120000 })
/** respuesta: 'aprobada' | 'observada' (con comentario obligatorio) */
export const responderValorizacion = (id, respuesta, comentario) => request({ url: `${base}/${id}/responder`, method: 'post', data: { respuesta, comentario } })
