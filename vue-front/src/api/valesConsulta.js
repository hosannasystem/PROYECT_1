import request from '@/utils/request'

// «Consulta de vales» (solo ver): residente, administradores, logístico ('empleado') y gerente ('staff').
const base = (quien) => (quien === 'staff' ? '/staff/vales-consulta' : '/empleado/vales-consulta')

/** { almacenes, estados_salida, estados_entrada, tipos_salida, tipos_entrada } */
export function opcionesConsultaVales(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** clase: 'salidas' | 'entradas'. params: { almacen_id, estado, tipo, desde, hasta, buscar, page, por_pagina } → { data, total, por_estado } */
export function listarConsultaVales(quien, clase, params) {
  return request({ url: `${base(quien)}/${clase}`, method: 'get', params })
}

/** clase: 'salidas' | 'entradas' | 'por-devolver' */
export function excelConsultaVales(quien, clase, params) {
  return request({ url: `${base(quien)}/${clase}/excel`, method: 'get', params, responseType: 'blob', timeout: 120000 })
}

/** PDF A5 del vale de salida como se pidió. */
export function pdfValeConsulta(quien, id) {
  return request({ url: `${base(quien)}/salidas/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function pdfSalidaConsulta(quien, id, numero) {
  return request({ url: `${base(quien)}/salidas/${id}/salidas/${numero}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function pdfEntradaConsulta(quien, id) {
  return request({ url: `${base(quien)}/entradas/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** params: { almacen_id, buscar, vencidas } → { data, totales, hoy } */
export function porDevolverConsulta(quien, params) {
  return request({ url: `${base(quien)}/por-devolver`, method: 'get', params })
}
