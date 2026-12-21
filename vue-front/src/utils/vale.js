// Ayudas de los vales de salida.

/** Clave de una fila del stock (el material del catálogo se reconoce por su id; el escrito a mano, por su descripción). */
export function claveFila(f) {
  return JSON.stringify([
    f.material_id ? `m${f.material_id}` : `d${(f.descripcion || '').trim()}`,
    Number(f.unidad_medida_id),
    f.area_id ? Number(f.area_id) : null,
    f.ubicacion || null,
    f.codigo_inventario || null,
  ])
}

export const ESTADO_TIPO = {
  borrador: 'info',
  por_autorizar: 'warning',
  por_despachar: 'primary',
  parcial: 'warning',
  atendido: 'success',
  cerrado: 'success',
  rechazado: 'danger',
  anulado: 'info',
}

/** «12.5» → «12.5»; «3.000» → «3». */
export const cantidadTexto = (n) => (n === null || n === undefined || n === '' ? '' : String(Number(n)))

export function etiquetaPartida(p) {
  return `${p.centro_costo ? p.centro_costo + ' · ' : ''}${p.item} ${p.descripcion}`
}

// Vales de entrada (devoluciones).
export const ESTADO_ENTRADA_TIPO = {
  borrador: 'info',
  por_autorizar: 'warning',
  por_recibir: 'primary',
  recibido: 'success',
  rechazado: 'danger',
  anulado: 'info',
}

/** Etiqueta de la condición con que volvió: lo que no está operativo, en rojo. */
export const CONDICION_TIPO = { operativo: 'success', inoperativo: 'danger', malogrado: 'danger' }
