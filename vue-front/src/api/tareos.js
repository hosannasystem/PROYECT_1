import request from '@/utils/request'

// «Tareo» de Recursos Humanos: uno por proyecto + mes + régimen.

/** { proyectos: [{ id, codigo, nombre }], regimenes: [{ valor, texto }], leyenda: [...], hoy } */
export function opcionesTareo() {
  return request({ url: '/empleado/tareos/opciones', method: 'get' })
}

/** Abre (o trae) el tareo. Devuelve el tareo completo (resumen). */
export function abrirTareo(proyectoId, anio, mes, regimen) {
  return request({ url: '/empleado/tareos/abrir', method: 'post', data: { proyecto_id: proyectoId, anio, mes, regimen } })
}

export function verTareo(id) {
  return request({ url: `/empleado/tareos/${id}`, method: 'get' })
}

/**
 * Guarda varias casillas de una vez (todo o nada).
 * cambios: [{ tareo_trabajador_id, fecha, leyenda_id (null = vaciar), motivo, hora_entrada, hora_salida, horas }]
 */
export function guardarTareo(id, cambios) {
  return request({ url: `/empleado/tareos/${id}/dias`, method: 'put', data: { cambios } })
}

/** Pone la letra de día libre (leyendaId) en las casillas vacías que el rooster marca libres. */
export function roosterTareo(id, leyendaId) {
  return request({ url: `/empleado/tareos/${id}/rooster`, method: 'post', data: { leyenda_id: leyendaId } })
}

