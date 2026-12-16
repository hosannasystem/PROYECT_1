import request from '@/utils/request'

// Pantallas del proveedor que entró: sus datos generales y sus cuentas bancarias.

/** → { data: { datos, cuentas, listas: { monedas, nomenclaturas, bancos, largo_cci, max_cuentas } } } */
export function verMisDatos() {
  return request({ url: '/proveedor/mis-datos', method: 'get' })
}

/** Corrige los datos generales (el RUC no cambia). → { data: { datos, cuentas }, proveedor } */
export function guardarMisDatos(datos) {
  return request({ url: '/proveedor/mis-datos', method: 'put', data: datos })
}

/** Guarda toda la lista (con `id` se corrigen; sin `id` se agregan; las que faltan se quitan). */
export function guardarMisCuentas(cuentas) {
  return request({ url: '/proveedor/mis-cuentas', method: 'put', data: { cuentas } })
}
