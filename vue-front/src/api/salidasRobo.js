import request from '@/utils/request'

// «Salida de material de almacén por caso de robo o extravío»: el responsable
// del almacén elige una fila de su stock y da SALIDA (baja al instante, sin
// aprobación). Puede anularla con motivo (el material vuelve).
const S = '/empleado/salidas-robo'

/** { almacenes, estados_material, condiciones, motivos, hoy } */
export function opcionesRobo() {
  return request({ url: `${S}/opciones`, method: 'get' })
}

/** Filas del stock de mis almacenes. params: { almacen_id } */
export function stockParaRobo(params) {
  return request({ url: `${S}/stock`, method: 'get', params })
}

/** datos: { almacen_id, material_id, descripcion, unidad_medida_id, area_id, ubicacion, codigo_inventario, cantidad, estado_material, condicion, motivo, fecha_robo, comentario, documento_sustento } */
export function registrarRobo(datos) {
  return request({ url: S, method: 'post', data: datos })
}

/** params: { estado, motivo, almacen_id, buscar, page, por_pagina } */
export function listarRobos(params) {
  return request({ url: S, method: 'get', params })
}

export function anularRobo(id, motivo) {
  return request({ url: `${S}/${id}/anular`, method: 'post', data: { motivo } })
}
