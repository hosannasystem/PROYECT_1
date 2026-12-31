import request from '@/utils/request'

// Comprobantes de los proveedores (Bloque E3).

// «Mis comprobantes» del proveedor.
const P = '/proveedor/comprobantes'

/** { tipos_comprobante, con_informe, puede_enviar, motivo_no_envia, max_mb } */
export function opcionesComprobantes() {
  return request({ url: `${P}/opciones`, method: 'get' })
}

/** Sus órdenes enviadas con lo facturado y lo pendiente. */
export function ordenesPorFacturar(params) {
  return request({ url: `${P}/ordenes`, method: 'get', params })
}

/** { data, total, conteo, rechazados: ['FACTURA E001-5'] } */
export function listarMisComprobantes(params) {
  return request({ url: P, method: 'get', params })
}

export function verMiComprobante(id) {
  return request({ url: `${P}/${id}`, method: 'get' })
}

export function registrarComprobante(datos) {
  return request({ url: P, method: 'post', data: datos })
}

export function corregirComprobante(id, datos) {
  return request({ url: `${P}/${id}`, method: 'put', data: datos })
}

export function borrarComprobante(id) {
  return request({ url: `${P}/${id}`, method: 'delete' })
}

/** archivos: { factura_pdf, factura_xml, guia_pdf?, guia_xml? } (File). Van por correo; no se guardan. */
export function enviarComprobante(id, archivos) {
  const datos = new FormData()
  Object.entries(archivos).forEach(([k, f]) => f && datos.append(k, f))
  return request({ url: `${P}/${id}/enviar`, method: 'post', data: datos, timeout: 120000 })
}

export function anularComprobante(id, motivo) {
  return request({ url: `${P}/${id}/anular`, method: 'post', data: { motivo }, timeout: 60000 })
}

// «Comprobantes recibidos» (Logística, Contabilidad y Administración).
const R = '/empleado/comprobantes-recibidos'

/** { data, total, conteo, totales: [{ moneda, monto, cantidad }], ve: 'todo' | 'sus_proyectos' } */
export function listarComprobantesRecibidos(params) {
  return request({ url: R, method: 'get', params })
}

export function verComprobanteRecibido(id) {
  return request({ url: `${R}/${id}`, method: 'get' })
}

/** El administrador lo aprueba o rechaza: revision 'aprobada' | 'rechazada' (con motivo). */
export function revisarComprobante(id, revision, motivo) {
  return request({ url: `${R}/${id}/revisar`, method: 'post', data: { revision, motivo } })
}

/** PDF de la orden del comprobante (Blob). */
export function pdfOrdenDeComprobante(id) {
  return request({ url: `${R}/${id}/orden-pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}
