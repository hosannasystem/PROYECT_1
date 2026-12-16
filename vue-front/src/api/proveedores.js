import request from '@/utils/request'

// Proveedores de la empresa (Bloque B de Logística).
// `actor`: 'staff' (gerente, solo ver) o 'empleado' (Logística cambia el
// estado; Administración solo ve). Los links: solo Logística.

/**
 * Una página de la relación, con sus cuentas bancarias.
 * `filtros`: { buscar, estado (pendiente|aprobado|inactivo|todos), page, por_pagina }.
 * → { data: [...], meta: { pagina, por_pagina, total, ultima_pagina, pendientes } }
 */
export function listarProveedores(actor, filtros = {}) {
  return request({ url: `/${actor}/proveedores`, method: 'get', params: filtros })
}

/** La relación en Excel (.xlsx): hojas «Proveedores» y «Cuentas bancarias». */
export function descargarExcelProveedores(actor, filtros = {}) {
  return request({ url: `/${actor}/proveedores/excel`, method: 'get', params: filtros, responseType: 'blob', timeout: 60000 })
}

/** Aprobar, pasar a inactivo o volver a pendiente (solo Logística). */
export function cambiarEstadoProveedor(id, estado) {
  return request({ url: `/empleado/proveedores/${id}/estado`, method: 'patch', data: { estado } })
}

// ---------- Links para que el proveedor se registre (solo Logística) ----------

/** → { data: [{ id, nombre, url, activo, proveedores_count, creado_por, created_at }] } */
export function listarEnlacesProveedor() {
  return request({ url: '/empleado/enlaces-proveedor', method: 'get' })
}

export function crearEnlaceProveedor(nombre) {
  return request({ url: '/empleado/enlaces-proveedor', method: 'post', data: { nombre: nombre || null } })
}

/** `datos`: { nombre?, activo? } */
export function actualizarEnlaceProveedor(id, datos) {
  return request({ url: `/empleado/enlaces-proveedor/${id}`, method: 'patch', data: datos })
}

export function eliminarEnlaceProveedor(id) {
  return request({ url: `/empleado/enlaces-proveedor/${id}`, method: 'delete' })
}
