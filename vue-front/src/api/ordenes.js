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

// «Elaborar orden» (Logística).

export function opcionesOrdenes() {
  return request({ url: '/empleado/ordenes/opciones', method: 'get' })
}

/** Por requerimiento y proveedor: productos atendidos que aún no están en una orden. */
export function porGenerarOrdenes(params) {
  return request({ url: '/empleado/ordenes/por-generar', method: 'get', params })
}

/** { data, total, conteo, por_generar } */
export function listarOrdenes(params) {
  return request({ url: '/empleado/ordenes', method: 'get', params })
}

export function prepararOrden(envioId) {
  return request({ url: `/empleado/ordenes/preparar/${envioId}`, method: 'get' })
}

/** datos: { requerimiento_envio_id, moneda_id, condicion_pago_id, incluye_igv, items: [{ asignacion_id, precio, cotizacion_precio_envio_id }] } */
export function generarOrden(datos) {
  return request({ url: '/empleado/ordenes', method: 'post', data: datos })
}

export function verOrden(id) {
  return request({ url: `/empleado/ordenes/${id}`, method: 'get' })
}

export function guardarOrden(id, datos) {
  return request({ url: `/empleado/ordenes/${id}`, method: 'put', data: datos })
}

export function enviarOrdenAprobacion(id) {
  return request({ url: `/empleado/ordenes/${id}/enviar-aprobacion`, method: 'post' })
}

export function anularOrden(id, motivo) {
  return request({ url: `/empleado/ordenes/${id}/anular`, method: 'post', data: { motivo } })
}
