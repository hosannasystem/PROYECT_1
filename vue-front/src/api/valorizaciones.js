import request from '@/utils/request'

// «Resumen de metrados» de cada obra. quien: 'empleado' (Control de proyecto las abre, ajusta y cierra; el residente da su conformidad) | 'staff' (gerente: solo ve).

/**
 * { proyecto, presupuesto_conforme, valorizaciones: [{ id, numero, desde, hasta, dia_corte: null = mes cerrado, creado_nombre, aprobados, pendientes: reportes diarios,
 *     cambios, estado: 'abierta' | 'observada' | 'cerrada' | 'conforme', cerrado_nombre, cerrado_en, conforme_nombre, conforme_en, observacion, observado_nombre,
 *     total: con IGV, impide_retirar: por qué no se puede retirar la conformidad | null, retiros: [{ nombre, en, motivo }] }], moneda, regularizacion: { desde, hasta } | null,
 *   antes, despues: [fechas de reportes aprobados que no entran en ninguna], inicio,
 *   filas: [{ id, item, nivel, es_titulo, descripcion, unidad, metrado, propuesto, ejecutado: { [número]: metrado }, ajustes: { [número]: { motivo, nombre } }, acumulado, saldo, exceso }],
 *   sigue: número de la que toca cerrar, impide_cerrar: por qué todavía no, puede_editar, puede_conformar }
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

/** datos: { partida_id, metrado, motivo }; con metrado null se quita el ajuste. */
export function ajustarMetrado(proyectoId, id, datos) {
  return request({ url: `/empleado/valorizaciones/${proyectoId}/${id}/ajustar`, method: 'post', data: datos })
}

/** accion: 'cerrar' | 'reabrir' (Control de proyecto) | 'revisar' (residente, con { conforme, observacion }) | 'retirar' (residente, con { motivo }) | 'otros' | 'pago' (devuelven lo mismo que verMontos). cambios: el que tenía en pantalla. */
export function avanzarValorizacion(proyectoId, v, accion, datos = {}) {
  return request({ url: `/empleado/valorizaciones/${proyectoId}/${v.id}/${accion}`, method: 'post', data: { cambios: v.cambios, ...datos } })
}

/** El resumen hasta esa valorización. formato: 'excel' | 'pdf'. */
export function descargarMetrados(quien, proyectoId, id, formato) {
  return request({ url: `/${quien}/valorizaciones/${proyectoId}/${id}/${formato}`, method: 'get', responseType: 'blob', timeout: 120000 })
}

/** La valorización para cobrar (montos, pago y control), en 'excel' o 'pdf'. */
export function descargarValorizacion(quien, proyectoId, id, formato) {
  return request({ url: `/${quien}/valorizaciones/${proyectoId}/${id}/montos/${formato}`, method: 'get', responseType: 'blob', timeout: 120000 })
}

/**
 * Cuánto se cobra en una valorización (sin id, la que toca cerrar o la última):
 * { proyecto, moneda, valorizaciones: [{ id, numero, desde, hasta, estado, cambios }], valorizacion_id, otros: { monto, maximo }, sin_gastos, puede_editar,
 *   filas: [{ id, item, nivel, es_titulo, descripcion, unidad, metrado, precio, presupuesto, anterior, actual, acumulado, saldo, metrado_anterior, … }],
 *   pie: [{ clave, concepto, porcentaje, presupuesto, anterior, actual, acumulado, saldo }],
 *   pagos: [de cada una: { id, numero, valorizacion, reajustes, bruta, directo, materiales, deductivos, neta, igv, total, retencion, cancelar, propuesto_directo, escrito_directo, … }],
 *   avance: [programado contra ejecutado, de cada una: { id, numero, cronograma: versión, programado: { periodo, acumulado, monto, monto_acumulado }, ejecutado: { … }, diferencia, diferencia_monto, estado }] (vacía sin cronograma),
 *   condiciones: { retencion, adelantos: [{ clave: 'directo' | 'materiales', recibido, descontado, saldo }] }, puede_condiciones }
 */
export function verMontos(quien, proyectoId, id) {
  return request({ url: `/${quien}/valorizaciones/${proyectoId}/montos`, method: 'get', params: id ? { valorizacion: id } : {}, timeout: 60000 })
}

/** Lo del contrato de la obra: { retencion, adelanto_directo, adelanto_materiales, valorizacion: la que se ve }. Devuelve lo mismo que verMontos. */
export function guardarCondiciones(proyectoId, datos) {
  return request({ url: `/empleado/valorizaciones/${proyectoId}/condiciones`, method: 'post', data: datos })
}
