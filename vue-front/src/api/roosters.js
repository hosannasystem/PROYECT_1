import request from '@/utils/request'

// «Rooster» de Recursos Humanos: proyecto + régimen + rango DESDE-HASTA.

/** { proyectos, regimenes, leyenda (del rooster), ciclos (14X7, 5X2…), max_dias, hoy } */
export function opcionesRooster() {
  return request({ url: '/empleado/roosters/opciones', method: 'get' })
}

/** { roosters: [{ id, desde, hasta, estado, estado_texto, modificado, trabajadores }] } */
export function listaRoosters(proyectoId, regimen) {
  return request({ url: '/empleado/roosters', method: 'get', params: { proyecto_id: proyectoId, regimen } })
}

export function crearRooster(proyectoId, regimen, desde, hasta) {
  return request({ url: '/empleado/roosters', method: 'post', data: { proyecto_id: proyectoId, regimen, desde, hasta } })
}

export function verRooster(id) {
  return request({ url: `/empleado/roosters/${id}`, method: 'get' })
}

/** cambios: [{ rooster_trabajador_id, fecha, leyenda_id (null = vaciar) }] — todo o nada. */
export function guardarRooster(id, cambios) {
  return request({ url: `/empleado/roosters/${id}/dias`, method: 'put', data: { cambios } })
}

/** datos: { modo: 'propio' | 'elegido', leyenda_guardia_id, leyenda_libre_id, rrhh_rooster_id?, inicio?, trabajadores? } */
export function cicloRooster(id, datos) {
  return request({ url: `/empleado/roosters/${id}/ciclo`, method: 'post', data: datos })
}

export function enviarRooster(id) {
  return request({ url: `/empleado/roosters/${id}/enviar`, method: 'post' })
}

/** RRHH lo cierra (aprobado): ya nadie lo cambia y el tareo usa sus días libres. */
export function cerrarRooster(id) {
  return request({ url: `/empleado/roosters/${id}/cerrar`, method: 'post' })
}

export function eliminarRooster(id) {
  return request({ url: `/empleado/roosters/${id}`, method: 'delete' })
}

/** «Bajar Excel»: el rooster como la hoja modelo (Blob). */
export function excelRooster(id) {
  return request({ url: `/empleado/roosters/${id}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

/** «Subir Excel» lleno: sin guardar devuelve la revisión; con guardar, cambia las casillas. */
export function importarRooster(id, archivo, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/roosters/${id}/importar`, method: 'post', data: datos, timeout: 120000 })
}
