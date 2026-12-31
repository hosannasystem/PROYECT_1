import request from '@/utils/request'

/** «Cuentas de la empresa». quien: 'empleado' (Tesorería o administrador corporativo) | 'staff' (gerente). */
const base = (quien) => (quien === 'staff' ? '/staff/cuentas-empresa' : '/empleado/cuentas-empresa')

/** { data: cuentas con su saldo, edita (movimientos), administra (crea cuentas), transfiere (pasa entre cuentas), transferencias_por, hoy, totales, monedas, tipos, bancos } */
export function listarCuentasEmpresa(quien) {
  return request({ url: base(quien), method: 'get' })
}

/** { cuenta, saldo_anterior, saldo_final, entra, sale, data: por fecha, lo más antiguo primero } */
export function movimientosDeCuenta(quien, id, params) {
  return request({ url: `${base(quien)}/${id}/movimientos`, method: 'get', params })
}

export function guardarCuentaEmpresa(quien, id, datos) {
  return request({ url: id ? `${base(quien)}/${id}` : base(quien), method: id ? 'put' : 'post', data: datos })
}

/** params: { desde, hasta } o { modelo: 1 } para bajarlo vacío */
export function descargarMovimientos(quien, id, params) {
  return request({ url: `${base(quien)}/${id}/movimientos/excel`, method: 'get', params, responseType: 'blob', timeout: 120000 })
}

/** Sin guardar solo revisa: { filas, resumen, cambios }. incluir: filas «parecido» que sí se registran. */
export function importarMovimientos(id, archivo, guardar = false, incluir = []) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  incluir.forEach((f) => datos.append('incluir[]', f))
  return request({ url: `${base()}/${id}/movimientos/importar`, method: 'post', data: datos, timeout: 120000 })
}

/** clase: 'mano' | 'pago'; datos: { fecha_valor, origen, referencia } */
export function completarMovimiento(clase, id, datos) {
  return request({ url: `${base()}/movimientos/${clase}/${id}`, method: 'put', data: datos })
}

/** Lo hace quien diga la configuración. datos: { origen_id, destino_id, fecha, monto, tipo_cambio, monto_destino, comision, concepto, operacion, fecha_valor, origen, referencia } */
export function pasarEntreCuentas(quien, datos) {
  return request({ url: `${base(quien)}/transferencias`, method: 'post', data: datos })
}

/** { data: { valor, fecha } | null } el de Contabilidad que vale ese día */
export function tipoCambioDe(quien, fecha) {
  return request({ url: `${base(quien)}/tipo-cambio`, method: 'get', params: { fecha } })
}

/** Solo el gerente. por: 'gerente' | 'ambos' | 'tesorero' */
export function configurarTransferencias(por) {
  return request({ url: `${base('staff')}/transferencias/quien`, method: 'put', data: { transferencias_por: por } })
}

/** datos: { tipo: 'ingreso' | 'egreso', fecha, fecha_valor, monto, concepto, operacion, origen, referencia } */
export function registrarMovimiento(id, datos) {
  return request({ url: `${base()}/${id}/movimientos`, method: 'post', data: datos })
}

export function anularMovimiento(quien, id, motivo) {
  return request({ url: `${base(quien)}/movimientos/${id}/anular`, method: 'post', data: { motivo } })
}
