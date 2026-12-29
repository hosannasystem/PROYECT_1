import request from '@/utils/request'

// «Centros de costo adicionales» (administrador corporativo): lo que no está en el presupuesto, por obra y sin precios.
const BASE = '/empleado/centros-adicionales'

/** { obras: [{ id (del presupuesto), codigo, nombre, conforme }], unidades: [{ nombre, abreviatura }], areas: [{ id, nombre, activo }] } */
export function obrasCentros() {
  return request({ url: BASE, method: 'get' })
}

/** { centros: [{ id, item, es_titulo, descripcion, cantidad, unidad, centro_costo, activo, pedidos, areas: [id] (vacío = todas) }] } */
export function verCentros(presupuestoId) {
  return request({ url: `${BASE}/${presupuestoId}`, method: 'get' })
}

/** id null = nuevo. Devuelve lo mismo que verCentros. */
export function guardarCentro(presupuestoId, id, datos) {
  return request({ url: `${BASE}/${presupuestoId}${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data: datos })
}

export function eliminarCentro(presupuestoId, id) {
  return request({ url: `${BASE}/${presupuestoId}/${id}`, method: 'delete' })
}
