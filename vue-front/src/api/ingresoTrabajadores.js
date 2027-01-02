import request from '@/utils/request'

// «Ingreso de trabajadores»: links de registro por proyecto y aprobación de los registros.
const base = (quien) => (quien === 'staff' ? '/staff/ingreso-trabajadores' : '/empleado/ingreso-trabajadores')
const E = '/empleado/ingreso-trabajadores'

/** → { enlaces, cuentas, pendientes, faltan, puede_editar } */
export function listarIngreso(quien, proyectoId) {
  return request({ url: base(quien), method: 'get', params: { proyecto_id: proyectoId } })
}

/** regimen: 'regimen_comun' | 'construccion_civil' (obligatorio: los que entren por el link quedan con ese régimen). */
export function crearEnlaceTrabajador(proyectoId, nombre, regimen) {
  return request({ url: `${E}/enlaces`, method: 'post', data: { proyecto_id: proyectoId, nombre, regimen } })
}

/** datos: { nombre?, activo? } */
export function actualizarEnlaceTrabajador(id, datos) {
  return request({ url: `${E}/enlaces/${id}`, method: 'patch', data: datos })
}

/** El link de un trabajador de la lista (lleva su nombre; el régimen solo se usa si él no tiene uno). */
export function crearLinkDeTrabajador(proyectoId, trabajadorId, regimen) {
  return request({ url: `${E}/enlaces`, method: 'post', data: { proyecto_id: proyectoId, trabajador_id: trabajadorId, regimen } })
}

export function eliminarEnlaceTrabajador(id) {
  return request({ url: `${E}/enlaces/${id}`, method: 'delete' })
}

export function aprobarCuentaTrabajador(id, cargo) {
  return request({ url: `${E}/cuentas/${id}/aprobar`, method: 'post', data: { cargo } })
}

export function rechazarCuentaTrabajador(id, motivo) {
  return request({ url: `${E}/cuentas/${id}/rechazar`, method: 'post', data: { motivo } })
}

export function activarCuentaTrabajador(id, activo) {
  return request({ url: `${E}/cuentas/${id}/activo`, method: 'patch', data: { activo } })
}

/** Clave temporal para el trabajador que olvidó la suya → { data: { cuenta, numero_documento, nombre, password_temporal } } */
export function darClaveTrabajador(id) {
  return request({ url: `${E}/cuentas/${id}/clave`, method: 'post' })
}
