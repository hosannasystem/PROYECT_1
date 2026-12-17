import request from '@/utils/request'

// «Precios de proveedor»: actor 'staff' (gerente) o 'empleado'
// (administrador corporativo, que aprueba; Logística, que solo mira).

const base = (actor) => (actor === 'staff' ? '/staff/precios-proveedor' : '/empleado/precios-proveedor')

export function resumenPrecios(actor) {
  return request({ url: `${base(actor)}/resumen`, method: 'get' })
}

export function proveedoresConListas(actor, params) {
  return request({ url: `${base(actor)}/proveedores`, method: 'get', params })
}

export function listasDeProveedor(actor, proveedorId) {
  return request({ url: `${base(actor)}/proveedores/${proveedorId}/listas`, method: 'get' })
}

export function listasEnviadas(actor, params) {
  return request({ url: `${base(actor)}/listas`, method: 'get', params })
}

export function preciosDeProveedor(actor, cotizacionId, proveedorId) {
  return request({ url: `${base(actor)}/listas/${cotizacionId}/proveedores/${proveedorId}`, method: 'get' })
}

export function cuadroComparativo(actor, cotizacionId) {
  return request({ url: `${base(actor)}/listas/${cotizacionId}/comparativo`, method: 'get' })
}

export function historialPrecios(actor, params) {
  return request({ url: `${base(actor)}/historial`, method: 'get', params })
}

/** decisiones: [{ envio_id, aprueba }] */
export function decidirPrecios(actor, decisiones) {
  return request({ url: `${base(actor)}/decidir`, method: 'post', data: { decisiones } })
}
