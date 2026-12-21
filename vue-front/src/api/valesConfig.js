import request from '@/utils/request'

// Configuración de los vales de almacén.
// «Flujo de vales»: quien = 'empleado' (administrador corporativo: cambia) | 'staff' (gerente: solo ve).

/** { puede_editar, tipos, areas: [{ id, nombre, tipo }], proyectos: [{ id, codigo, nombre, es_adicional, padre_codigo, flujos: { salida: {...}, entrada: {...} } }] } */
export function listarFlujosVale(quien) {
  return request({ url: quien === 'staff' ? '/staff/flujo-vales' : '/empleado/flujo-vales', method: 'get' })
}

/** area_id null = sin autorización (el área solicita y el almacenero despacha). */
export function guardarFlujoVale(proyectoId, tipo, areaId) {
  return request({ url: `/empleado/flujo-vales/${proyectoId}`, method: 'put', data: { tipo, area_id: areaId } })
}

/** «Formato de vales» del gerente: { data: [{ tipo, texto, version, fecha_aprobacion }] } */
export function verFormatosVale() {
  return request({ url: '/staff/formato-vales', method: 'get' })
}

/** formatos: [{ tipo, version, fecha_aprobacion }] */
export function guardarFormatosVale(formatos) {
  return request({ url: '/staff/formato-vales', method: 'put', data: { formatos } })
}
