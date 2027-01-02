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

/** Igual que prepararOrden, con lo que el almacén recibió conforme en una guía. */
export function prepararOrdenRecibida(envioAlmacenId) {
  return request({ url: `/empleado/ordenes/preparar-recibido/${envioAlmacenId}`, method: 'get' })
}

/** La orden de servicio de una valorización, como quedaría: { data: orden }. de: 'valorizacion' (equipos) | 'alimentacion' | 'hospedaje' */
export function prepararOrdenValorizacion(valorizacionId, de = 'valorizacion') {
  return request({ url: `/empleado/ordenes/preparar-${de}/${valorizacionId}`, method: 'get' })
}

export function generarOrdenValorizacion(valorizacionId, condicionPagoId, de = 'valorizacion') {
  return request({ url: `/empleado/ordenes/${de}/${valorizacionId}`, method: 'post', data: { condicion_pago_id: condicionPagoId } })
}

/** datos: { requerimiento_envio_id | envio_almacen_id (guía recibida), moneda_id, condicion_pago_id, incluye_igv, items: [{ asignacion_id, precio, cotizacion_precio_envio_id }] } */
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

// Aprobación de órdenes: el gerente (staff) y el administrador (empleado).
const BASE_APROBAR = { staff: '/staff/ordenes', empleado: '/empleado/aprobacion-ordenes' }

/** { pendientes } */
export function resumenAprobarOrdenes(actor) {
  return request({ url: `${BASE_APROBAR[actor]}/resumen`, method: 'get' })
}

/** params: vista (pendientes|todas|consulta: también las que aprueba otro), estado (en consulta), ambito (proyecto|corporativo), buscar, page, por_pagina → { data, total, pendientes, quien } */
export function listarAprobarOrdenes(actor, params) {
  return request({ url: BASE_APROBAR[actor], method: 'get', params })
}

/** La orden completa + puede_decidir. */
export function verAprobarOrden(actor, id) {
  return request({ url: `${BASE_APROBAR[actor]}/${id}`, method: 'get' })
}

/** data.acepta_exceso: el gerente ya vio que pasa lo presupuestado. */
export function aprobarOrden(actor, id, data = {}) {
  return request({ url: `${BASE_APROBAR[actor]}/${id}/aprobar`, method: 'post', data })
}

export function rechazarOrden(actor, id, motivo) {
  return request({ url: `${BASE_APROBAR[actor]}/${id}/rechazar`, method: 'post', data: { motivo } })
}

/** El requerimiento de la orden en PDF (Blob). */
export function pdfRequerimientoDeOrden(actor, id) {
  return request({ url: `${BASE_APROBAR[actor]}/${id}/requerimiento-pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** La orden en PDF (Blob). actor: 'logistica' | 'staff' | 'empleado' (aprobador) | 'proveedor'. */
export function pdfOrden(actor, id) {
  const base = { logistica: '/empleado/ordenes', staff: '/staff/ordenes', empleado: '/empleado/aprobacion-ordenes', proveedor: '/proveedor/ordenes' }
  return request({ url: `${base[actor]}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

// Enviar al proveedor (Logística).

/** { message, correo: { configurado, enviado, error }, data } */
export function enviarOrdenProveedor(id) {
  return request({ url: `/empleado/ordenes/${id}/enviar-proveedor`, method: 'post', timeout: 60000 })
}

export function reenviarCorreoOrden(id) {
  return request({ url: `/empleado/ordenes/${id}/correo`, method: 'post', timeout: 60000 })
}

/** { url (wa.me con el mensaje), data } */
export function whatsappOrden(id) {
  return request({ url: `/empleado/ordenes/${id}/whatsapp`, method: 'post' })
}

// «Mis órdenes» del proveedor.

/** params: vista (nuevas|todas), buscar, page → { data, total, resumen: { nuevas, todas } } */
export function listarOrdenesProveedor(params) {
  return request({ url: '/proveedor/ordenes', method: 'get', params })
}

export function verOrdenProveedor(id) {
  return request({ url: `/proveedor/ordenes/${id}`, method: 'get' })
}
