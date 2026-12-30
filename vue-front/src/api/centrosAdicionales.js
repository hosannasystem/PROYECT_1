import request from '@/utils/request'

// «Centros de costo adicionales» (administrador corporativo): lo que no está en el presupuesto, por obra y sin precios.
const BASE = '/empleado/centros-adicionales'

/** { obras: [{ id (del presupuesto), codigo, nombre, moneda, conforme }], unidades: [{ nombre, abreviatura }], areas: [{ id, nombre, activo }] } */
export function obrasCentros() {
  return request({ url: BASE, method: 'get' })
}

/** { centros: [{ id, item, es_titulo, descripcion, cantidad, unidad, centro_costo, activo, pedidos, areas: [id] (vacío = todas), decision: { destino, destino_id, nota, nombre, en, texto } | null }] } */
export function verCentros(presupuestoId) {
  return request({ url: `${BASE}/${presupuestoId}`, method: 'get' })
}

/** id null = nuevo. Devuelve lo mismo que verCentros. */
export function guardarCentro(presupuestoId, id, datos) {
  return request({ url: `${BASE}/${presupuestoId}${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data: datos })
}

/** De dónde sale lo que se pida a ese centro. datos: { destino: 'utilidad' | 'partida' | 'gasto' | null (se decide en cada compra), destino_id, nota }. Devuelve { centros, aplicadas, esperan }: de las compras que esperaban, a cuántas se les puso y cuántas siguen. */
export function decidirCentro(presupuestoId, id, datos) {
  return request({ url: `${BASE}/${presupuestoId}/${id}/destino`, method: 'put', data: datos, timeout: 60000 })
}

export function eliminarCentro(presupuestoId, id) {
  return request({ url: `${BASE}/${presupuestoId}/${id}`, method: 'delete' })
}
