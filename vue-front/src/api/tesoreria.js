import request from '@/utils/request'

/** «Pagar a proveedores» (Tesorería). */
const T = '/empleado/tesoreria/pagos'

/** vista 'pendientes': { data, hoy, totales }; vista 'pagados' (con desde y hasta opcionales): { data, total, por_pagina, totales } */
export function listarPagosTesoreria(params) {
  return request({ url: T, method: 'get', params })
}

/** Lo pendiente. formato: 'pdf' | 'excel'; filtro: { buscar, tipo: de comprobante, filtro: 'atrasados' | 'hoy' | 'semana' | 'detraccion' } */
export function descargarPorPagar(formato, filtro) {
  return request({ url: `${T}/${formato}`, method: 'get', params: filtro, responseType: 'blob', timeout: 120000 })
}

/** Excel de todo lo pagado que se encuentra (no solo la página). filtro: { buscar, tipo, desde, hasta } */
export function descargarPagados(filtro) {
  return request({ url: `${T}/pagados/excel`, method: 'get', params: filtro, responseType: 'blob', timeout: 180000 })
}

/** { empresa: [cuentas con saldo, de donde sale], proveedor: [cuentas], detraccion: [cuentas] } */
export function cuentasDePago(id) {
  return request({ url: `${T}/${id}/cuentas`, method: 'get' })
}

export function reprogramarPago(id, fecha, comentario) {
  return request({ url: `${T}/${id}/reprogramar`, method: 'post', data: { fecha, comentario } })
}

/** datos: { tipo: 'proveedor' | 'detraccion', fecha, banco, cuenta, operacion, cuenta_empresa_id, monto_cuenta: si es en otra moneda } */
export function registrarPago(id, datos) {
  return request({ url: `${T}/${id}/pagar`, method: 'post', data: datos })
}

export function anularPago(id, tipo, motivo) {
  return request({ url: `${T}/${id}/anular/${tipo}`, method: 'post', data: { motivo } })
}
