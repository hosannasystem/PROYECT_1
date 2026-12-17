import request from '@/utils/request'

// «Requerimientos pendientes por atender» del proveedor que entró (Bloque E1).

const BASE = '/proveedor/requerimientos'

/** params: { estado: 'pendientes' | 'atendidos', buscar, page, por_pagina } */
export function listarRequerimientosProveedor(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verRequerimientoProveedor(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

/** ATENDER OK / REINGRESO DE ATENCIÓN OK. Sin itemIds = «Atender todo». */
export function atenderRequerimientoProveedor(id, itemIds = null) {
  return request({ url: `${BASE}/${id}/atender`, method: 'post', data: itemIds ? { item_ids: itemIds } : {} })
}

/** COMENTARIO: no puede atender esos productos. */
export function observarRequerimientoProveedor(id, itemIds, comentario) {
  return request({ url: `${BASE}/${id}/observar`, method: 'post', data: { item_ids: itemIds, comentario } })
}

export function pdfRequerimientoProveedor(id) {
  return request({ url: `${BASE}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}
