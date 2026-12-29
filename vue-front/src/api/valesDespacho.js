import request from '@/utils/request'

// «Vales por despachar»: el almacenero de obra entrega los vales de salida.
const B = '/empleado/vales-despacho'

export function opcionesDespacho() {
  return request({ url: `${B}/opciones`, method: 'get' })
}

/** params: { almacen_id, vista: 'pendientes' | 'todos', buscar } → { data, pendientes } */
export function listarDespacho(params) {
  return request({ url: B, method: 'get', params })
}

export function verDespacho(id) {
  return request({ url: `${B}/${id}`, method: 'get' })
}

/** datos: { items: [{ vale_salida_item_id, cantidad }], recibe_nombre, observaciones } */
export function despacharVale(id, datos) {
  return request({ url: `${B}/${id}/despachar`, method: 'post', data: datos })
}

export function rechazarEnAlmacen(id, motivo) {
  return request({ url: `${B}/${id}/rechazar`, method: 'post', data: { motivo } })
}

export function cerrarSaldoVale(id, motivo) {
  return request({ url: `${B}/${id}/cerrar`, method: 'post', data: { motivo } })
}

/** PDF A5 del vale como se pidió. */
export function pdfValeDespacho(id) {
  return request({ url: `${B}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function pdfSalidaDespacho(id, numero) {
  return request({ url: `${B}/${id}/salidas/${numero}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** Herramientas por devolver de sus almacenes. params: { almacen_id, buscar, vencidas } → { data, totales, hoy } */
export function porDevolverAlmacen(params) {
  return request({ url: `${B}/por-devolver`, method: 'get', params })
}
