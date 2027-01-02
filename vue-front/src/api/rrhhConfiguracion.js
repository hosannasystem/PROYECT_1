import request from '@/utils/request'

// «Configuración de RRHH» de la empresa: mensajes de condiciones para el
// trabajador, requisitos de ingreso, formatos impresos y leyenda de tareo.
// quien: 'empleado' (Recursos Humanos: edita) | 'staff' (gerente: solo ve).

/**
 * { mensajes: [{ id, numero, texto }], mensajes_version, mensajes_cambiados_en,
 *   requisitos: [{ id, numero, nombre, activo }],
 *   formatos: [{ tipo, texto, codigo, version, fecha_aprobacion }],
 *   actualizado_nombre, actualizado_en, puede_editar }
 */
export function verConfiguracionRrhh(quien) {
  return request({ url: quien === 'staff' ? '/staff/rrhh-configuracion' : '/empleado/rrhh-configuracion', method: 'get' })
}

/** mensajes: [{ texto }] (en orden) */
export function guardarMensajesRrhh(mensajes) {
  return request({ url: '/empleado/rrhh-configuracion/mensajes', method: 'put', data: { mensajes } })
}

/** requisitos: [{ id?, nombre, activo }] (en orden) */
export function guardarRequisitosRrhh(requisitos) {
  return request({ url: '/empleado/rrhh-configuracion/requisitos', method: 'put', data: { requisitos } })
}

/** formatos: [{ tipo, codigo, version, fecha_aprobacion }] */
export function guardarFormatosRrhh(formatos) {
  return request({ url: '/empleado/rrhh-configuracion/formatos', method: 'put', data: { formatos } })
}

/**
 * Leyenda de tareo (completa, en orden) y horas proyectadas al mes.
 * leyenda: [{ id?, descripcion, abreviatura, codigo, horas_comun, horas_rcc, activo }]
 * horasMes: { comun, rcc }
 */
export function guardarLeyendaRrhh(leyenda, horasMes) {
  return request({ url: '/empleado/rrhh-configuracion/leyenda', method: 'put', data: { leyenda, horas_mes: horasMes } })
}

/** Leyenda del rooster (completa, en orden): [{ id?, descripcion, abreviatura, color, cuenta, activo }] */
export function guardarLeyendaRoosterRrhh(leyendaRooster) {
  return request({ url: '/empleado/rrhh-configuracion/leyenda-rooster', method: 'put', data: { leyenda_rooster: leyendaRooster } })
}

// ── Tareo: categorías, roosters, plazo y feriados, horario de trabajo ──

/** cargos: [{ id?, nombre, activo }] (en orden) */
export function guardarCargosRrhh(cargos) {
  return request({ url: '/empleado/rrhh-configuracion/cargos', method: 'put', data: { cargos } })
}

/** categorias: [{ id?, nombre, activo }] (en orden) */
export function guardarCategoriasRrhh(categorias) {
  return request({ url: '/empleado/rrhh-configuracion/categorias', method: 'put', data: { categorias } })
}

/** indicadores de conducta del personal de obra: [{ id?, nombre, activo }] (en orden) */
export function guardarIndicadoresRrhh(indicadores) {
  return request({ url: '/empleado/rrhh-configuracion/indicadores', method: 'put', data: { indicadores } })
}

/** leyenda de estado de personal: [{ id?, codigo, nombre, activo }] (en orden) */
export function guardarLeyendaEstadoRrhh(leyenda) {
  return request({ url: '/empleado/rrhh-configuracion/leyenda-estado', method: 'put', data: { leyenda_estado: leyenda } })
}

/** roosters: [{ id?, nombre, dias_trabajo, dias_libres, dia_salida, dia_retorno, activo }] */
export function guardarRoostersRrhh(roosters) {
  return request({ url: '/empleado/rrhh-configuracion/roosters', method: 'put', data: { roosters } })
}

/** plazo: días hábiles para justificar una falta; feriados: [{ fecha, descripcion }] */
export function guardarPlazoRrhh(plazo, feriados) {
  return request({ url: '/empleado/rrhh-configuracion/plazo', method: 'put', data: { plazo_justificacion: plazo, feriados } })
}

/** { proyectos: [{ id, codigo, nombre }], proyecto_id, turnos: [...], puede_editar } */
export function verTurnosRrhh(quien, proyectoId) {
  return request({ url: quien === 'staff' ? '/staff/rrhh-configuracion/turnos' : '/empleado/rrhh-configuracion/turnos', method: 'get', params: proyectoId ? { proyecto_id: proyectoId } : {} })
}

/** turnos: [{ id?, nombre, ingreso, salida, refrigerio_inicio, refrigerio_fin, almuerzo_inicio, almuerzo_fin, activo }] */
export function guardarTurnosRrhh(proyectoId, turnos) {
  return request({ url: '/empleado/rrhh-configuracion/turnos', method: 'put', data: { proyecto_id: proyectoId, turnos } })
}
