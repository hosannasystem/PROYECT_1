import request from '@/utils/request'

// «Correo de envío» de la empresa (solo el gerente): el Gmail con el que se
// envían los requerimientos a los proveedores.

const BASE = '/staff/correo-envio'

export function verCorreoEnvio() {
  return request({ url: BASE, method: 'get' })
}

/** datos: { correo, nombre, clave } (clave vacía = conservar la guardada) */
export function guardarCorreoEnvio(datos) {
  return request({ url: BASE, method: 'put', data: datos })
}

export function quitarCorreoEnvio() {
  return request({ url: BASE, method: 'delete' })
}

/** destino opcional: si no, se envía a la misma cuenta. */
export function probarCorreoEnvio(destino) {
  return request({ url: `${BASE}/probar`, method: 'post', data: destino ? { destino } : {}, timeout: 60000 })
}
