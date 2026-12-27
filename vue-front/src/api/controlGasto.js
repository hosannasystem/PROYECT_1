import request from '@/utils/request'

// «Control del gasto». quien: 'empleado' (administrador corporativo) | 'staff' (gerente).
const base = (quien) => (quien === 'staff' ? '/staff/control-gasto' : '/empleado/control-gasto')

/** { proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo }] } con presupuesto. */
export function opcionesControlGasto(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { moneda, total, partidas: [{ id, item, …, presupuestado, gastado, en_tramite, saldo, sin_cambio, pasa_insumo, pasa_cantidad, fuera }], sin_partida: { gastado, en_tramite, compras } } */
export function verControlGasto(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}`, method: 'get', timeout: 60000 })
}

/** { moneda, partida, insumos: [{ insumo, necesita, costo_apu, complemento, pedido, gastado, saldo, compras… }], fuera: [compras] } */
export function verGastoPartida(quien, proyectoId, partidaId) {
  return request({ url: `${base(quien)}/${proyectoId}/partidas/${partidaId}`, method: 'get' })
}
