import request from '@/utils/request'

// Inventario inicial desde Excel (Almacén, pasos 4-5-6). El empleado elige
// la vista: 'almacen' (responsable: importa y anula) o 'consulta' (solo ver).
// El gerente (actor 'staff') solo ve.
const base = (actor) => (actor === 'staff' ? '/staff/inventario-almacen' : '/empleado/inventario-almacen')
const conVista = (actor, vista, params = {}) => (actor === 'staff' ? params : { vista, ...params })

/** Almacenes que ve, si puede importar, estados y condiciones. */
export function opcionesInventario(actor, vista) {
  return request({ url: `${base(actor)}/opciones`, method: 'get', params: conVista(actor, vista) })
}

/** Subidas (la más nueva primero); params: almacen_id. */
export function listarInventarios(actor, vista, params = {}) {
  return request({ url: base(actor), method: 'get', params: conVista(actor, vista, params) })
}

/** Una subida con sus filas y los códigos que ya se movieron. */
export function verInventario(actor, vista, id) {
  return request({ url: `${base(actor)}/${id}`, method: 'get', params: conVista(actor, vista) })
}

/** El Excel modelo (.xlsx) con desplegables de unidad, estado y condición. */
export function descargarModeloInventario() {
  return request({ url: '/empleado/inventario-almacen/modelo', method: 'get', params: { vista: 'almacen' }, responseType: 'blob', timeout: 60000 })
}

/**
 * Sube el archivo al almacén. Sin `guardar` solo lo revisa ({ filas: [{ fila,
 * item, ..., errores }], total, con_errores }); con `guardar` lo importa todo
 * (o nada, con 422) y devuelve además { message, inventario }.
 */
export function importarInventario(almacenId, archivo, guardar = false) {
  const datos = new FormData()
  datos.append('vista', 'almacen')
  datos.append('almacen_id', almacenId)
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  return request({ url: '/empleado/inventario-almacen/importar', method: 'post', data: datos, timeout: 120000 })
}

/** Anula una subida completa (solo si no se movió nada de ella). */
export function anularInventario(id) {
  return request({ url: `/empleado/inventario-almacen/${id}/anular`, method: 'post', data: { vista: 'almacen' } })
}
