import request from '@/utils/request'

// Correos que reciben las facturas y guías de los proveedores (más
// adelante Logística les enviará el XML y el PDF). `actor`: 'staff'
// (gerente) o 'empleado' (área con el módulo Logística): la misma lista,
// cada uno por su ruta.

/** { data: [{ id, correo, recibe, activo }], recibe: [{ valor, texto }] } */
export function listarCorreosRecepcion(actor = 'staff') {
  return request({ url: `/${actor}/correos-recepcion`, method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve la lista al día.
 */
export function guardarLoteCorreosRecepcion(filas, actor = 'staff') {
  return request({ url: `/${actor}/correos-recepcion/lote`, method: 'put', data: { filas } })
}
