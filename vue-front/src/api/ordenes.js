import request from '@/utils/request'

// Órdenes de compra y servicio (Bloque E2).

// Términos y condiciones (Logística): una lista por tipo de orden.

/** { data: [{ id, nombre, abreviatura, activo, terminos: [texto] }] } */
export function listarTerminosOrden() {
  return request({ url: '/empleado/terminos-orden', method: 'get' })
}

/** Guarda la lista completa de un tipo de orden (en orden). */
export function guardarTerminosOrden(tipoOrdenId, terminos) {
  return request({ url: `/empleado/terminos-orden/${tipoOrdenId}`, method: 'put', data: { terminos } })
}

// Condiciones de pago (Logística).

/** { data: [{ id, nombre, activo, en_uso }] } */
export function listarCondicionesPago() {
  return request({ url: '/empleado/condiciones-pago', method: 'get' })
}

/** Filas nuevas (sin id) y corregidas (con id); todo o nada (errores `filas.N.campo`). */
export function guardarCondicionesPago(filas) {
  return request({ url: '/empleado/condiciones-pago/lote', method: 'put', data: { filas } })
}

export function eliminarCondicionPago(id) {
  return request({ url: `/empleado/condiciones-pago/${id}`, method: 'delete' })
}

// Quién aprueba las órdenes (solo el gerente).

export function verAprobacionOrdenes() {
  return request({ url: '/staff/aprobacion-ordenes', method: 'get' })
}

/** modo: gerente | administrador | ambos */
export function guardarAprobacionOrdenes(modo) {
  return request({ url: '/staff/aprobacion-ordenes', method: 'put', data: { modo } })
}
