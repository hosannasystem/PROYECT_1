import request from '@/utils/request'

// «Vales de salida» del área: pide al almacén de su proyecto el material en stock.
const BASE = '/empleado/vales-salida'

/** { lugares: [{ empleado_id, area_id, area, proyecto, digitador, jefes, almacenes }], estados, maximo_items } */
export function opcionesVales() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

/** { filas: [{ clave, material_id, codigo, descripcion, unidad_medida_id, unidad, area_id, area, ubicacion, codigo_inventario, stock, disponible, sin_requerimiento, requerimientos }], partidas } */
export function disponiblesVale(empleadoId, almacenId, valeId) {
  return request({ url: `${BASE}/disponibles`, method: 'get', params: { empleado_id: empleadoId, almacen_id: almacenId, vale_id: valeId || undefined } })
}

export function listarVales(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verVale(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

/** datos: { empleado_id, almacen_id, observaciones, items, solicitar } */
export function crearVale(datos) {
  return request({ url: BASE, method: 'post', data: datos })
}

/** datos: { empleado_id, observaciones, items, solicitar } */
export function guardarVale(id, datos) {
  return request({ url: `${BASE}/${id}`, method: 'put', data: datos })
}

export function borrarVale(id) {
  return request({ url: `${BASE}/${id}`, method: 'delete' })
}

export function anularVale(id, motivo) {
  return request({ url: `${BASE}/${id}/anular`, method: 'post', data: { motivo } })
}

// «Autorizar vales»: el área elegida en «Flujo de vales».
const AUT = '/empleado/autorizar-vales'

/** vista: 'pendientes' | 'todos' → { data, pendientes } */
export function bandejaAutorizar(vista) {
  return request({ url: AUT, method: 'get', params: { vista } })
}

export function verParaAutorizar(id) {
  return request({ url: `${AUT}/${id}`, method: 'get' })
}

export function autorizarVale(id) {
  return request({ url: `${AUT}/${id}/autorizar`, method: 'post' })
}

export function rechazarVale(id, motivo) {
  return request({ url: `${AUT}/${id}/rechazar`, method: 'post', data: { motivo } })
}

/** PDF A5 del vale como se pidió, desde que se solicita. */
export function pdfVale(id) {
  return request({ url: `${BASE}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** PDF A5 de una salida (entrega) del vale, para el área. */
export function pdfSalidaVale(id, numero) {
  return request({ url: `/empleado/vales-salida/${id}/salidas/${numero}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** Herramientas por devolver de sus áreas. params: { buscar, vencidas } → { data: [persona con filas], totales, hoy } */
export function porDevolverArea(params) {
  return request({ url: `${BASE}/por-devolver`, method: 'get', params })
}
