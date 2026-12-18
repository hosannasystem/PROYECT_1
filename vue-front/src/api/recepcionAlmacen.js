import request from '@/utils/request'

// «Agregar requerimiento a almacén» del responsable del almacén (Bloque F).
const R = '/empleado/recepcion-almacen'

/** { data: mis almacenes con por_recibir, estados_material, resultados, hoy } */
export function misAlmacenesRecepcion() {
  return request({ url: `${R}/almacenes`, method: 'get' })
}

/** Envíos a mis almacenes. params: { almacen_id, ver: 'por_recibir'|'todos', buscar, page, por_pagina } */
export function listarRecepciones(params) {
  return request({ url: R, method: 'get', params })
}

export function verRecepcion(id) {
  return request({ url: `${R}/${id}`, method: 'get' })
}

/** items: [{ id, cantidad_recibida, fecha_ingreso, estado_material, ubicacion, comentario, resultado }] */
export function registrarIngreso(id, items) {
  return request({ url: `${R}/${id}/recibir`, method: 'post', data: { items } })
}

/** Stock de uno de mis almacenes: [{ codigo, descripcion, unidad, stock }] */
export function stockAlmacen(params) {
  return request({ url: `${R}/stock`, method: 'get', params })
}

/** Recibe el reingreso de un producto. datos: { cantidad_recibida, fecha_reingreso, estado_material, ubicacion, comentario, resultado } */
export function recibirReingreso(envioId, reingresoId, datos) {
  return request({ url: `${R}/${envioId}/reingresos/${reingresoId}/recibir`, method: 'post', data: datos })
}
