import request from '@/utils/request'

// «Resumen de metrados» de cada obra. quien: 'empleado' (Control de proyecto abre las valorizaciones) | 'staff' (gerente: solo ve).

/**
 * { proyecto, presupuesto_conforme, valorizaciones: [{ id, numero, desde, hasta, dia_corte: null = mes cerrado, creado_nombre, aprobados, pendientes: reportes diarios }],
 *   antes, despues: [fechas de reportes aprobados que no entran en ninguna], inicio,
 *   filas: [{ id, item, nivel, es_titulo, descripcion, unidad, metrado, ejecutado: { [número]: metrado }, acumulado, saldo, exceso }], puede_editar }
 */
export function verMetrados(quien, proyectoId) {
  return request({ url: `/${quien}/valorizaciones/${proyectoId}`, method: 'get', timeout: 60000 })
}

/** datos: { desde, hasta, dia_corte }. Con id, cambia la última; sin él, abre la que sigue. Devuelve lo mismo que verMetrados. */
export function guardarValorizacion(proyectoId, datos, id) {
  return request({ url: `/empleado/valorizaciones/${proyectoId}${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data: datos })
}

export function quitarValorizacion(proyectoId, id) {
  return request({ url: `/empleado/valorizaciones/${proyectoId}/${id}`, method: 'delete' })
}
