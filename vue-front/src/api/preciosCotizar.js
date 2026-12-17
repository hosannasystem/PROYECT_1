import request from '@/utils/request'

// «Precios a cotizar» del proveedor que entró.

const BASE = '/proveedor/cotizaciones'

export function listarPreciosCotizar(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verPreciosCotizar(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

/** precios: [{ cotizacion_item_id, precio, incluye_igv, sugerencia, motivo }] */
export function guardarPreciosCotizar(id, precios) {
  return request({ url: `${BASE}/${id}/precios`, method: 'put', data: { precios } })
}

export function descargarExcelPrecios(id) {
  return request({ url: `${BASE}/${id}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** Lee el Excel y devuelve qué haría con cada ítem (no guarda). */
export function importarExcelPrecios(id, archivo) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  return request({ url: `${BASE}/${id}/importar`, method: 'post', data: datos, timeout: 120000 })
}
