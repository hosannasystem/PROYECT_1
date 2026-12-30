import request from '@/utils/request'

// «Planillas»: la quincenal de construcción civil y la mensual del régimen general. quien: 'empleado' (las sube el administrador corporativo; Recursos Humanos ve la quincenal) | 'staff' (gerente: solo ve).

/** { mensual: también ve la del régimen general, proyectos: [{ id, codigo, nombre }] } */
export function opcionesPlanilla(quien) {
  return request({ url: `/${quien}/planillas/opciones`, method: 'get' })
}

/**
 * { proyecto, planillas: [{ id, desde, hasta, nomina, total, archivo, subido_nombre, subido_en }] por fecha,
 *   personas: [{ dni, nombre, ingreso, registrado: está en «Trabajadores de obra», pagos: [{ planilla_id, categoria, monto }] }], puede_subir }
 */
export function verPlanillas(quien, proyectoId) {
  return request({ url: `/${quien}/planillas/${proyectoId}`, method: 'get' })
}

/**
 * «Pagado contra horas» de una quincena ({ mes: '2026-12', quincena: 1 }), un mes ({ mes }) o toda la obra ({}). Montos y horas como texto con 2 decimales.
 * { cargos: [{ cargo, personas, pagado, horas_tareo, otras, horas_reporte, sin_partida, costo_hora, precio_apu, al_apu, por_sin_partida, por_precio, sin_horas, sin_pago }], total,
 *   personas: [{ dni, nombre, cargo, pagado, horas, otras, costo_hora, avisos }], avisos: { tareo_abierto, reportes_sin_aprobar, dias_sin_reporte, sin_planilla: [{ desde, tareo, reporte }] } }
 */
export function horasPlanilla(quien, proyectoId, params = {}) {
  return request({ url: `/${quien}/planillas/${proyectoId}/horas`, method: 'get', params })
}

/** Revisa el Excel (guardar = false): { desde, hasta, filas: [{ fila, dni, nombre, ingreso, categoria, monto, registrado, errores, avisos }], total, total_excel, errores, avisos, reemplaza, con_errores }; o lo guarda y devuelve lo de verPlanillas. */
export function importarPlanilla(proyectoId, archivo, guardar = false, mensual = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/planillas/${proyectoId}/${mensual ? 'mensual/' : ''}importar`, method: 'post', data: datos, timeout: 120000 })
}

/** El Excel para llenar, con la gente de la obra y sin montos. */
export function descargarModeloPlanilla(proyectoId, mensual = false) {
  return request({ url: `/empleado/planillas/${proyectoId}/${mensual ? 'mensual/' : ''}modelo`, method: 'get', responseType: 'blob', timeout: 120000 })
}

export function quitarPlanilla(proyectoId, id, mensual = false) {
  return request({ url: `/empleado/planillas/${proyectoId}/${mensual ? 'mensual/' : ''}${id}`, method: 'delete' })
}

/** A qué gasto general va cada persona. filas: [{ dni, elegido, gasto_id }]; elegido sin gasto_id: no tiene línea. Devuelve lo de verPlanillasMensuales. */
export function guardarPersonalMensual(proyectoId, filas) {
  return request({ url: `/empleado/planillas/${proyectoId}/mensual/personal`, method: 'put', data: { filas } })
}

/** Régimen general: { proyecto, planillas: [{ id, mes: '2026-12', nomina, total, archivo, subido_nombre, subido_en }] por mes, personas: [{ dni, nombre, ingreso, cargo: el último, pagos: [{ planilla_id, cargo, monto }], gasto: { elegido, gasto_id: null si no tiene línea, sugerido } }], lineas: [{ id, item, descripcion, grupo, presupuestado }] de los gastos generales, puede_subir } */
export function verPlanillasMensuales(quien, proyectoId) {
  return request({ url: `/${quien}/planillas/${proyectoId}/mensual`, method: 'get' })
}
