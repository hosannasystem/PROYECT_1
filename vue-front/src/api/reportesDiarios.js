import request from '@/utils/request'

// «Reporte diario» de obra. quien: 'empleado' (Producción lo llena, Control de proyecto lo revisa, el residente lo ve) | 'staff' (gerente: solo ve).

/** { hoy, proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo, listo: tiene cronograma conforme }] } */
export function opcionesReportes(quien) {
  return request({ url: `/${quien}/reportes-diarios/opciones`, method: 'get' })
}

/** mes: «2026-12». { inicio, dias: [{ fecha, regulariza, se_trabaja, estado | null, partidas, llenado_nombre, revisado_nombre }], regularizacion: { puede, llena, envia,
 *   activa: { id, desde, hasta, motivo, abierto_nombre, abierto_en, pendientes: [fechas], enviados: [{ fecha, cambios }], aprobados, valorizaciones: las cerradas que tocan esos días, excesos } | null, anteriores } } */
export function mesReportes(quien, proyectoId, mes) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}`, method: 'get', params: { mes } })
}

/** datos: { mes, desde, hasta, motivo }. Control de proyecto abre unas fechas pasadas para llenarlas o corregirlas; devuelve lo de mesReportes. */
export function abrirRegularizacion(proyectoId, datos) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/regularizacion`, method: 'post', data: datos })
}

export function terminarRegularizacion(proyectoId, id, mes) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/regularizacion/${id}/terminar`, method: 'post', data: { mes } })
}

/** Todos los días que se regularizan en un Excel, con lo que ya tienen (Producción). */
export function descargarExcelRegularizacion(proyectoId) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/regularizacion/excel`, method: 'get', responseType: 'blob', timeout: 120000 })
}

/** Sin «listo», solo revisa; con { huella: la de la revisión, enviar }, guarda. { errores, no_envia: por qué no se puede enviar, huella, guardado, dias: [{ fecha, estado, partidas, cambios: [{ item, descripcion, unidad, antes, ahora }] }] } */
export function subirExcelRegularizacion(proyectoId, archivo, listo = null) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (listo) {
    datos.append('guardar', '1')
    datos.append('huella', listo.huella)
    if (listo.enviar) datos.append('enviar', '1')
  }
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/regularizacion/excel`, method: 'post', data: datos, timeout: 180000 })
}

/** { fecha, regulariza: horas y consumo opcionales, se_trabaja, periodo, reporte: { estado, cambios, … } | null, cerrado, partidas: [{ id, grupo, item, …, tipo, programado, meta, anterior, posterior: lo de días posteriores (solo al regularizar), hoy, motivo,
 *   recursos: [{ clave, tipo, descripcion, unidad, cuadrilla: | null, cantidad: horas por unidad, detalle, detalle_de: clave de su original | null }] del APU, horas: [{ clave, …, apu, reales, cuadrilla: la del APU, cuadrilla_real, motivo_refuerzo }],
 *   personal: [{ clave, trabajador_id, nombre, horas }],
 *   insumos_partida: [{ clave, descripcion, unidad, cantidad: por unidad de metrado | null, apu_partida: para todo el metrado | null, detalle_de, reemplazado, en_apu, obligatorio, entregado, otros_dias }],
 *   insumos: [{ clave, descripcion, unidad, apu, cantidad }], herramientas: [{ nombre, cantidad }] }], otros_recursos (para agregar),
 *   personal: [{ id, codigo, nombre, cargo, tareo: { letra, asistio, horas } | null, otras_horas }] de la obra,
 *   fotos: [{ id, titulo }], max_fotos, comentarios: [{ area, titulo, texto, autor, puede }], puede_llenar, puede_enviar, puede_revisar } */
export function verReporte(quien, proyectoId, fecha) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}/${fecha}`, method: 'get' })
}

/** filas: [{ partida_id, metrado, motivo, horas: [{ clave, horas, cuadrilla, motivo }], personal: [{ clave, trabajador_id, horas }], insumos: [{ clave, cantidad }], herramientas: [{ nombre, cantidad }] }]. cambios: el del reporte que se tenía en pantalla (0 si no había). */
export function guardarReporte(proyectoId, fecha, filas, cambios, enviar) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}`, method: 'put', data: { filas, cambios, enviar } })
}

export function eliminarReporte(proyectoId, fecha, cambios) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}`, method: 'delete', data: { cambios } })
}

export function revisarReporte(proyectoId, fecha, cambios, aprobar, observacion = null) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}/revision`, method: 'post', data: { cambios, aprobar, observacion }, timeout: 120000 }) // al aprobar arma el PDF y lo manda por correo
}

/** Los correos que reciben el PDF de la obra (gerente): { correos, max, del_principal, envio_listo } */
export function correosReporte(proyectoId) {
  return request({ url: `/staff/reportes-diarios/${proyectoId}/correos`, method: 'get' })
}

export function guardarCorreosReporte(proyectoId, correos) {
  return request({ url: `/staff/reportes-diarios/${proyectoId}/correos`, method: 'put', data: { correos } })
}

// Fotos (Producción) y comentarios (cada área el suyo). Todos devuelven el día como quedó, igual que verReporte.
export function fotoReporte(quien, proyectoId, fecha, id) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}/${fecha}/fotos/${id}`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** foto: Blob JPEG ya achicado (utils/achicarFoto). */
export function subirFoto(proyectoId, fecha, foto, cambios) {
  const datos = new FormData()
  datos.append('foto', foto, 'foto.jpg')
  datos.append('cambios', cambios)
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}/fotos`, method: 'post', data: datos, timeout: 60000 })
}

export function titularFoto(proyectoId, fecha, id, titulo, cambios) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}/fotos/${id}`, method: 'put', data: { titulo, cambios } })
}

export function quitarFoto(proyectoId, fecha, id, cambios) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}/fotos/${id}`, method: 'delete', data: { cambios } })
}

/** area: 'residente' | 'calidad' | 'ssoma' | 'control'. Vacío, se quita. */
export function comentarReporte(proyectoId, fecha, area, texto) {
  return request({ url: `/empleado/reportes-diarios/${proyectoId}/${fecha}/comentarios`, method: 'put', data: { area, texto } })
}

/** formato: 'pdf' | 'excel' (Blob, el reporte guardado de ese día). */
export function descargarReporte(quien, proyectoId, fecha, formato) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}/${fecha}/${formato}`, method: 'get', responseType: 'blob', timeout: 120000 })
}

/** Partidas ejecutadas, metrado por día y horas del mes, en Excel (solo reportes aprobados). */
export function descargarResumenMes(quien, proyectoId, mes) {
  return request({ url: `/${quien}/reportes-diarios/${proyectoId}/resumen/excel`, method: 'get', params: { mes }, responseType: 'blob', timeout: 120000 })
}
