import request from '@/utils/request'

// «Rubros de proveedores» (hospedaje, ferretería...). actor: 'staff' (gerente) o 'empleado' (Logística).

/** → { data: [{ id, nombre, activo, clave }] }. Con clave: lo usan los pedidos y no se desactiva. */
export function listarRubros(actor = 'empleado') {
  return request({ url: `/${actor}/rubros-proveedor`, method: 'get' })
}

/** Filas nuevas (sin id) y corregidas, todo o nada. Errores `filas.N.campo`. */
export function guardarLoteRubros(filas, actor = 'empleado') {
  return request({ url: `/${actor}/rubros-proveedor/lote`, method: 'put', data: { filas } })
}

/** Logística marca a qué se dedica un proveedor. */
export function guardarRubrosDeProveedor(id, rubros) {
  return request({ url: `/empleado/proveedores/${id}/rubros`, method: 'put', data: { rubros } })
}
