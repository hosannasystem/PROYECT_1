import request from '@/utils/request'

/** «Cuentas de la empresa». quien: 'empleado' (Tesorería o administrador corporativo) | 'staff' (gerente). */
const base = (quien) => (quien === 'staff' ? '/staff/cuentas-empresa' : '/empleado/cuentas-empresa')

/** { data: cuentas con su saldo, edita (movimientos), administra (crea cuentas), hoy, totales, monedas, tipos, bancos } */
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

/** datos: { tipo: 'ingreso' | 'egreso' | 'transferencia', fecha, fecha_valor, monto, concepto, operacion, origen, referencia, destino_id, monto_destino } */
export function registrarMovimiento(id, datos) {
  return request({ url: `${base()}/${id}/movimientos`, method: 'post', data: datos })
}

export function anularMovimiento(id, motivo) {
  return request({ url: `${base()}/movimientos/${id}/anular`, method: 'post', data: { motivo } })
}
