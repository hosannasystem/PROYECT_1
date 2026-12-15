import request from '@/utils/request'

// Catálogo de materiales de la empresa (hoja «1.1 Crear catálogo»).
// `actor`: 'staff' (gerente, solo ver) o 'empleado' (Logística edita;
// Administración solo ve). Guardar y eliminar: solo Logística.

/**
 * Una página de la lista. `filtros`: { buscar, grupo_material_id, estado,
 * page, por_pagina, listas }. Con `listas: 1` trae también unidades,
 * grupos y marcas ya usadas.
 * → { data: [...], meta: { pagina, por_pagina, total, ultima_pagina }, unidades?, grupos?, marcas? }
 */
export function listarMateriales(actor, filtros = {}) {
  return request({ url: `/${actor}/materiales`, method: 'get', params: filtros })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada (errores con claves `filas.N.campo`). Devuelve las filas guardadas.
 */
export function guardarLoteMateriales(filas) {
  return request({ url: '/empleado/materiales/lote', method: 'put', data: { filas } })
}

/** Borra un material que todavía no se ha usado. */
export function eliminarMaterial(id) {
  return request({ url: `/empleado/materiales/${id}`, method: 'delete' })
}

/** El catálogo en Excel (.xlsx), con los mismos filtros de la pantalla (sin páginas). */
export function descargarExcelMateriales(actor, filtros = {}) {
  return request({ url: `/${actor}/materiales/excel`, method: 'get', params: filtros, responseType: 'blob', timeout: 60000 })
}

// ---------- Subir desde Excel (hoja 1.2): solo Logística ----------

/** La plantilla vacía (.xlsx) con desplegables de unidad y grupo. */
export function descargarModeloMateriales() {
  return request({ url: '/empleado/materiales/modelo', method: 'get', responseType: 'blob', timeout: 60000 })
}

/**
 * Sube el archivo. Sin `guardar` solo lo revisa: devuelve cada fila con sus
 * errores ({ filas: [{ fila, codigo, ..., errores: { campo: msg } }], total,
 * con_errores, guardados }). Con `guardar` guarda todo (o nada, con 422).
 */
export function importarMateriales(archivo, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  return request({ url: '/empleado/materiales/importar', method: 'post', data: datos, timeout: 120000 })
}
