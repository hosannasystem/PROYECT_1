import request from '@/utils/request'

// «Operadores de equipos» (jefe de equipos, asistente, Producción; el controlador mira).
const BASE = '/empleado/operadores-equipos'

export function opcionesOperadoresEquipos() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

/** { puede_asignar, puede_confirmar, hoy, motivos, operadores, equipos: [{ id, codigo, turnos: [{ turno, texto, asignacion }], lo_tiene, por_confirmar }] } */
export function verOperadoresEquipos(proyectoId) {
  return request({ url: `${BASE}/${proyectoId}`, method: 'get' })
}

export function historialEquipo(equipoId) {
  return request({ url: `${BASE}/equipo/${equipoId}/historial`, method: 'get' })
}

/** datos: { trabajador_id, turno: 'dia' | 'noche', desde, actividades: [id], horas: { [id]: horas } } */
export function asignarOperador(equipoId, datos) {
  return request({ url: `${BASE}/equipo/${equipoId}/asignar`, method: 'post', data: datos })
}

/** Mueve al operador a otras actividades sin quitarlo: { actividades: [id], horas: { [id]: horas por día }, desde } */
export function cambiarFrente(id, datos) {
  return request({ url: `${BASE}/asignacion/${id}/frente`, method: 'post', data: datos })
}

export function terminarAsignacion(id, hasta) {
  return request({ url: `${BASE}/asignacion/${id}/terminar`, method: 'post', data: { hasta } })
}

/** El jefe anota la entrega por el operador: { fecha, motivo, items: [{ item_id, ok, condicion, comentario }] } */
export function entregarPorOperador(recepcionId, datos) {
  return request({ url: `${BASE}/recepcion/${recepcionId}/entregar`, method: 'post', data: datos })
}

export function confirmarEntrega(recepcionId) {
  return request({ url: `${BASE}/recepcion/${recepcionId}/confirmar`, method: 'post' })
}

// ── «Mis equipos» del operador o conductor ──

/** { hoy, motivos, equipos: [{ asignacion_id, codigo, recepcion, lo_tiene, puede_recibir, ultima_entrega, accesorios }] } */
export function verMisEquipos() {
  return request({ url: '/trabajador/equipos', method: 'get' })
}

/** datos: { fecha, items: [{ accesorio_id, ok, condicion, comentario }] } */
export function recibirEquipo(asignacionId, datos) {
  return request({ url: `/trabajador/equipos/${asignacionId}/recibir`, method: 'post', data: datos })
}

export function entregarEquipo(recepcionId, datos) {
  return request({ url: `/trabajador/equipos/recepcion/${recepcionId}/entregar`, method: 'post', data: datos })
}
