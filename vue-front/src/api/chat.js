import request from '@/utils/request'

// Chat del botón flotante. actor: 'empleado' | 'staff' (gerente) | 'proveedor'.
// desde: el área con la que escribe; con: la otra parte (claves que da el servidor).

/** { puntos: [{ clave, nombre, lugar }] } */
export function opcionesChat(actor) {
  return request({ url: `/${actor}/chat/opciones`, method: 'get' })
}

/** { contactos: [{ clave, nombre, lugar, personas, puede_escribir, sin_leer, ultimo: { id, texto, mio, en } | null }] } */
export function contactosChat(actor, desde) {
  return request({ url: `/${actor}/chat/contactos`, method: 'get', params: { desde } })
}

/** rango: { antes } (los anteriores) o { despues } (solo los nuevos). { con, puede_escribir, hay_mas, mensajes: [{ id, texto, autor, mio, yo, en }] } */
export function conversacionChat(actor, desde, con, rango = {}) {
  return request({ url: `/${actor}/chat/conversacion`, method: 'get', params: { desde, con, ...rango } })
}

export function escribirChat(actor, desde, con, texto) {
  return request({ url: `/${actor}/chat/conversacion`, method: 'post', data: { desde, con, texto } })
}

/** Leyó hasta ese mensaje. { total, por_punto } sin leer */
export function leidoChat(actor, desde, con, hasta) {
  return request({ url: `/${actor}/chat/leido`, method: 'post', data: { desde, con, hasta } })
}

/** Para el contador rojo: { total, por_punto: { clave: n } } */
export function sinLeerChat(actor) {
  return request({ url: `/${actor}/chat/sin-leer`, method: 'get' })
}
