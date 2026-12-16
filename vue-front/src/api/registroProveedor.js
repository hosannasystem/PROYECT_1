import request from '@/utils/request'

// Página pública del link del proveedor (sin usuario).

/** → { data: { empresa: { razon_social, logo_url }, monedas, nomenclaturas, bancos, largo_cci, max_cuentas } } (404 si el link no sirve) */
export function verRegistroProveedor(token) {
  return request({ url: `/registro-proveedor/${encodeURIComponent(token)}`, method: 'get' })
}

/** Datos generales + `cuentas` + `password` y `password_confirmation`. Errores con claves `campo` y `cuentas.N.campo`. */
export function registrarProveedor(token, datos) {
  return request({ url: `/registro-proveedor/${encodeURIComponent(token)}`, method: 'post', data: datos, timeout: 30000 })
}
