import request from '@/utils/request'

// «Historial del trabajador» (hoja de vida): junta por DNI lo ya registrado.
// quien: 'empleado' (RRHH, administrador corporativo, residente) | 'staff' (gerente).
const base = (quien) => `/${quien}/historial-trabajador`

/** { proyectos: [{ id, codigo, nombre, ve_retirados, sin_dni }] } */
export function opcionesHistorial(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/**
 * filtros: { buscar, clase: 'trabajador' | 'staff', estado: 'activo' | 'retirado', conducta: 'positivo' | 'negativo' | 'sin_acciones',
 *   marca: 'recomendado' | 'no_recomendado' | 'sin_marca', deben: 1, orden, sentido }
 * { data: [{ dni, nombre_completo, cargo, tipo, activo, conducta, asistencia, epp, herramientas, marca }], total, pagina, por_pagina }
 */
export function listarHistorial(quien, proyectoId, page = 1, filtros = {}) {
  return request({ url: base(quien), method: 'get', params: { proyecto_id: proyectoId, page, ...filtros } })
}

/**
 * La hoja de vida: { obra, persona, resumen, linea: { data, total }, conducta, asistencia, obras, epp, herramientas, ficha,
 *   marcas: [{ id, valor, texto, motivo, nombre, en }], puede_marcar }
 */
export function verHistorial(quien, proyectoId, dni) {
  return request({ url: `${base(quien)}/${encodeURIComponent(dni)}`, method: 'get', params: { proyecto_id: proyectoId } })
}

/** Excel de la lista, con los mismos filtros y orden (todas las páginas). */
export function excelHistorial(quien, proyectoId, filtros = {}) {
  return request({ url: `${base(quien)}/excel`, method: 'get', params: { proyecto_id: proyectoId, ...filtros }, responseType: 'blob', timeout: 60000 })
}

/** La hoja de vida en PDF, para imprimir. */
export function pdfHistorial(quien, proyectoId, dni) {
  return request({ url: `${base(quien)}/${encodeURIComponent(dni)}/pdf`, method: 'get', params: { proyecto_id: proyectoId }, responseType: 'blob', timeout: 60000 })
}

/** Solo Recursos Humanos. datos: { proyecto_id, valor, motivo, ultima_id }. Devuelve la hoja de vida y message. */
export function marcarRecomendacion(quien, dni, datos) {
  return request({ url: `${base(quien)}/${encodeURIComponent(dni)}/recomendacion`, method: 'post', data: datos })
}
