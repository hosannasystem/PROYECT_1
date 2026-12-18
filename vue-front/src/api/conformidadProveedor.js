import request from '@/utils/request'

// «Conformidad de material recepcionado en almacén» del proveedor (Bloque F).
const P = '/proveedor/conformidad'

/** { puede_enviar, motivo_no_envia, max_mb, hoy } */
export function opcionesConformidad() {
  return request({ url: `${P}/opciones`, method: 'get' })
}

/** params: { ver: 'observados'|'todos', buscar } */
export function listarConformidad(params) {
  return request({ url: P, method: 'get', params })
}

/** EDITAR: datos { fecha_compromiso, guia, cantidad, comentario_proveedor } */
export function guardarReingreso(itemId, datos) {
  return request({ url: `${P}/${itemId}/reingreso`, method: 'put', data: datos })
}

export function borrarReingreso(itemId) {
  return request({ url: `${P}/${itemId}/reingreso`, method: 'delete' })
}

/** ENVIAR con el PDF de la guía. */
export function enviarReingreso(itemId, pdf) {
  const datos = new FormData()
  datos.append('guia_pdf', pdf)
  return request({ url: `${P}/${itemId}/reingreso/enviar`, method: 'post', data: datos, timeout: 120000 })
}
