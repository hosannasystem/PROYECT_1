import request from '@/utils/request'

// «Ver stock de materiales» (Almacén, paso 3): material + área + ubicación.
// actor 'empleado' con vista 'almacen' (responsable: también actualiza la
// ubicación) | 'consulta' (residente y administradores) | 'area' («Stock de
// mi área»); actor 'staff' = gerente (solo ver).

const base = (actor) => (actor === 'staff' ? '/staff/stock-materiales' : '/empleado/stock-materiales')
const conVista = (actor, vista, params = {}) => (actor === 'staff' ? params : { vista, ...params })

/** { vista, puede_mover, almacenes: [{ id, codigo, nombre, tipo_texto, proyecto, responsable }], areas } */
export function opcionesStock(actor, vista) {
  return request({ url: `${base(actor)}/opciones`, method: 'get', params: conVista(actor, vista) })
}

/** params: { almacen_id, buscar } → { data: filas, puede_mover } */
export function listarStock(actor, vista, params) {
  return request({ url: base(actor), method: 'get', params: conVista(actor, vista, params) })
}

/** params: { almacen_id, material_id | descripcion, unidad_medida_id, area_id } → { data: [{ fecha, desde, hasta, cantidad, quien, area, descripcion }] } */
export function historialStock(actor, vista, params) {
  return request({ url: `${base(actor)}/historial`, method: 'get', params: conVista(actor, vista, params) })
}

/** Solo el responsable. cambios: [{ almacen_id, material_id, descripcion, unidad_medida_id, area_id, ubicacion, hasta, cantidad }] */
export function actualizarUbicaciones(cambios) {
  return request({ url: '/empleado/stock-materiales/ubicaciones', method: 'post', data: { vista: 'almacen', cambios } })
}
