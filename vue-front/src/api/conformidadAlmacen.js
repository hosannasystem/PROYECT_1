import request from '@/utils/request'

// «Conformidad de almacén» de solo lectura (Bloque F). `actor`: 'staff'
// (gerente) o 'empleado' (área con el módulo Administración).

/** params: { ver: 'todos'|'observados'|'en_ruta'|'conformes', buscar, almacen_id, page, por_pagina } */
export function listarConformidadAlmacen(actor, params) {
  return request({ url: `/${actor}/conformidad-almacen`, method: 'get', params })
}
