import request from '@/utils/request'

// «Revisar rooster»: las áreas del proyecto aceptan o modifican; el residente aprueba.

/** { proyectos, regimenes, hoy } */
export function opcionesRevisarRooster() {
  return request({ url: '/empleado/revisar-rooster/opciones', method: 'get' })
}

/** { roosters: [{ id, desde, hasta, estado, estado_texto, modificado, trabajadores, falta_mi_aceptacion }] } */
export function listaRevisarRooster(proyectoId, regimen) {
  return request({ url: '/empleado/revisar-rooster', method: 'get', params: { proyecto_id: proyectoId, regimen } })
}

export function verRevisarRooster(id) {
  return request({ url: `/empleado/revisar-rooster/${id}`, method: 'get' })
}

/** cambios: [{ rooster_trabajador_id, fecha, leyenda_id (null = vaciar) }] */
export function modificarRooster(id, cambios) {
  return request({ url: `/empleado/revisar-rooster/${id}/dias`, method: 'put', data: { cambios } })
}

export function aceptarRooster(id) {
  return request({ url: `/empleado/revisar-rooster/${id}/aceptar`, method: 'post' })
}

export function aprobarRooster(id) {
  return request({ url: `/empleado/revisar-rooster/${id}/aprobar`, method: 'post' })
}

/** «Bajar Excel» del rooster (Blob). */
export function excelRevisarRooster(id) {
  return request({ url: `/empleado/revisar-rooster/${id}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}
