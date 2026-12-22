import request from '@/utils/request'

// «Trabajadores de obra» (obreros) de cada proyecto.
// quien: 'empleado' (Recursos Humanos: registra) | 'staff' (gerente: solo ve).
// Los adicionales usan la lista de su proyecto.
const base = (quien) => (quien === 'staff' ? '/staff/trabajadores' : '/empleado/trabajadores')

/** { proyectos: [{ id, codigo, nombre, adicionales: [códigos], total, activos }], puede_editar } */
export function opcionesTrabajadores(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { proyecto, data: [{ id, codigo, nombre_completo, dni, cargo, activo, actualizado_nombre, actualizado_en }], siguiente_codigo } */
export function listarTrabajadores(quien, proyectoId) {
  return request({ url: base(quien), method: 'get', params: { proyecto_id: proyectoId } })
}

/** datos: { proyecto_id, codigo?, nombre_completo, dni?, cargo? } */
export function crearTrabajador(datos) {
  return request({ url: '/empleado/trabajadores', method: 'post', data: datos })
}

/** datos: { codigo, nombre_completo, dni, cargo, activo } */
export function guardarTrabajador(id, datos) {
  return request({ url: `/empleado/trabajadores/${id}`, method: 'put', data: datos })
}

export function borrarTrabajador(id) {
  return request({ url: `/empleado/trabajadores/${id}`, method: 'delete' })
}

/** Revisa (guardar = false) o guarda (guardar = true) los trabajadores del Excel. */
export function importarTrabajadores(proyectoId, archivo, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  datos.append('proyecto_id', proyectoId)
  if (guardar) datos.append('guardar', '1')
  return request({ url: '/empleado/trabajadores/importar', method: 'post', data: datos, timeout: 120000 })
}

export function excelTrabajadores(quien, proyectoId) {
  return request({ url: `${base(quien)}/excel`, method: 'get', params: { proyecto_id: proyectoId }, responseType: 'blob', timeout: 60000 })
}

export function modeloTrabajadores() {
  return request({ url: '/empleado/trabajadores/modelo', method: 'get', responseType: 'blob', timeout: 60000 })
}

/** Herramientas que ese trabajador tiene en su poder. params: { buscar, vencidas } → { data, totales, hoy } */
export function porDevolverTrabajador(quien, id, params) {
  return request({ url: `${base(quien)}/${id}/por-devolver`, method: 'get', params })
}

/**
 * Ficha del trabajador (se busca por su DNI).
 * { trabajador, ficha (null si no tiene), estado: sin_dni|sin_ficha|incompleta|completa,
 *   puede_editar, ve_remuneracion, edita_remuneracion, opciones }
 */
export function verFichaTrabajador(quien, trabajadorId) {
  // El trabajador ve SU ficha (sin id).
  const url = quien === 'trabajador' ? '/trabajador/ficha' : `${base(quien)}/${trabajadorId}/ficha`
  return request({ url, method: 'get' })
}

/** datos: todos los campos de la ficha (lo mismo que llega en «ficha») */
export function guardarFichaTrabajador(trabajadorId, datos, quien = 'empleado') {
  const url = quien === 'trabajador' ? '/trabajador/ficha' : `/empleado/trabajadores/${trabajadorId}/ficha`
  return request({ url, method: 'put', data: datos })
}

/**
 * Formato de ingreso en PDF ya llenado (se arma al momento; no se guarda en el servidor).
 * tipo: ficha | induccion | pensionario | domicilio | quinta | todos
 */
export function pdfFichaTrabajador(quien, trabajadorId, tipo) {
  const url = quien === 'trabajador' ? `/trabajador/ficha/pdf/${tipo}` : `${base(quien)}/${trabajadorId}/ficha/pdf/${tipo}`
  return request({ url, method: 'get', responseType: 'blob', timeout: 60000 })
}

// ── Requisitos y conformidad (Recursos Humanos) ──

/** → { revision, requisitos, falta, ficha_estado, puede_editar, puede_conformidad } */
export function requisitosTrabajador(quien, trabajadorId) {
  return request({ url: `${base(quien)}/${trabajadorId}/requisitos`, method: 'get' })
}

/** Marca (o desmarca) un requisito como entregado en físico. */
export function marcarRequisitoTrabajador(trabajadorId, requisitoId, recibido) {
  return request({ url: `/empleado/trabajadores/${trabajadorId}/requisitos/${requisitoId}`, method: 'put', data: { recibido } })
}

export function observarFichaTrabajador(trabajadorId, observacion) {
  return request({ url: `/empleado/trabajadores/${trabajadorId}/observar`, method: 'post', data: { observacion } })
}

export function darConformidadTrabajador(trabajadorId) {
  return request({ url: `/empleado/trabajadores/${trabajadorId}/conformidad`, method: 'post' })
}

export function quitarConformidadTrabajador(trabajadorId, motivo) {
  return request({ url: `/empleado/trabajadores/${trabajadorId}/quitar-conformidad`, method: 'post', data: { motivo } })
}

// ── Inducción con fechas (fase 9): una fecha por área; solo RRHH las pone ──
export function induccionTrabajador(quien, trabajadorId) {
  return request({ url: `${base(quien)}/${trabajadorId}/induccion`, method: 'get' })
}

/** fechas: { rrhh: 'aaaa-mm-dd' | '', ssomac: …, … } (vacío = quitar la fecha) */
export function guardarInduccionTrabajador(trabajadorId, fechas) {
  return request({ url: `/empleado/trabajadores/${trabajadorId}/induccion`, method: 'put', data: { fechas } })
}
