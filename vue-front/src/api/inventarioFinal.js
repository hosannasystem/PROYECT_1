import request from '@/utils/request'

// Inventario final (Almacén, paso 7). Empleados: '/empleado/inventario-final'
// (el responsable elabora; el residente revisa; el administrador corporativo
// y el nuevo almacenero reciben). Gerente ('staff'): ve, descarga y revisa
// solo si el proyecto no tiene residente. Cada inventario trae `acciones`.
const base = (actor) => (actor === 'staff' ? '/staff/inventario-final' : '/empleado/inventario-final')

/** Almacenes a mi cargo (con candidatos para la transferencia), tipos, estados y condiciones. */
export function opcionesInventarioFinal() {
  return request({ url: '/empleado/inventario-final/opciones', method: 'get' })
}

/** Inventarios que veo (el más nuevo primero); params: almacen_id, pendientes. */
export function listarInventariosFinales(actor, params = {}) {
  return request({ url: base(actor), method: 'get', params })
}

export function verInventarioFinal(actor, id) {
  return request({ url: `${base(actor)}/${id}`, method: 'get' })
}

/** Crea el inventario desde el stock: { almacen_id, tipo, motivo, nuevo_responsable_id }. */
export function crearInventarioFinal(datos) {
  return request({ url: '/empleado/inventario-final', method: 'post', data: datos })
}

/** Guarda estado y condición: items = [{ id, estado_material, condicion }]. */
export function guardarFilasInventarioFinal(id, items) {
  return request({ url: `/empleado/inventario-final/${id}/items`, method: 'put', data: { items } })
}

/** accion: 'actualizar-stock' | 'enviar' | 'anular' | 'revisar' | 'recibir'. */
export function accionInventarioFinal(actor, id, accion) {
  return request({ url: `${base(actor)}/${id}/${accion}`, method: 'post' })
}

export function devolverInventarioFinal(actor, id, observacion) {
  return request({ url: `${base(actor)}/${id}/devolver`, method: 'post', data: { observacion } })
}

export function excelInventarioFinal(actor, id) {
  return request({ url: `${base(actor)}/${id}/excel`, method: 'get', responseType: 'blob', timeout: 60000 })
}

export function pdfInventarioFinal(actor, id) {
  return request({ url: `${base(actor)}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}
