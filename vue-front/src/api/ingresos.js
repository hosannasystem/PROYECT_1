import request from '@/utils/request'

/** «Ingresos» (ventas). quien: 'empleado' (Tesorería o administrador corporativo) | 'staff' (gerente). */
const base = (quien) => (quien === 'staff' ? '/staff/ingresos' : '/empleado/ingresos')

/** filtro: { desde, hasta, tipo, estado, buscar, pagina } → { data, total, pagina, por_pagina, totales, realiza, ingresos_por, tipos, estados, monedas, hoy } */
export function listarIngresos(quien, filtro) {
  return request({ url: base(quien), method: 'get', params: filtro })
}

export function descargarIngresos(quien, filtro) {
  return request({ url: `${base(quien)}/excel`, method: 'get', params: filtro, responseType: 'blob', timeout: 120000 })
}

/** Los activos, para elegir */
export function clientesParaIngreso(quien) {
  return request({ url: `${base(quien)}/clientes`, method: 'get' })
}

/** datos: { tipo, cliente_id, descripcion, serie, numero, fecha_emision, fecha_vencimiento, moneda_id, total, detraccion } */
export function guardarIngreso(quien, id, datos) {
  return request({ url: id ? `${base(quien)}/${id}` : base(quien), method: id ? 'put' : 'post', data: datos })
}

export function anularIngreso(quien, id, motivo) {
  return request({ url: `${base(quien)}/${id}/anular`, method: 'post', data: { motivo } })
}

/** { ingreso, partes, pagos, cuentas } */
export function pagosDeIngreso(quien, id) {
  return request({ url: `${base(quien)}/${id}/pagos`, method: 'get' })
}

/** datos: { parte: 'corriente' | 'detraccion', monto, fecha, cuenta_empresa_id, monto_cuenta, operacion, otro }. Con 409 y «parecido»: ya hay un abono igual; se repite con otro = true. */
export function registrarPagoIngreso(quien, id, datos) {
  return request({ url: `${base(quien)}/${id}/pagos`, method: 'post', data: datos })
}

export function anularPagoIngreso(quien, id, pago, motivo) {
  return request({ url: `${base(quien)}/${id}/pagos/${pago}/anular`, method: 'post', data: { motivo } })
}
