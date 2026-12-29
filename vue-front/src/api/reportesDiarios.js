import request from '@/utils/request'

// «Reporte diario» de obra. quien: 'empleado' (Producción lo llena, Control de proyecto lo revisa, el residente lo ve) | 'staff' (gerente: solo ve).

/** { hoy, proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo, listo: tiene cronograma conforme }] } */
export function opcionesReportes(quien) {
  return request({ url: `/${quien}/reportes-diarios/opciones`, method: 'get' })
}

/** mes: «2026-12». { inicio, dias: [{ fecha, se_trabaja, estado | null, partidas, llenado_nombre, revisado_nombre }] } */
export function mesReportes(quien, proyectoId, mes) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}`, method: 'get', params: { mes } })
}

/** { fecha, se_trabaja, periodo, reporte: { estado, cambios, … } | null, cerrado, partidas: [{ id, grupo, item, …, tipo, programado, meta, anterior, hoy, motivo,
 *   recursos: [{ clave, tipo, descripcion, unidad, cantidad: horas por unidad }] del APU, horas: [{ clave, …, apu, reales }] }], otros_recursos (para agregar), puede_llenar, puede_enviar, puede_revisar } */
export function verReporte(quien, proyectoId, fecha) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}/${fecha}`, method: 'get' })
}

/** filas: [{ partida_id, metrado, motivo, horas: [{ clave, horas }] }]. cambios: el del reporte que se tenía en pantalla (0 si no había). */
export function guardarReporte(proyectoId, fecha, filas, cambios, enviar) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}`, method: 'put', data: { filas, cambios, enviar } })
}

export function eliminarReporte(proyectoId, fecha, cambios) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}`, method: 'delete', data: { cambios } })
}

export function revisarReporte(proyectoId, fecha, cambios, aprobar, observacion = null) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}/revision`, method: 'post', data: { cambios, aprobar, observacion } })
}
