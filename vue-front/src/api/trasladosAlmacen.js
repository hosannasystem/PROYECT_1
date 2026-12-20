import request from '@/utils/request'

// «Movimiento entre almacenes», parte del logístico: elige el almacén de
// origen, busca el material en su stock y pide llevarlo a otro almacén con
// un requerimiento de referencia. Lo aprueba y envía el responsable del
// almacén de origen; lo recibe el de destino.
const T = '/empleado/traslados-almacen'

/** { almacenes, estados } */
export function opcionesTraslados() {
  return request({ url: `${T}/opciones`, method: 'get' })
}

/** Stock del almacén de origen por material, con lo libre. params: { almacen_id, buscar } */
export function stockParaTraslado(params) {
  return request({ url: `${T}/stock`, method: 'get', params })
}

/** Requerimientos aprobados con sus ítems. params: { buscar } o { item } */
export function requerimientosParaTraslado(params) {
  return request({ url: `${T}/requerimientos`, method: 'get', params })
}

/** params: { estado, almacen_id, buscar, page, por_pagina } */
export function listarTraslados(params) {
  return request({ url: T, method: 'get', params })
}

/** datos: { almacen_origen_id, almacen_destino_id, items: [{ requerimiento_item_id, material_id, descripcion, unidad_medida_id, cantidad }] } */
export function solicitarTraslado(datos) {
  return request({ url: T, method: 'post', data: datos })
}

export function anularItemTraslado(id, motivo) {
  return request({ url: `${T}/items/${id}/anular`, method: 'post', data: { motivo } })
}

// ── Responsable del almacén de origen («Ver solicitudes de logístico» y «Pantalla de envío») ──
const S = '/empleado/traslados-salida'

/** { almacenes, estados_material, condiciones } */
export function opcionesSalida() {
  return request({ url: `${S}/opciones`, method: 'get' })
}

/** params: { vista: 'solicitudes'|'envios'|'todas', estado, almacen_id, buscar, page, por_pagina } */
export function listarSalidas(params) {
  return request({ url: S, method: 'get', params })
}

export function aprobarTraslado(id, tiempoUso) {
  return request({ url: `${S}/${id}/aprobar`, method: 'post', data: { tiempo_uso: tiempoUso } })
}

export function rechazarTraslado(id, motivo, tiempoUso) {
  return request({ url: `${S}/${id}/rechazar`, method: 'post', data: { motivo, tiempo_uso: tiempoUso } })
}

/** { data: filas del stock de origen con ese material, item } */
export function filasParaEnviar(id) {
  return request({ url: `${S}/${id}/filas`, method: 'get' })
}

/** datos: { guia, salidas: [{ area_id, ubicacion, codigo_inventario, cantidad, estado_material, condicion }] } */
export function enviarTraslado(id, datos) {
  return request({ url: `${S}/${id}/enviar`, method: 'post', data: datos })
}

// ── Responsable del almacén de destino («Otros ingresos de material») ──
const I = '/empleado/traslados-ingreso'

/** { almacenes } */
export function opcionesIngreso() {
  return request({ url: `${I}/opciones`, method: 'get' })
}

/** params: { vista: 'por_recibir'|'recibidos', almacen_id, buscar, page, por_pagina } */
export function listarIngresos(params) {
  return request({ url: I, method: 'get', params })
}

/** «RECEPCIONAR»: items: [{ id, cantidad_recibida, ubicacion, ubicacion_ingresante, conforme, agregar_almacen, comentario }] */
export function recepcionarTraslados(items) {
  return request({ url: `${I}/recibir`, method: 'post', data: { items } })
}

// ---------- Solo ver (gerente, administradores, residente) y Excel ----------

/** Base de la lista según quién mira: 'logistica' (el logístico), 'empleado' (consulta) o 'staff' (gerente). */
export function baseTraslados(quien) {
  return { logistica: T, empleado: '/empleado/traslados-consulta', staff: '/staff/traslados-consulta' }[quien]
}

/** { almacenes, estados } de esa lista. */
export function opcionesListaTraslados(quien) {
  return request({ url: `${baseTraslados(quien)}/opciones`, method: 'get' })
}

/** params: { estado, almacen_id, buscar, page, por_pagina } */
export function listarTrasladosDe(quien, params) {
  return request({ url: baseTraslados(quien), method: 'get', params })
}

/** La lista en Excel (.xlsx), con los mismos filtros (sin páginas). */
export function excelTraslados(quien, params) {
  return request({ url: `${baseTraslados(quien)}/excel`, method: 'get', params, responseType: 'blob', timeout: 60000 })
}

// ---------- Devoluciones de lo prestado (solo ver) y Excel ----------

/** params: { estado, almacen_id, buscar, page, por_pagina } */
export function listarDevolucionesDe(quien, params) {
  return request({ url: `${baseTraslados(quien)}/devoluciones`, method: 'get', params })
}

/** Las devoluciones en Excel (.xlsx), con los mismos filtros. */
export function excelDevoluciones(quien, params) {
  return request({ url: `${baseTraslados(quien)}/devoluciones/excel`, method: 'get', params, responseType: 'blob', timeout: 60000 })
}

// ---------- Salidas por robo o extravío (solo ver) y Excel ----------

/** params: { estado, motivo, almacen_id, buscar, page, por_pagina } */
export function listarRobosDe(quien, params) {
  return request({ url: `${baseTraslados(quien)}/robos`, method: 'get', params })
}

/** Excel con los mismos filtros. */
export function excelRobos(quien, params) {
  return request({ url: `${baseTraslados(quien)}/robos/excel`, method: 'get', params, responseType: 'blob', timeout: 60000 })
}
