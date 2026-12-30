import request from '@/utils/request'

// «Reportes» de una obra entre dos fechas. quien: 'empleado' (los que ven su presupuesto y, solo el de personal, RRHH) | 'staff' (gerente).

/** { proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo, reportes: ['gastos', 'valorizado', 'personal'] los que ve }] } */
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

/** Lo valorizado, sin IGV; cada valorización en la fecha en que cierra. { moneda, desde, hasta,
 *   total: { contrato, periodo, acumulado, saldo, avance: %, neto, gastado, resultado } (los tres últimos, acumulados),
 *   valorizaciones: [{ id, numero, desde, hasta, estado, valorizado, acumulado, programado y ejecutado: { periodo: %, acumulado: %, monto_acumulado } | null, diferencia, neto: con reajustes y deductivos, gastado: en sus fechas, resultado, …_acumulado, pago }],
 *   pago: totales de esas fechas, adelantos: [{ clave, recibido, descontado, saldo }], partidas: [{ id, item, descripcion, presupuesto, periodo, acumulado, saldo, avance }],
 *   avisos: { hay, sin_cerrar: [n.º], sin_cronograma, sin_gastos, gasto_espera, avance_espera, corte, sin_cambio, sin_planilla } } */
export function verReporteValorizado(quien, proyectoId, fechas = {}) {
  return request({ url: `/${quien}/reportes/${proyectoId}/valorizado`, method: 'get', params: fechas, timeout: 60000 })
}

/** El personal, según el tareo, los reportes diarios aprobados y las planillas. { desde, hasta, por: 'dia' | 'mes', con_pagos: ve lo de cada persona, con_mensual,
 *   total: { personas, en_tareo, promedio: por día con gente, dias, horas, costo | null, asistio, faltas, justificadas, porcentaje },
 *   columnas: [cargo], tiempo: [{ clave, personas, horas, dias, cargos: [uno por columna] }], cargos: [{ cargo, personas, dias, horas }],
 *   letras: [{ id, abreviatura, descripcion }], meses: [{ mes, abierto, personas, letras: { id: días }, asistio, faltas, justificadas, porcentaje }],
 *   horas_total, horas_cargos: [{ cargo, …}] y partidas: [{ id, item, descripcion, obra: código si es un adicional, reales, apu, diferencia, uso: % }],
 *   planilla: { quincenas: [{ desde, personas, monto | null }], cargos, mensual: [{ mes, personas, monto }] },
 *   personas: [{ quien, nombre, dni, cargo, horas, asistio, faltas, justificadas, porcentaje, pagado | null, en_tareo }],
 *   ingresos y salidas: [{ nombre, dni, cargo, ingreso, salida }], avisos: { sin_planilla: [quincenas], sin_reporte: días, sin_tareo: días, horas_tareo } } */
export function verReportePersonal(quien, proyectoId, fechas = {}) {
  return request({ url: `/${quien}/reportes/${proyectoId}/personal`, method: 'get', params: fechas, timeout: 60000 })
}

/** cual: 'gastos' | 'valorizado' | 'personal'; formato: 'excel' | 'pdf'. */
export function descargarReporte(quien, proyectoId, cual, formato, fechas) {
  return request({ url: `/${quien}/reportes/${proyectoId}/${cual}/${formato}`, method: 'get', params: fechas, responseType: 'blob', timeout: 120000 })
}
