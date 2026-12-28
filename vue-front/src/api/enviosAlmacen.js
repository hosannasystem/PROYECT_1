import request from '@/utils/request'

// «Envío a almacén» del logístico (Bloque F): de una orden enviada al
// proveedor, se marcan los productos que llegan, se elige el almacén, se
// registra la guía y se manda su PDF al «correo de guías» del almacén.
const E = '/empleado/envios-almacen'

/** { almacenes, tipos, estados, estados_item, correo_envio } */
export function opcionesEnviosAlmacen() {
  return request({ url: `${E}/opciones`, method: 'get' })
}

/** Órdenes enviadas al proveedor. params: { ver: 'pendientes'|'todas', buscar, page, por_pagina } */
export function listarOrdenesEnvio(params) {
  return request({ url: `${E}/ordenes`, method: 'get', params })
}

/** Cierra el faltante de un producto observado (guía sin orden). datos: { cantidad (la que se acepta), motivo } */
export function cerrarFaltanteEnvio(envioId, itemId, datos) {
  return request({ url: `${E}/${envioId}/items/${itemId}/cerrar-faltante`, method: 'post', data: datos })
}

/** { orden, productos, almacen_sugerido_id } */
export function prepararEnvioAlmacen(ordenId) {
  return request({ url: `${E}/preparar/${ordenId}`, method: 'get' })
}

/** Requerimientos con la orden «después de recibir» (una fila por proveedor). Mismos params y forma que las órdenes. */
export function listarSinOrdenEnvio(params) {
  return request({ url: `${E}/sin-orden`, method: 'get', params })
}

/** { orden (sin número), productos (con precios sugeridos), almacen_sugerido_id, moneda_id, incluye_igv } */
export function prepararEnvioSinOrden(requerimientoEnvioId) {
  return request({ url: `${E}/preparar-sin-orden/${requerimientoEnvioId}`, method: 'get' })
}

export function verEnvioAlmacen(id) {
  return request({ url: `${E}/${id}`, method: 'get' })
}

/** datos: { orden_id, almacen_id, items: [{ orden_item_id, cantidad }], guia_serie, guia_numero, guia_fecha }.
 * Sin orden: { requerimiento_envio_id, moneda_id, incluye_igv, items: [{ asignacion_id, cantidad, precio, cotizacion_precio_envio_id }], … } */
export function crearEnvioAlmacen(datos) {
  return request({ url: E, method: 'post', data: datos })
}

export function corregirEnvioAlmacen(id, datos) {
  return request({ url: `${E}/${id}`, method: 'put', data: datos })
}

export function borrarEnvioAlmacen(id) {
  return request({ url: `${E}/${id}`, method: 'delete' })
}

/** Sube el PDF de la guía y la manda al correo de guías del almacén. */
export function enviarGuiaAlmacen(id, pdf) {
  const datos = new FormData()
  datos.append('guia_pdf', pdf)
  return request({ url: `${E}/${id}/enviar`, method: 'post', data: datos, timeout: 120000 })
}

export function anularEnvioAlmacen(id, motivo) {
  return request({ url: `${E}/${id}/anular`, method: 'post', data: { motivo } })
}
