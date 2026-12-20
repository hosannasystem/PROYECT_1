import request from '@/utils/request'

// «Movimiento entre almacenes», parte del logístico: elige el almacén de
// origen, busca el material en su stock y pide llevarlo a otro almacén con
// un requerimiento de referencia. Lo aprueba y envía el responsable del
// almacén de origen; lo recibe el de destino.
const T = '/empleado/traslados-almacen'

/** { almacenes, estados } */
export function opcionesTraslados() {
  return request({ url: `${T}/opciones`, method: 'get' })
}

/** Stock del almacén de origen por material, con lo libre. params: { almacen_id, buscar } */
export function stockParaTraslado(params) {
  return request({ url: `${T}/stock`, method: 'get', params })
}

/** Requerimientos aprobados con sus ítems. params: { buscar } o { item } */
export function requerimientosParaTraslado(params) {
  return request({ url: `${T}/requerimientos`, method: 'get', params })
}

/** params: { estado, almacen_id, buscar, page, por_pagina } */
export function listarTraslados(params) {
  return request({ url: T, method: 'get', params })
}

/** datos: { almacen_origen_id, almacen_destino_id, items: [{ requerimiento_item_id, material_id, descripcion, unidad_medida_id, cantidad }] } */
export function solicitarTraslado(datos) {
  return request({ url: T, method: 'post', data: datos })
}

export function anularItemTraslado(id, motivo) {
  return request({ url: `${T}/items/${id}/anular`, method: 'post', data: { motivo } })
}
