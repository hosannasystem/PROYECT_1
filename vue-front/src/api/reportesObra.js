import request from '@/utils/request'

// «Reportes» de una obra entre dos fechas. quien: 'empleado' (los que ven su presupuesto) | 'staff' (gerente).

/** { proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo }] } con presupuesto. */
export function opcionesReportes(quien) {
  return request({ url: `/${quien}/reportes/opciones`, method: 'get' })
}

/** Sin fechas, toda la obra. { moneda, desde, hasta, por: 'dia' | 'mes',
 *   total: { presupuesto, periodo: gastado en esas fechas, acumulado, tramite, saldo, avance: % } (los últimos, hasta HASTA),
 *   grupos: [{ clave, texto, …las mismas cifras }], tiempo: [{ clave: '2026-12' o '2026-12-05', monto, acumulado }],
 *   partidas y gastos: [{ id, item, descripcion, …cifras, pasada }], proveedores: [{ proveedor, ordenes, gastado, tramite }],
 *   fuera: [{ clave, texto, compras, gastado, tramite }], avisos: { sin_cambio, sin_planilla: [quincenas], sin_enlazar, personal_en_total } } */
export function verReporteGastos(quien, proyectoId, fechas = {}) {
  return request({ url: `/${quien}/reportes/${proyectoId}/gastos`, method: 'get', params: fechas, timeout: 60000 })
}

/** formato: 'excel' | 'pdf'. */
export function descargarReporteGastos(quien, proyectoId, formato, fechas) {
  return request({ url: `/${quien}/reportes/${proyectoId}/gastos/${formato}`, method: 'get', params: fechas, responseType: 'blob', timeout: 120000 })
}
