import request from '@/utils/request'

// «Mis herramientas» del trabajador (entra con su DNI) y del staff: solo ver lo suyo.
const URL = { trabajador: '/trabajador/herramientas', empleado: '/empleado/mis-herramientas' }

/**
 * quien: 'trabajador' | 'empleado'.
 * { a_cargo: [{ descripcion, codigo_inventario, tiene, en_tramite, por_devolver, fecha_entrega, fecha_devolucion, dias_atraso, … }],
 *   devuelto: [{ fecha, descripcion, cantidad, condicion, condicion_texto, … }], resumen: { herramientas, por_devolver, en_tramite, vencidas }, hoy }
 */
export function misHerramientas(quien) {
  return request({ url: URL[quien], method: 'get' })
}
