import request from '@/utils/request'

// «Kardex de EPP»: lo llena el responsable del almacén de la obra.
const BASE = '/empleado/kardex-epp'
const persona = (dni) => `${BASE}/personas/${encodeURIComponent(dni)}`

/** { proyectos: [{ id, codigo, nombre, sin_dni }], hoy, max_entregas, max_items, condicion } */
export function opcionesKardex() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

/** por: 'nombre' | 'dni'. { data: [{ dni, codigo, nombre_completo, cargo, tipo, activo, folios }], total } */
export function personasKardex(proyectoId, por, buscar) {
  return request({ url: `${BASE}/personas`, method: 'get', params: { proyecto_id: proyectoId, por, buscar } })
}

/** { persona, folios: [{ id, numero, version, items: [{ id, descripcion, entregas }] }], historial, sugerencias } */
export function verKardex(proyectoId, dni) {
  return request({ url: persona(dni), method: 'get', params: { proyecto_id: proyectoId } })
}

/** Guarda el folio completo (lo que no va, se borra). folio: { id?, numero, version?, items }. Devuelve el kardex + folio_id. */
export function guardarFolio(proyectoId, dni, { id, ...datos }) {
  return request({ url: `${persona(dni)}/folios${id ? `/${id}` : ''}`, method: id ? 'put' : 'post', data: { proyecto_id: proyectoId, ...datos } })
}

/** Solo si no tiene entregas. */
export function borrarFolio(proyectoId, dni, id) {
  return request({ url: `${persona(dni)}/folios/${id}`, method: 'delete', params: { proyecto_id: proyectoId } })
}
