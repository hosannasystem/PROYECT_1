import request from '@/utils/request'

/** «Pagar a proveedores» (Tesorería). */
const T = '/empleado/tesoreria/pagos'

/** vista 'pendientes': { data, hoy, totales }; vista 'pagados': { data, total, por_pagina } */
export function listarPagosTesoreria(params) {
  return request({ url: T, method: 'get', params })
}

/** { proveedor: [cuentas], detraccion: [cuentas] } del proveedor. */
export function cuentasDePago(id) {
  return request({ url: `${T}/${id}/cuentas`, method: 'get' })
}

export function reprogramarPago(id, fecha, comentario) {
  return request({ url: `${T}/${id}/reprogramar`, method: 'post', data: { fecha, comentario } })
}

/** datos: { tipo: 'proveedor' | 'detraccion', fecha, banco, cuenta, operacion } */
export function registrarPago(id, datos) {
  return request({ url: `${T}/${id}/pagar`, method: 'post', data: datos })
}

export function anularPago(id, tipo, motivo) {
  return request({ url: `${T}/${id}/anular/${tipo}`, method: 'post', data: { motivo } })
}
