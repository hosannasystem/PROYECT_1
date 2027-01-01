import request from '@/utils/request'

/** «Clientes y prestamistas». quien: 'empleado' (Tesorería o administrador corporativo) | 'staff' (gerente). */
const base = (quien) => (quien === 'staff' ? '/staff/clientes' : '/empleado/clientes')

/** { data, tipos, realiza (puede registrar), ingresos_por (la configuración) } */
export function listarClientes(quien) {
  return request({ url: base(quien), method: 'get' })
}

/** datos: { tipo, documento (RUC o DNI), razon_social, direccion, contacto, telefono, correo, activo, cuenta_banco, cuenta_tipo, cuenta_numero, cuenta_cci } (la cuenta, solo de prestamistas) */
export function guardarCliente(quien, id, datos) {
  return request({ url: id ? `${base(quien)}/${id}` : base(quien), method: id ? 'put' : 'post', data: datos })
}

/** Solo el gerente. Vale para clientes, ingresos, préstamos y cobros. */
export function configurarIngresos(por) {
  return request({ url: `${base('staff')}/quien`, method: 'put', data: { ingresos_por: por } })
}
