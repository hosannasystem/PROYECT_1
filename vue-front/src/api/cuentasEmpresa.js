import request from '@/utils/request'

/** «Cuentas de la empresa». quien: 'empleado' (Tesorería o administrador corporativo) | 'staff' (gerente, solo ve). */
const base = (quien) => (quien === 'staff' ? '/staff/cuentas-empresa' : '/empleado/cuentas-empresa')

/** { data: cuentas con su saldo, edita, hoy, totales, monedas, tipos, bancos } */
export function listarCuentasEmpresa(quien) {
  return request({ url: base(quien), method: 'get' })
}

/** { cuenta, saldo_anterior, saldo_final, entra, sale, data: el último primero } */
export function movimientosDeCuenta(quien, id, params) {
  return request({ url: `${base(quien)}/${id}/movimientos`, method: 'get', params })
}

export function guardarCuentaEmpresa(id, datos) {
  return request({ url: id ? `${base()}/${id}` : base(), method: id ? 'put' : 'post', data: datos })
}

/** datos: { tipo: 'ingreso' | 'egreso' | 'transferencia', fecha, monto, concepto, operacion, destino_id, monto_destino } */
export function registrarMovimiento(id, datos) {
  return request({ url: `${base()}/${id}/movimientos`, method: 'post', data: datos })
}

export function anularMovimiento(id, motivo) {
  return request({ url: `${base()}/movimientos/${id}/anular`, method: 'post', data: { motivo } })
}
