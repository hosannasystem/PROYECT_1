import request from '@/utils/request'

/** «Préstamos». quien: 'empleado' (Tesorería o administrador corporativo) | 'staff' (gerente). */
const base = (quien) => (quien === 'staff' ? '/staff/prestamos' : '/empleado/prestamos')

/** filtro: { desde, hasta, estado, buscar, pagina } → { data, total, pagina, por_pagina, totales, avisos, realiza, ingresos_por, estados, hoy, dias } */
export function listarPrestamos(quien, filtro) {
  return request({ url: base(quien), method: 'get', params: filtro })
}

export function descargarPrestamos(quien, filtro) {
  return request({ url: `${base(quien)}/excel`, method: 'get', params: filtro, responseType: 'blob', timeout: 120000 })
}

/** { clientes (cajas y socios), monedas, cuentas, max_cuotas } */
export function opcionesPrestamo(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { prestamo, cuotas, recibido } */
export function verPrestamo(quien, id) {
  return request({ url: `${base(quien)}/${id}`, method: 'get' })
}

/** datos: { cliente_id, descripcion, fin, tiempo, moneda_id, monto, fecha, cuenta_empresa_id, monto_cuenta, operacion, cuotas: [{ vencimiento, monto, interes }], otro }. Con 409 y «parecido»: ya hay un abono igual; se repite con otro = true. */
export function guardarPrestamo(quien, id, datos) {
  return request({ url: id ? `${base(quien)}/${id}` : base(quien), method: id ? 'put' : 'post', data: datos })
}

export function anularPrestamo(quien, id, motivo) {
  return request({ url: `${base(quien)}/${id}/anular`, method: 'post', data: { motivo } })
}

/** datos: { fecha, cuenta_empresa_id, monto_cuenta, operacion, otro } */
export function pagarCuota(quien, id, numero, datos) {
  return request({ url: `${base(quien)}/${id}/cuotas/${numero}/pagar`, method: 'post', data: datos })
}

export function anularPagoCuota(quien, id, numero, motivo) {
  return request({ url: `${base(quien)}/${id}/cuotas/${numero}/anular`, method: 'post', data: { motivo } })
}

/** «Deuda a prestamistas». filtro: { vista: 'pendientes' | 'pagadas', filtro, buscar, pagina } → { data, total, pagina, por_pagina, totales, resumen, deuda, hoy, dias, realiza } */
export function listarCuotas(quien, filtro) {
  return request({ url: `${base(quien)}/cuotas`, method: 'get', params: filtro })
}

/** formato: 'excel' | 'pdf' (solo lo que falta pagar) */
export function descargarCuotas(quien, formato, filtro) {
  return request({ url: `${base(quien)}/cuotas/${formato}`, method: 'get', params: filtro, responseType: 'blob', timeout: 120000 })
}
