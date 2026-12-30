import request from '@/utils/request'

// «Valorización a proveedores»: quién la elabora y quién la aprueba en cada proyecto (gerente).

/** { opciones: [{ valor, elabora, aprueban }], proyectos: [{ id, codigo, nombre, opcion, opcion_efectiva, elabora: { texto, personas }, aprueban }] } */
export function verFlujoValorizacionProveedor() {
  return request({ url: '/staff/flujo-valorizacion-proveedor', method: 'get' })
}

/** opcion: 'A'…'E', o null en un adicional para usar la de su proyecto principal. */
export function guardarFlujoValorizacionProveedor(proyectoId, opcion) {
  return request({ url: `/staff/flujo-valorizacion-proveedor/${proyectoId}`, method: 'put', data: { opcion } })
}
