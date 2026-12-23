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
