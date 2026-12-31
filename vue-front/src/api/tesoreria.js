import request from '@/utils/request'

/** «Pagar a proveedores» (Tesorería). */
const T = '/empleado/tesoreria/pagos'

/** vista 'pendientes': { data, hoy, totales }; vista 'pagados': { data, total, por_pagina } */
export function listarPagosTesoreria(params) {
  return request({ url: T, method: 'get', params })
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
