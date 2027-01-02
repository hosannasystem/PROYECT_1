import request from '@/utils/request'

// «Quién puede pedir» a cada grupo del presupuesto. quien: 'staff' (gerente, lo configura) | 'empleado' (administrador corporativo, solo ve).

/** { proyectos } con presupuesto. */
export function opcionesQuienPide(quien) {
  return request({ url: `/${quien}/quien-pide/opciones`, method: 'get' })
}

/** { partidas, gastos: [{ id, item, nivel, es_titulo, descripcion, unidad, pide, areas, propia, nombre, en, no_se_pide }], opciones: [{ valor, texto }], areas: { partida, gasto } } */
export function verQuienPide(quien, proyectoId) {
  return request({ url: `/${quien}/quien-pide/${proyectoId}`, method: 'get' })
}

/** datos: { clase: 'partida' | 'gasto', id, pide, areas } → lo mismo que verQuienPide. Un grupo cambia todo lo de abajo. */
export function guardarQuienPide(proyectoId, datos) {
  return request({ url: `/staff/quien-pide/${proyectoId}`, method: 'put', data: datos })
}
