import request from '@/utils/request'

// Listas para cotizar (Logística): crear, guardar, enviar a proveedores.

const BASE = '/empleado/cotizaciones'

export function opcionesCotizacion() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

export function buscarMaterialesCotizacion(buscar) {
  return request({ url: `${BASE}/materiales`, method: 'get', params: { buscar } })
}

/** Lo de los requerimientos aprobados que ningún proveedor atendió: { data: [{ id, requerimiento, tipo, obra, descripcion, unidad, cantidad, proveedor, observado, lista, … }] } */
export function pendientesDeRequerimientos() {
  return request({ url: `${BASE}/pendientes`, method: 'get' })
}

export function listarCotizaciones(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verCotizacion(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

/** datos: { moneda_id, items: [{ material_id | descripcion + unidad_medida_id, cantidad, comentario }] } */
export function crearCotizacion(datos) {
  return request({ url: BASE, method: 'post', data: datos })
}

export function actualizarCotizacion(id, datos) {
  return request({ url: `${BASE}/${id}`, method: 'put', data: datos })
}

export function borrarCotizacion(id) {
  return request({ url: `${BASE}/${id}`, method: 'delete' })
}

export function enviarCotizacion(id, proveedorIds) {
  return request({ url: `${BASE}/${id}/enviar`, method: 'post', data: { proveedor_ids: proveedorIds } })
}

export function anularCotizacion(id, motivo) {
  return request({ url: `${BASE}/${id}/anular`, method: 'post', data: { motivo } })
}

export function descargarPlantillaCotizacion() {
  return request({ url: `${BASE}/plantilla`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** Lee el Excel y devuelve las filas revisadas (no guarda nada). */
export function importarExcelCotizacion(archivo) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  return request({ url: `${BASE}/importar`, method: 'post', data: datos, timeout: 120000 })
}
