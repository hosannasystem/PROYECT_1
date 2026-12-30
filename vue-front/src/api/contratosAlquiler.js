import request from '@/utils/request'

// «Contratos de alquiler» de equipos. quien: 'empleado' (administrador corporativo) | 'staff' (gerente).

/** { proyectos: [{ id, codigo, nombre }] } */
export function opcionesContratos(quien) {
  return request({ url: `/${quien}/contratos-alquiler/opciones`, method: 'get' })
}

/** { proveedores: [{ clave, ruc, nombre, equipos }], monedas, igv, contratos: [{ …, items, montos }] } */
export function verContratos(quien, proyectoId) {
  return request({ url: `/${quien}/contratos-alquiler/${proyectoId}`, method: 'get' })
}

/** Crea (sin id) o cambia un contrato; devuelve lo mismo que verContratos. */
export function guardarContrato(quien, proyectoId, id, data) {
  return request({ url: `/${quien}/contratos-alquiler/${proyectoId}${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data })
}

export function quitarContrato(quien, proyectoId, contrato) {
  return request({ url: `/${quien}/contratos-alquiler/${proyectoId}/${contrato.id}`, method: 'delete', params: { version: contrato.version } })
}
