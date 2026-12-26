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

/** { partidas: [{ item, nivel, es_titulo, descripcion }] } */
export function partidasPresupuesto(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}/presupuesto`, method: 'get' })
}
