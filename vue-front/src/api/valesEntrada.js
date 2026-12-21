import request from '@/utils/request'

// «Vales de entrada» del área: devuelve al almacén lo que salió con un vale retornable.
const BASE = '/empleado/vales-entrada'

/** { lugares: [{ empleado_id, area, proyecto, digitador, salidas: [{ id, numero, almacen, estado_texto, fecha_devolucion }] }], estados } */
export function opcionesEntrada() {
  return request({ url: `${BASE}/opciones`, method: 'get' })
}

/** { salida, filas: [{ vale_salida_responsable_id, item, descripcion, trabajador_codigo, entregado, devuelto, en_tramite, por_devolver, … }] } */
export function pendientesEntrada(empleadoId, valeSalidaId, valeId) {
  return request({ url: `${BASE}/pendientes`, method: 'get', params: { empleado_id: empleadoId, vale_salida_id: valeSalidaId, vale_id: valeId || undefined } })
}

export function listarEntradas(params) {
  return request({ url: BASE, method: 'get', params })
}

export function verEntrada(id) {
  return request({ url: `${BASE}/${id}`, method: 'get' })
}

/** datos: { empleado_id, vale_salida_id, observaciones, items: [{ vale_salida_responsable_id, cantidad, comentario }], solicitar } */
export function crearEntrada(datos) {
  return request({ url: BASE, method: 'post', data: datos })
}

export function guardarEntrada(id, datos) {
  return request({ url: `${BASE}/${id}`, method: 'put', data: datos })
}

export function borrarEntrada(id) {
  return request({ url: `${BASE}/${id}`, method: 'delete' })
}

export function anularEntrada(id, motivo) {
  return request({ url: `${BASE}/${id}/anular`, method: 'post', data: { motivo } })
}

export function pdfEntrada(id) {
  return request({ url: `${BASE}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}

// «Autorizar vales» → pestaña «Vales de entrada».
const AUT = '/empleado/autorizar-vales/entradas'

export function bandejaAutorizarEntradas(vista) {
  return request({ url: AUT, method: 'get', params: { vista } })
}

export function verEntradaParaAutorizar(id) {
  return request({ url: `${AUT}/${id}`, method: 'get' })
}

export function autorizarEntrada(id) {
  return request({ url: `${AUT}/${id}/autorizar`, method: 'post' })
}

export function rechazarEntrada(id, motivo) {
  return request({ url: `${AUT}/${id}/rechazar`, method: 'post', data: { motivo } })
}

// «Vales de entrada por recibir»: el almacenero de obra.
const REC = '/empleado/vales-recepcion'

export function opcionesRecepcion() {
  return request({ url: `${REC}/opciones`, method: 'get' })
}

/** params: { almacen_id, vista: 'pendientes' | 'todos', buscar } → { data, pendientes } */
export function listarRecepcion(params) {
  return request({ url: REC, method: 'get', params })
}

export function verRecepcion(id) {
  return request({ url: `${REC}/${id}`, method: 'get' })
}

/** datos: { items: [{ vale_entrada_item_id, cantidad_recibida, estado_material, condicion, ubicacion, comentario }], observaciones } */
export function recibirEntrada(id, datos) {
  return request({ url: `${REC}/${id}/recibir`, method: 'post', data: datos })
}

export function rechazarRecepcion(id, motivo) {
  return request({ url: `${REC}/${id}/rechazar`, method: 'post', data: { motivo } })
}

/** { motivo, cantidad, filas: [{ material_id, descripcion, unidad_medida_id, area_id, ubicacion, codigo_inventario, stock, libre, … }] } */
export function filasReponer(id, itemId) {
  return request({ url: `${REC}/${id}/items/${itemId}/reponer`, method: 'get' })
}

export function reponer(id, itemId, fila) {
  return request({ url: `${REC}/${id}/items/${itemId}/reponer`, method: 'post', data: fila })
}

export function pdfRecepcion(id) {
  return request({ url: `${REC}/${id}/pdf`, method: 'get', responseType: 'blob', timeout: 60000 })
}
