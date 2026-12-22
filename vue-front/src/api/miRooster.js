import request from '@/utils/request'

// «Mi rooster» del trabajador (entra con su DNI): solo ver.

/** { roosters: [{ rooster_id, desde, hasta, proyecto, regimen_texto, estado, estado_texto }], hoy } */
export function misRoosters() {
  return request({ url: '/trabajador/rooster', method: 'get' })
}

/** Su fila: { desde, hasta, fechas, estado_texto, trabajador, dias: { fecha: { abreviatura, descripcion, color, cuenta } }, conteo, leyenda } */
export function verMiRooster(roosterId) {
  return request({ url: `/trabajador/rooster/${roosterId}`, method: 'get' })
}
