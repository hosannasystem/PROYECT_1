import request from '@/utils/request'

// «Tareo» de Recursos Humanos: uno por proyecto + mes + régimen.

/** { proyectos: [{ id, codigo, nombre }], regimenes: [{ valor, texto }], leyenda: [...], hoy } */
export function opcionesTareo(corporativo = false) {
  return request({ url: '/empleado/tareos/opciones', method: 'get', params: corporativo ? { corporativo: 1 } : {} })
}

/** El administrador corporativo abre (o trae) el tareo de la oficina central. */
export function abrirTareoCorporativo(anio, mes) {
  return request({ url: '/empleado/tareos/abrir', method: 'post', data: { corporativo: true, anio, mes } })
}

/** «Cerrar mes» del tareo corporativo: ya no se cambia. */
export function cerrarTareo(id) {
  return request({ url: `/empleado/tareos/${id}/cerrar`, method: 'post' })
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

/** «Importar Excel»: sin guardar devuelve la revisión; con guardar, cambia las casillas. */
export function importarTareo(id, archivo, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/tareos/${id}/importar`, method: 'post', data: datos, timeout: 120000 })
}

// «Ver tareo» (solo ver y descargar). quien: 'empleado' | 'staff'.
const baseVer = (quien) => `/${quien}/ver-tareo`

export function opcionesVerTareo(quien) {
  return request({ url: `${baseVer(quien)}/opciones`, method: 'get' })
}

/** En «Ver tareo», la opción de la oficina central en lugar de un proyecto. */
export const OFICINA = 'oficina'

/** { tareo: {...} | null } — aquí no se crea el tareo. */
export function buscarTareo(quien, proyectoId, anio, mes, regimen) {
  const params = proyectoId === OFICINA ? { corporativo: 1, anio, mes } : { proyecto_id: proyectoId, anio, mes, regimen }
  return request({ url: `${baseVer(quien)}/buscar`, method: 'get', params })
}

export function excelTareo(quien, id) {
  return request({ url: `${baseVer(quien)}/${id}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function pdfTareo(quien, id) {
  return request({ url: `${baseVer(quien)}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 120000 })
}

/** RRHH lo envía al Residente de obra. */
export function enviarTareo(id) {
  return request({ url: `/empleado/tareos/${id}/enviar`, method: 'post' })
}

/** El Residente lo aprueba (queda cerrado). */
export function aprobarTareo(id) {
  return request({ url: `/empleado/ver-tareo/${id}/aprobar`, method: 'post' })
}

/** El Residente lo devuelve con un motivo. */
export function devolverTareo(id, motivo) {
  return request({ url: `/empleado/ver-tareo/${id}/devolver`, method: 'post', data: { motivo } })
}

/** Producción o el Residente comentan un trabajador (texto vacío = quitar). */
export function comentarTareo(id, tareoTrabajadorId, tipo, texto) {
  return request({ url: `/empleado/ver-tareo/${id}/comentarios`, method: 'put', data: { tareo_trabajador_id: tareoTrabajadorId, tipo, texto } })
}

/** Justificaciones de faltas de los trabajadores de este tareo. */
export function justificacionesTareo(id) {
  return request({ url: `/empleado/tareos/${id}/justificaciones`, method: 'get' })
}

/** RRHH responde: accion 'mensaje' | 'aceptar' | 'improcedente'. */
export function responderJustificacion(id, justificacionId, accion, texto) {
  return request({ url: `/empleado/tareos/${id}/justificaciones/${justificacionId}`, method: 'post', data: { accion, texto } })
}
