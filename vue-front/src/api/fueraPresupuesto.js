import request from '@/utils/request'

// «Fuera de presupuesto» (administrador corporativo).
/** { pendientes, decididas: [{ id, presupuesto_id, proyecto, requerimiento, descripcion, motivo, orden, monto, detenida, decision }] } */
export function listarFuera() {
  return request({ url: '/empleado/fuera-presupuesto', method: 'get', timeout: 60000 })
}

/** { utilidad: { prevista, usada, queda }, partidas, gastos: [{ id, item, descripcion, presupuestado, gastado, en_tramite, saldo }] } */
export function destinosFuera(presupuestoId) {
  return request({ url: `/empleado/fuera-presupuesto/${presupuestoId}/destinos`, method: 'get', timeout: 60000 })
}

/** datos: { items: [ids], destino: 'utilidad' | 'partida' | 'gasto', destino_id, nota }. Devuelve lo mismo que listarFuera. */
export function decidirFuera(presupuestoId, datos) {
  return request({ url: `/empleado/fuera-presupuesto/${presupuestoId}/decidir`, method: 'post', data: datos, timeout: 60000 })
}
