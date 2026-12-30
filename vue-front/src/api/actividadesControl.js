import request from '@/utils/request'

// «Actividades de control» de cada proyecto (las cambia Control de proyecto).
const BASE = '/empleado/actividades-control'

/** { proyectos: [{ id, codigo, nombre }] } */
export function opcionesActividades() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

/** { puede_editar, hoy, grupos: [{ id, nombre, actividades: [{ id, codigo, nombre, estado, desde, hasta, periodos }] }] } */
export function verActividades(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}`, method: 'get' })
}

/** Lo que no viene en grupos no se toca: lo que se borra va en los «quitar». */
export function guardarActividades(proyectoId, grupos, quitarGrupos, quitarActividades) {
  return request({ url: `${BASE}/${proyectoId}`, method: 'put', data: { grupos, quitar_grupos: quitarGrupos, quitar_actividades: quitarActividades } })
}

export function terminarActividad(proyectoId, id, fecha) {
  return request({ url: `${BASE}/${proyectoId}/${id}/terminar`, method: 'post', data: { fecha } })
}

/** hasta: null = sin fecha de término */
export function reactivarActividad(proyectoId, id, fecha, hasta) {
  return request({ url: `${BASE}/${proyectoId}/${id}/reactivar`, method: 'post', data: { fecha, hasta } })
}

/** { puede_editar, tiempos: [{ id, grupo, codigo, nombre, activo, en_uso }] } */
export function verTiempos(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}/tiempos`, method: 'get' })
}

export function guardarTiempos(proyectoId, filas, quitar) {
  return request({ url: `${BASE}/${proyectoId}/tiempos`, method: 'put', data: { filas, quitar } })
}

/** { partidas: [{ item, nivel, es_titulo, descripcion }] } */
export function partidasPresupuesto(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}/presupuesto`, method: 'get' })
}

/** { horas: { [actividadId]: { asignadas, trabajadas, diferencia, sin_repartir, por_aprobar, control_dia, produccion_dia, partes: [] } } } */
export function verHorasActividades(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}/horas`, method: 'get' })
}

/** { puede_editar, puede_horas, equipos: [{ id, tipo, codigo, descripcion, operadores: [{ nombre, turno, asignacion_id, horas: { [id]: h } }], actividades: [ids], horas_control: { [id]: h } }] } */
export function verEquiposActividades(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}/equipos`, method: 'get' })
}

/** agregar y quitar: ids de actividades; horas: { [id]: horas por día }. Lo que no viene no se toca. */
export function asignarActividades(proyectoId, equipoId, agregar, quitar, horas) {
  return request({ url: `${BASE}/${proyectoId}/equipos/${equipoId}`, method: 'put', data: { agregar, quitar, horas } })
}

/** Producción: horas por día de cada operador. filas: [{ asignacion_id, actividad_id, horas }] */
export function guardarHorasProduccion(proyectoId, equipoId, filas) {
  return request({ url: `${BASE}/${proyectoId}/equipos/${equipoId}/horas`, method: 'put', data: { filas } })
}

/** marca: 'realizado' | 'falta' (solo Producción) */
export function marcarActividad(proyectoId, id, marca) {
  return request({ url: `${BASE}/${proyectoId}/${id}/marcar`, method: 'post', data: { marca } })
}
