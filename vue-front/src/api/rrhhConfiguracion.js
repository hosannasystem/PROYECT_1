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
