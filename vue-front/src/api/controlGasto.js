import request from '@/utils/request'

// «Control del gasto»: solo el administrador corporativo.
const BASE = '/empleado/control-gasto'

/** { proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo }] } con presupuesto. */
export function opcionesControlGasto() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

/** { moneda, total, partidas: [{ id, item, …, presupuestado, gastado, en_tramite, saldo, sin_cambio, pasa_insumo, pasa_cantidad, fuera }], sin_partida: { gastado, en_tramite, compras } } */
export function verControlGasto(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}`, method: 'get', timeout: 60000 })
}

/** { moneda, partida, insumos: [{ insumo, necesita, costo_apu, complemento, pedido, gastado, saldo, compras… }], fuera: [compras] } */
export function verGastoPartida(proyectoId, partidaId) {
  return request({ url: `${BASE}/${proyectoId}/partidas/${partidaId}`, method: 'get' })
}
