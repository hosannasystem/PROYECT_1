import request from '@/utils/request'

// «Salida de material entre almacenes»: el responsable del almacén de obra
// devuelve lo prestado (por un movimiento entre almacenes) al almacén que lo
// prestó. Lo recibe el responsable de ese almacén («Entrada de material entre
// almacenes»).
const S = '/empleado/devoluciones-salida'

/** { almacenes, estados_material, condiciones } */
export function opcionesDevolucion() {
  return request({ url: `${S}/opciones`, method: 'get' })
}

/** Lo prestado que falta devolver, con las filas de stock. params: { almacen_id } */
export function prestamosPorDevolver(params) {
  return request({ url: `${S}/prestamos`, method: 'get', params })
}

/** datos: { almacen_id, items: [{ traslado_salida_id, cantidad, area_id, ubicacion, codigo_inventario, estado_material, condicion, guia_salida }] } */
export function devolverMaterial(datos) {
  return request({ url: S, method: 'post', data: datos })
}

/** params: { estado, almacen_id, buscar, page, por_pagina } */
export function listarDevoluciones(params) {
  return request({ url: S, method: 'get', params })
}

export function anularDevolucion(id, motivo) {
  return request({ url: `${S}/${id}/anular`, method: 'post', data: { motivo } })
}
