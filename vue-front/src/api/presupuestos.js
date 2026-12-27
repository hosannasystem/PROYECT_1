import request from '@/utils/request'

// «Presupuesto base» (formato S10) de cada proyecto y adicional.
// quien: 'empleado' (residente de obra, Control de proyecto y administrador
// corporativo: ven, importan y modifican) | 'staff' (gerente: solo ve y descarga).
const base = (quien) => (quien === 'staff' ? '/staff/presupuestos' : '/empleado/presupuestos')

/** { proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo, tiene_presupuesto, total, moneda, contrato_proyecto }], puede_editar, filas_maximo } */
export function opcionesPresupuesto(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { proyecto, presupuesto: { codigo, nombre, …, tipo_contrato, moneda, total, actualizado_nombre, actualizado_en } | null, partidas: [...], puede_editar } */
export function verPresupuesto(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}`, method: 'get', timeout: 60000 })
}

/** datos: { cabecera, filas: [{ id, item, descripcion, centro_costo, unidad, metrado, precio }] } — TODAS las filas. */
export function guardarPresupuesto(proyectoId, datos) {
  return request({ url: `/empleado/presupuestos/${proyectoId}`, method: 'put', data: datos, timeout: 60000 })
}

/** Revisa (guardar = false) o reemplaza el presupuesto con el Excel (guardar = true). condiciones: { tipo_contrato, moneda }. */
export function importarPresupuesto(proyectoId, archivo, condiciones, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  datos.append('tipo_contrato', condiciones.tipo_contrato)
  datos.append('moneda', condiciones.moneda)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/presupuestos/${proyectoId}/importar`, method: 'post', data: datos, timeout: 120000 })
}

/** Revisa (guardar = false) o guarda los APUs de la hoja «APU» del Excel. jornada: horas por día. */
export function importarApus(proyectoId, archivo, jornada, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  datos.append('jornada', jornada)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/presupuestos/${proyectoId}/apus/importar`, method: 'post', data: datos, timeout: 120000 })
}

/** { partida, jornada, moneda, apu: { rendimiento_unidad, rendimiento_mo, rendimiento_eq, precio, recursos } | null } */
export function verApu(quien, proyectoId, partidaId) {
  return request({ url: `${base(quien)}/${proyectoId}/partidas/${partidaId}/apu`, method: 'get' })
}

/** datos: { rendimiento_unidad, rendimiento_mo, rendimiento_eq, recursos: [...] } — TODOS los recursos. Devuelve también `presupuesto`. */
export function guardarApu(proyectoId, partidaId, datos) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/partidas/${partidaId}/apu`, method: 'put', data: datos, timeout: 60000 })
}

/** Los APUs con el modelo de la hoja APU: todos o, con partidaId, solo el de esa partida. */
export function excelApus(quien, proyectoId, partidaId = null) {
  return request({ url: `${base(quien)}/${proyectoId}/apus/excel`, method: 'get', params: partidaId ? { partida: partidaId } : {}, responseType: 'blob', timeout: 120000 })
}

export function excelPresupuesto(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function modeloPresupuesto() {
  return request({ url: '/empleado/presupuestos/modelo', method: 'get', responseType: 'blob', timeout: 60000 })
}
