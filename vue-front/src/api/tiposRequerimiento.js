import request from '@/utils/request'

// Tipos de requerimiento de la empresa (SERVICIOS, MATERIALES...), cada
// uno con el tipo de orden que genera. `actor`: 'staff' (gerente) o
// 'empleado' (área con Logística o Administración): la misma lista, cada
// uno por su ruta.

/**
 * { data: [{ id, nombre, codigo, tipo_orden_id, activo, tipo_orden: { id, nombre, abreviatura, activo } }],
 *   tipos_orden: [{ id, nombre, abreviatura, activo }] }, ordenados por código.
 */
export function listarTiposRequerimiento(actor = 'staff') {
  return request({ url: `/${actor}/tipos-requerimiento`, method: 'get' })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve lo mismo que listar, al día.
 */
export function guardarLoteTiposRequerimiento(filas, actor = 'staff') {
  return request({ url: `/${actor}/tipos-requerimiento/lote`, method: 'put', data: { filas } })
}
