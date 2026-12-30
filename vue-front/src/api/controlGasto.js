import request from '@/utils/request'

// «Control del gasto». quien: 'empleado' (administrador corporativo) | 'staff' (gerente).
const base = (quien) => (quien === 'staff' ? '/staff/control-gasto' : '/empleado/control-gasto')

/** { proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo }] } con presupuesto. */
export function opcionesControlGasto(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { moneda, horas: { mano_obra, equipo: { gasto, en_partidas: lo de los reportes diarios, sin_enlazar } }, partidas: [{ id, item, …, grupos: { material: { presupuestado, gastado, gasto_horas: ya está en gastado, en_tramite, saldo, sin_cambio, pasa_costo, pasa_cantidad, fuera }, … } }], sin_partida: { gastado, en_tramite, compras }, fuera: { utilidad: { prevista, usada, queda }, compras: [{ descripcion, centro, ordenes, monto, decision }] } } */
export function verControlGasto(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}`, method: 'get', timeout: 60000 })
}

/** Horas de un presupuesto con APUs: { moneda, hh, hm: { filas: [{ clave, recurso, presupuestadas, reales, precio, gasto, quienes, meses… }], total, sin_enlazar, no_cuentan }, tareos_abiertos… } */
export function verHorasApu(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/horas`, method: 'get' })
}

/** filas: [{ tipo, clave, recurso_clave, no_cuenta, costo }]. Solo el administrador corporativo. Devuelve lo mismo que verHorasApu. */
export function guardarHorasApu(proyectoId, filas) {
  return request({ url: `${base('empleado')}/${proyectoId}/horas`, method: 'put', data: { filas } })
}

/** { moneda, partida, grupos: como en verControlGasto, insumos: [{ insumo, necesita, costo_apu, complemento, pedido, gastado, saldo, compras… }], fuera: [compras],
 *   recursos: [{ clave, tipo, …, horas: solo lo que va por horas, de los reportes diarios aprobados: { reales, pasa, costo, cambiado, con_orden, dias: [{ fecha, horas, cuadrilla: la real, cuadrilla_apu, refuerzo, motivo, personal: [{ nombre, horas }] }], personal: [{ nombre, horas en total }] }, cuadrilla: la del APU }] } */
export function verGastoPartida(quien, proyectoId, partidaId) {
  return request({ url: `${base(quien)}/${proyectoId}/partidas/${partidaId}`, method: 'get' })
}
