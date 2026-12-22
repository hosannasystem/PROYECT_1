import request from '@/utils/request'

// Página pública del link del trabajador (sin usuario).

/** → { data: { empresa: { razon_social, logo_url }, proyecto } } (404 si el link no sirve) */
export function verRegistroTrabajador(token) {
  return request({ url: `/registro-trabajador/${encodeURIComponent(token)}`, method: 'get' })
}

/** numero_documento, apellido_paterno, apellido_materno, nombres, celular, correo, password, password_confirmation */
export function registrarTrabajador(token, datos) {
  return request({ url: `/registro-trabajador/${encodeURIComponent(token)}`, method: 'post', data: datos, timeout: 30000 })
}
