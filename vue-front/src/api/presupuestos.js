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

/** datos: { cabecera, filas: [{ id, item, descripcion, centro_costo, unidad, metrado, precio }] } (en TYM, cantidad, horas y meses en vez de metrado) — TODAS las filas. */
export function guardarPresupuesto(proyectoId, datos) {
  return request({ url: `/empleado/presupuestos/${proyectoId}`, method: 'put', data: datos, timeout: 60000 })
}

/** Solo los datos del presupuesto (cabecera, contrato y moneda). También con la base fijada. */
export function guardarCabecera(proyectoId, cabecera) {
  return request({ url: `/empleado/presupuestos/${proyectoId}`, method: 'put', data: { solo_cabecera: true, cabecera }, timeout: 60000 })
}

/** Fija (o, si no tiene cambios, vuelve a abrir) el presupuesto base. */
/** «Dar conformidad». gastos: también a los gastos generales. */
export function fijarBase(proyectoId, gastos = false) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/base`, method: 'post', data: { gastos }, timeout: 60000 })
}
export function abrirBase(proyectoId) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/base`, method: 'delete', timeout: 60000 })
}

/** Elimina el presupuesto completo. datos: { codigo (del proyecto), motivo, total (el que se veía) }. */
export function eliminarPresupuesto(proyectoId, datos) {
  return request({ url: `/empleado/presupuestos/${proyectoId}`, method: 'delete', data: datos, timeout: 60000 })
}

/** Con la base fijada: modifica una partida o, sin partidaId, agrega una. datos incluye motivo y documento. */
export function guardarPartida(proyectoId, partidaId, datos) {
  const url = `/empleado/presupuestos/${proyectoId}/partidas`
  return request({ url: partidaId ? `${url}/${partidaId}` : url, method: partidaId ? 'put' : 'post', data: datos, timeout: 60000 })
}

/** { cambios: [{ tipo, antes, despues, motivo, documento, total_antes, total_despues, cambiado_nombre, cambiado_en }], total, por_pagina } */
export function cambiosPresupuesto(quien, proyectoId, partidaId, pagina = 1) {
  return request({ url: `${base(quien)}/${proyectoId}/cambios`, method: 'get', params: { page: pagina, ...(partidaId ? { partida: partidaId } : {}) } })
}

/**
 * Revisa (guardar = false) o reemplaza el presupuesto con el Excel (guardar = true). condiciones: { tipo_contrato, moneda }.
 * Con TYM devuelve { tym: true, directo: { filas, total, total_excel }, gastos: igual | null, resumen, con_errores, se_quitan }.
 */
export function importarPresupuesto(proyectoId, archivo, condiciones, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  datos.append('tipo_contrato', condiciones.tipo_contrato)
  datos.append('moneda', condiciones.moneda)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/presupuestos/${proyectoId}/importar`, method: 'post', data: datos, timeout: 120000 })
}

/** Revisa (guardar = false) o guarda los APUs de la hoja «APU» del Excel. jornada: horas por día. cambio: { motivo, documento }, si la base está fijada. */
export function importarApus(proyectoId, archivo, jornada, guardar = false, cambio = {}) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  datos.append('jornada', jornada)
  for (const [campo, valor] of Object.entries(cambio)) datos.append(campo, valor)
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

/** Cómo se compra un insumo del APU. items: [{ descripcion, unidad_compra, equivale, cantidad, precio }]; vacío = lo quita. Devuelve lo mismo que verApu. */
export function guardarComplemento(proyectoId, partidaId, datos) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/partidas/${partidaId}/complemento`, method: 'put', data: datos })
}

/** { equivalencias: [{ descripcion, unidad_compra, equivale, precio }] } ya usadas en la empresa para esa unidad. */
export function equivalenciasCompra(proyectoId, insumo, unidad) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/equivalencias`, method: 'get', params: { insumo, unidad } })
}

/** El modelo de APUs para llenar, con las partidas ya puestas. faltan: solo las que no tienen APU. */
export function modeloApus(proyectoId, faltan) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/apus/modelo`, method: 'get', params: faltan ? { faltan: 1 } : {}, responseType: 'blob', timeout: 120000 })
}

/** Los APUs con el modelo de la hoja APU: todos o, con partidaId, solo el de esa partida. */
export function excelApus(quien, proyectoId, partidaId = null) {
  return request({ url: `${base(quien)}/${proyectoId}/apus/excel`, method: 'get', params: partidaId ? { partida: partidaId } : {}, responseType: 'blob', timeout: 120000 })
}

export function excelPresupuesto(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function modeloPresupuesto(contrato) {
  return request({ url: '/empleado/presupuestos/modelo', method: 'get', params: { contrato }, responseType: 'blob', timeout: 60000 })
}

/** { moneda, gastos: [{ item, nivel, es_titulo, descripcion, unidad, incidencia, cantidad, duracion, precio, parcial }], resumen: { costo_directo, gastos_generales, utilidad, …, total }, actualizado_nombre, actualizado_en } */
export function verGastos(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/gastos`, method: 'get' })
}

/** Revisa (sin resumen) o guarda los gastos generales del Excel. resumen: { utilidad_porcentaje, otros_costos }. */
export function importarGastos(proyectoId, archivo, resumen = null) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (resumen) {
    datos.append('guardar', '1')
    for (const [campo, valor] of Object.entries(resumen)) datos.append(campo, valor ?? '')
  }
  return request({ url: `/empleado/presupuestos/${proyectoId}/gastos/importar`, method: 'post', data: datos, timeout: 120000 })
}

/** Utilidad (% del costo directo) y otros costos. Devuelve lo mismo que verGastos. */
export function guardarResumenPresupuesto(proyectoId, resumen) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/gastos/resumen`, method: 'put', data: resumen })
}

/** Agrega un gasto o, con gastoId, lo modifica. datos incluye motivo y documento si están fijados. Devuelve lo mismo que verGastos. */
export function guardarGasto(proyectoId, gastoId, datos) {
  const url = `/empleado/presupuestos/${proyectoId}/gastos`
  return request({ url: gastoId ? `${url}/${gastoId}` : url, method: gastoId ? 'put' : 'post', data: datos })
}
export function eliminarGasto(proyectoId, gastoId) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/gastos/${gastoId}`, method: 'delete' })
}

/** Fija (o, si no tienen cambios, vuelve a abrir) los gastos generales base. */
export function fijarGastos(proyectoId) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/gastos/base`, method: 'post' })
}
export function abrirGastos(proyectoId) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/gastos/base`, method: 'delete' })
}

/** Historial de los gastos generales, con la misma forma que cambiosPresupuesto. */
export function cambiosGastos(quien, proyectoId, gastoId, pagina = 1) {
  return request({ url: `${base(quien)}/${proyectoId}/gastos/cambios`, method: 'get', params: { page: pagina, ...(gastoId ? { gasto: gastoId } : {}) } })
}
export function excelGastos(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/gastos/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** Marca si un gasto (o todo su grupo) pasa por requerimientos. Los sueldos, por ejemplo, no. */
/** «Insumos por partida», calculados desde los APUs: { moneda, total, sin_apu: { cuantas, monto }, partidas, insumos, resumen (cada insumo una vez) } */
export function verInsumos(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/insumos`, method: 'get', timeout: 60000 })
}
/** Cada material, previsto contra pedido y comprado (solo cantidades): { filas, fuera } */
export function verComprasInsumos(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/insumos/compras`, method: 'get', timeout: 60000 })
}
export function excelInsumos(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/insumos/excel`, method: 'get', responseType: 'blob', timeout: 120000 })
}
/** Solo TYM: { moneda, hh: { filas, total, sin_enlazar }, hm: { … }, es_adicional, tareos_abiertos, partes_sin_terminar, livianos } */
export function verHorasTym(quien, proyectoId) {
  return request({ url: `${base(quien)}/${proyectoId}/horas`, method: 'get', timeout: 60000 })
}
/** enlaces: [{ tipo: 'hh' | 'hm', clave, partida_id }]; partida_id nulo lo suelta. Devuelve lo mismo que verHorasTym. */
export function enlazarHorasTym(proyectoId, enlaces) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/horas`, method: 'put', data: { enlaces } })
}
export function marcarCompraPartida(proyectoId, partidaId, seCompra) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/partidas/${partidaId}/compra`, method: 'put', data: { se_compra: seCompra } })
}
export function marcarCompraGasto(proyectoId, gastoId, seCompra) {
  return request({ url: `/empleado/presupuestos/${proyectoId}/gastos/${gastoId}/compra`, method: 'put', data: { se_compra: seCompra } })
}
