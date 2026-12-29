import request from '@/utils/request'

// «Cronograma» de cada obra. quien: 'empleado' (Control de proyecto lo sube, el residente le da su conformidad) | 'staff' (gerente: solo ve).

/**
 * { proyecto, inicio, fin, presupuesto_conforme, moneda, cronograma: { id, dias_laborables, archivo, total, total_presupuesto, subido_*, conforme_* } | null,
 *   versiones: [{ version, estado: 'borrador' | 'vigente' | 'anterior' }] (la primera es la última; sin pedir versión, viene esa),
 *   periodos: [{ desde, hasta, dias }], filas: [{ id, item, nivel, es_titulo, …, programado: { [nº de periodo - 1]: { metrado, monto } } }], puede_editar, puede_conformar }
 */
export function verCronograma(quien, proyectoId, version) {
  return request({ url: `/${quien}/cronogramas/${proyectoId}`, method: 'get', params: { version }, timeout: 60000 })
}

/** El Excel para llenar. params: { tipo: 'semana' | 'mes', desde, hasta }. */
export function descargarModeloCronograma(proyectoId, params) {
  return request({ url: `/empleado/cronogramas/${proyectoId}/modelo`, method: 'get', params, responseType: 'blob', timeout: 120000 })
}

/** Revisa el Excel (guardar = false) o lo guarda como borrador. dias: 1 = lunes … 7 = domingo. motivo: obligatorio si ya hay uno conforme. */
export function importarCronograma(proyectoId, archivo, dias, guardar = false, motivo = '') {
  const datos = new FormData()
  datos.append('archivo', archivo)
  dias.forEach((d) => datos.append('dias[]', d))
  if (guardar) datos.append('guardar', '1')
  if (motivo) datos.append('motivo', motivo)
  return request({ url: `/empleado/cronogramas/${proyectoId}/importar`, method: 'post', data: datos, timeout: 120000 })
}

/**
 * Lo mismo, con lo escrito en pantalla: revisa (sin guardar) o guarda la modificatoria.
 * datos: { cronograma_id: el que se modifica, dias, motivo, periodos: [{ desde, hasta }], filas: [{ id, montos: { [nº de periodo - 1]: '1030.42' } }], guardar }
 */
export function modificarCronograma(proyectoId, datos) {
  return request({ url: `/empleado/cronogramas/${proyectoId}/modificar`, method: 'post', data: datos, timeout: 120000 })
}

export function eliminarCronograma(proyectoId) {
  return request({ url: `/empleado/cronogramas/${proyectoId}`, method: 'delete' })
}

/** Solo el residente. cronogramaId: el que está viendo. */
export function conformarCronograma(proyectoId, cronogramaId, conforme) {
  return request({ url: `/empleado/cronogramas/${proyectoId}/conformidad`, method: 'post', data: { cronograma_id: cronogramaId, conforme } })
}
