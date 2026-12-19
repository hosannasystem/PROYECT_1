import request from '@/utils/request'

// Almacenes de la empresa del usuario. `tipo`: 'proyecto' (obra),
// 'sede_central' o 'transito'.

/** Estados del almacén: [{ valor, texto }]. */
export function listarEstadosAlmacen() {
  return request({ url: '/staff/almacenes/estados', method: 'get' })
}

/**
 * Proyectos y adicionales que se pueden asignar a un almacén de obra:
 * [{ id, codigo, nombre, estado, estado_texto, es_adicional, padre_codigo }].
 */
export function listarProyectosParaAlmacen() {
  return request({ url: '/staff/almacenes/proyectos', method: 'get' })
}

/**
 * Quiénes pueden ser responsables en almacenes de un tipo (empleados activos
 * con área que usa el módulo Almacén): [{ id, nombre_completo, dni,
 * proyecto_id, area, tiene_acceso }]. En obra, cada fila filtra por su proyecto.
 */
export function listarResponsablesAlmacen(tipo) {
  return request({ url: '/staff/almacenes/responsables', method: 'get', params: { tipo } })
}

export function listarAlmacenes(tipo) {
  return request({ url: '/staff/almacenes', method: 'get', params: { tipo } })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id) de un
 * tipo. Todo o nada: si una fila tiene error no se guarda ninguna
 * (errores con claves `filas.N.campo`). Devuelve la lista al día.
 */
/** Historial de responsables de un almacén: [{ id, empleado_nombre, fecha_inicio, fecha_fin, motivo }]. */
export function historialResponsablesAlmacen(id) {
  return request({ url: `/staff/almacenes/${id}/historial-responsables`, method: 'get' })
}

export function guardarLoteAlmacenes(tipo, filas) {
  return request({ url: '/staff/almacenes/lote', method: 'put', params: { tipo }, data: { filas } })
}
