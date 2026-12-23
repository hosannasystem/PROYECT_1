import request from '@/utils/request'

// «Kardex de EPP»: lo llena el responsable del almacén de la obra.
// quien: 'almacen' (llena) | 'empleado' | 'staff' (gerente): solo ven.
const base = (quien) => (quien === 'almacen' ? '/empleado/kardex-epp' : `/${quien}/ver-kardex-epp`)
const persona = (dni, quien = 'almacen') => `${base(quien)}/personas/${encodeURIComponent(dni)}`

/** { proyectos: [{ id, codigo, nombre, sin_dni }], hoy, max_entregas, max_items, condicion } */
export function opcionesKardex(quien) {
  return request({ url: `${base(quien)}/opciones`, method: 'get' })
}

/** por: 'nombre' | 'dni'. { data: [{ dni, codigo, nombre_completo, cargo, tipo, activo, folios }], total } */
export function personasKardex(quien, proyectoId, por, buscar) {
  return request({ url: `${base(quien)}/personas`, method: 'get', params: { proyecto_id: proyectoId, por, buscar } })
}

/** { persona, folios: [{ id, numero, version, items: [{ id, descripcion, entregas }] }], historial, sugerencias } */
export function verKardex(quien, proyectoId, dni) {
  return request({ url: persona(dni, quien), method: 'get', params: { proyecto_id: proyectoId } })
}

/** PDF para imprimir: un folio (folioId) o todos (null). */
export function pdfKardex(quien, proyectoId, dni, folioId = null) {
  return request({ url: `${persona(dni, quien)}/pdf`, method: 'get', params: { proyecto_id: proyectoId, ...(folioId ? { folio: folioId } : {}) }, responseType: 'blob', timeout: 60000 })
}

/** Guarda el folio completo (lo que no va, se borra). folio: { id?, numero, version?, items }. Devuelve el kardex + folio_id. */
export function guardarFolio(proyectoId, dni, { id, ...datos }) {
  return request({ url: `${persona(dni)}/folios${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data: { proyecto_id: proyectoId, ...datos } })
}

/** Solo si no tiene entregas. */
export function borrarFolio(proyectoId, dni, id) {
  return request({ url: `${persona(dni)}/folios/${id}`, method: 'delete', params: { proyecto_id: proyectoId } })
}
