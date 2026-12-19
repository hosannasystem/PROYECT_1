import request from '@/utils/request'

// Codificación para inventario (Almacén, paso 4). El empleado elige la vista:
// 'almacen' (responsable: codifica, corrige y quita) o 'consulta' (solo ver).
// El gerente (actor 'staff') solo ve.
const base = (actor) => (actor === 'staff' ? '/staff/codificacion-almacen' : '/empleado/codificacion-almacen')
const conVista = (actor, vista, params = {}) => (actor === 'staff' ? params : { vista, ...params })
const URL_EMPLEADO = '/empleado/codificacion-almacen'

/** Almacenes que ve y si puede codificar. */
export function opcionesCodificacion(actor, vista) {
  return request({ url: `${base(actor)}/opciones`, method: 'get', params: conVista(actor, vista) })
}

/** Áreas con sus requerimientos recibidos en el almacén. */
export function requerimientosCodificacion(almacenId) {
  return request({ url: `${URL_EMPLEADO}/requerimientos`, method: 'get', params: { vista: 'almacen', almacen_id: almacenId } })
}

/** Lo recibido con el requerimiento, por material: recibido, codificados y por codificar. */
export function pendientesCodificacion(almacenId, requerimientoId) {
  return request({ url: `${URL_EMPLEADO}/pendientes`, method: 'get', params: { vista: 'almacen', almacen_id: almacenId, requerimiento_id: requerimientoId } })
}

/** Guarda los códigos: items = [{ material_id, descripcion, unidad_medida_id, area_id, codigo }], uno por unidad. */
export function guardarCodigos(almacenId, requerimientoId, items) {
  return request({ url: URL_EMPLEADO, method: 'post', data: { vista: 'almacen', almacen_id: almacenId, requerimiento_id: requerimientoId, items } })
}

/** Lo codificado; params: almacen_id, requerimiento_id, buscar, quitados. */
export function listarCodigos(actor, vista, params = {}) {
  return request({ url: base(actor), method: 'get', params: conVista(actor, vista, params) })
}

export function corregirCodigo(id, codigo) {
  return request({ url: `${URL_EMPLEADO}/${id}`, method: 'put', data: { vista: 'almacen', codigo } })
}

export function quitarCodigo(id) {
  return request({ url: `${URL_EMPLEADO}/${id}/quitar`, method: 'post', data: { vista: 'almacen' } })
}
