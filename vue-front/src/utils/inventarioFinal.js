// Ayudas para mostrar el inventario final.

/** Color de la etiqueta de cada estado. */
export const ESTADO_TIPO = { borrador: 'info', observado: 'danger', enviado: 'warning', revisado: 'primary', recibido: 'success', anulado: 'info' }

/** Nombre del archivo, como el que pone el backend. */
export const nombreArchivo = (inv, ext) =>
  `inventario-${inv.tipo === 'final' ? 'final' : 'transferencia'}-${String(inv.almacen?.codigo || '').toLowerCase()}-${inv.numero}.${ext}`

export const cantidadTexto = (c) => (c === null || c === undefined ? '' : String(Number(c)))
