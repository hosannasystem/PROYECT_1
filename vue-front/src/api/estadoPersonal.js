import request from '@/utils/request'

// «Ver estado de personal». quien: 'empleado' | 'staff' (gerente: solo ver).
const base = (quien) => `/${quien}/estado-personal`

/** { proyectos, desde, hasta } */
export function opcionesEstadoPersonal(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** { proyecto, ahora, leyenda, personal, paradas, por_estado, resumen, puede_corregir } */
export function verEstadoPersonal(quien, proyectoId, desde, hasta) {
  return request({ url: base(quien), method: 'get', params: { proyecto_id: proyectoId, desde, hasta } })
}

export function excelEstadoPersonal(quien, proyectoId, desde, hasta) {
  return request({ url: `${base(quien)}/excel`, method: 'get', params: { proyecto_id: proyectoId, desde, hasta }, responseType: 'blob', timeout: 60000 })
}

/** [{ campo, antes, despues, nombre, fecha }] */
export function cambiosParada(quien, id) {
  return request({ url: `${base(quien)}/${id}/cambios`, method: 'get' })
}

/** Recursos Humanos: { rrhh_leyenda_estado_id, inicio, fin, motivo } */
export function corregirParada(id, datos) {
  return request({ url: `${base('empleado')}/${id}`, method: 'put', data: datos })
}

export function anularParada(id, motivo) {
  return request({ url: `${base('empleado')}/${id}/anular`, method: 'post', data: { motivo } })
}
