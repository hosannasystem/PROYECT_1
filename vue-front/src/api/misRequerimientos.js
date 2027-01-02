import request from '@/utils/request'

// Requerimientos del empleado que entró.

const BASE = '/empleado/mis-requerimientos'

export function opcionesRequerimiento() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

export function buscarMateriales(buscar) {
  return request({ url: `${BASE}/materiales`, method: 'get', params: { buscar } })
}

export function listarMisRequerimientos(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verMiRequerimiento(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

export function crearRequerimiento(datos) {
  return request({ url: BASE, method: 'post', data: datos })
}

export function anularRequerimiento(id, motivo) {
  return request({ url: `${BASE}/${id}/anular`, method: 'post', data: { motivo } })
}

// Requerimientos GUARDADOS por un DIGITADOR (los envía el jefe de su área).
const B = '/empleado/borradores-requerimiento'

/** vista: 'mios' (digitador) | 'revisar' (jefe). → { data, por_revisar, estados } */
export function listarGuardados(vista, estado) {
  return request({ url: B, method: 'get', params: { vista, estado: estado || undefined } })
}

export function verGuardado(id) {
  return request({ url: `${B}/${id}`, method: 'get' })
}

/** datos: { empleado_id, tipo_requerimiento_id, items } */
export function crearGuardado(datos) {
  return request({ url: B, method: 'post', data: datos })
}

/** datos: { tipo_requerimiento_id, items } */
export function corregirGuardado(id, datos) {
  return request({ url: `${B}/${id}`, method: 'put', data: datos })
}

export function borrarGuardado(id) {
  return request({ url: `${B}/${id}`, method: 'delete' })
}

export function descartarGuardado(id, motivo) {
  return request({ url: `${B}/${id}/descartar`, method: 'post', data: { motivo } })
}

// Pedir por partida (Producción y Residente). Solo cantidades, sin precios.
// proyectoId: la obra que eligió el administrador corporativo.
/** { data: [{ id, item, descripcion, unidad, metrado, centro_costo, proyecto, tiene_apu }] } */
export function partidasParaPedir(empleadoId, proyectoId) {
  return request({ url: `${BASE}/partidas`, method: 'get', params: { empleado_id: empleadoId, proyecto_id: proyectoId || undefined } })
}

/** Gastos generales a los que se puede cargar: { data: [{ id, item, descripcion, unidad, grupo, proyecto, proyecto_nombre }] } */
export function gastosParaPedir(empleadoId, proyectoId) {
  return request({ url: `${BASE}/gastos`, method: 'get', params: { empleado_id: empleadoId, proyecto_id: proyectoId || undefined } })
}

/** Centros de costo adicionales: lo que no está en el presupuesto. { data: [{ id, item, descripcion, unidad, centro_costo, grupo, proyecto, proyecto_nombre }] } */
export function centrosParaPedir(empleadoId, proyectoId) {
  return request({ url: `${BASE}/centros`, method: 'get', params: { empleado_id: empleadoId, proyecto_id: proyectoId || undefined } })
}

/** { partida, insumos: [{ clave, insumo, unidad, necesita, previsto, pedido, filas: [{ compra_clave, descripcion, unidad, equivale, cantidad, pedido, unidad_medida_id, material }] }] } */
export function insumosParaPedir(empleadoId, partidaId) {
  return request({ url: `${BASE}/partidas/${partidaId}`, method: 'get', params: { empleado_id: empleadoId } })
}
