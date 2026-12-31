import request from '@/utils/request'

/** «Programar pagos» (Logística): los comprobantes de los proveedores que todavía no se pagan. */
const P = '/empleado/programar-pagos'

/** { data, conteo: por situación, totales: por moneda, hoy, aviso: días antes del vencimiento } */
export function listarPagos(params) {
  return request({ url: P, method: 'get', params })
}

/** Pone o cambia la fecha de pago (AAAA-MM-DD); el número sale solo. */
export function programarPago(id, fecha) {
  return request({ url: `${P}/${id}`, method: 'put', data: { fecha } })
}

export function quitarProgramacion(id) {
  return request({ url: `${P}/${id}`, method: 'delete' })
}

/** cual: 'orden' u 'origen' (el requerimiento o la valorización). */
export function pdfDePago(id, cual) {
  return request({ url: `${P}/${id}/${cual}-pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}
