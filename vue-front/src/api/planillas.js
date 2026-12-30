import request from '@/utils/request'

// «Planilla quincenal» de construcción civil. quien: 'empleado' (el administrador corporativo la sube, Recursos Humanos la ve) | 'staff' (gerente: solo ve).

/** { proyectos: [{ id, codigo, nombre }] } */
export function opcionesPlanilla(quien) {
  return request({ url: `/${quien}/planillas/opciones`, method: 'get' })
}

/**
 * { proyecto, planillas: [{ id, desde, hasta, nomina, total, archivo, subido_nombre, subido_en }] por fecha,
 *   personas: [{ dni, nombre, ingreso, registrado: está en «Trabajadores de obra», pagos: [{ planilla_id, categoria, monto }] }], puede_subir }
 */
export function verPlanillas(quien, proyectoId) {
  return request({ url: `/${quien}/planillas/${proyectoId}`, method: 'get' })
}

/** Revisa el Excel (guardar = false): { desde, hasta, filas: [{ fila, dni, nombre, ingreso, categoria, monto, registrado, errores, avisos }], total, total_excel, errores, avisos, reemplaza, con_errores }; o lo guarda y devuelve lo de verPlanillas. */
export function importarPlanilla(proyectoId, archivo, guardar = false) {
  const datos = new FormData()
  datos.append('archivo', archivo)
  if (guardar) datos.append('guardar', '1')
  return request({ url: `/empleado/planillas/${proyectoId}/importar`, method: 'post', data: datos, timeout: 120000 })
}

export function quitarPlanilla(proyectoId, id) {
  return request({ url: `/empleado/planillas/${proyectoId}/${id}`, method: 'delete' })
}
