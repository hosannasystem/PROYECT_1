import request from '@/utils/request'

// «Ver fuerza laboral» (solo ver). quien: 'empleado' | 'staff' (gerente).
const base = (quien) => `/${quien}/fuerza-laboral`

/** { proyectos, regimenes, max_dias, desde, hasta, hoy } */
export function opcionesFuerzaLaboral(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { cantidades: [{ id, item, descripcion, abreviatura, cantidad }], total_personas, personas, meses, sin_cerrar } */
export function verFuerzaLaboral(quien, proyectoId, regimen, desde, hasta) {
  return request({ url: base(quien), method: 'get', params: { proyecto_id: proyectoId, regimen, desde, hasta }, timeout: 60000 })
}

/** «Descargar fuerza laboral en Excel»: con leyendaId, «por leyenda»; sin él, «en general» (Blob). */
export function excelFuerzaLaboral(quien, proyectoId, regimen, desde, hasta, leyendaId = null) {
  const params = { proyecto_id: proyectoId, regimen, desde, hasta }
  if (leyendaId) params.leyenda_id = leyendaId
  return request({ url: `${base(quien)}/excel`, method: 'get', params, responseType: 'blob', timeout: 60000 })
}
