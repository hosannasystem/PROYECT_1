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

/** { orden, productos, almacen_sugerido_id } */
export function prepararEnvioAlmacen(ordenId) {
  return request({ url: `${E}/preparar/${ordenId}`, method: 'get' })
}

export function verEnvioAlmacen(id) {
  return request({ url: `${E}/${id}`, method: 'get' })
}

/** datos: { orden_id, almacen_id, items: [{ orden_item_id, cantidad }], guia_serie, guia_numero, guia_fecha } */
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
