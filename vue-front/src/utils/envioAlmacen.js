// Textos y colores del Bloque F (envío a almacén y conformidad).

/** Estado del envío (guía del logístico). */
export const ENVIO_TEXTO = { borrador: 'Por enviar', en_ruta: 'En ruta', anulado: 'Anulado' }
export const ENVIO_TIPO = { borrador: 'info', en_ruta: 'warning', anulado: 'danger' }

/** Estado de cada producto en el almacén. */
export const ITEM_TEXTO = {
  por_enviar: 'Por enviar',
  en_ruta: 'En ruta',
  conforme: 'Conforme',
  observado: 'Observado',
  reingreso_en_ruta: 'Reingreso en ruta',
  cerrado: 'Faltante cerrado',
  anulado: 'Anulado',
}
export const ITEM_TIPO = {
  por_enviar: 'info',
  en_ruta: 'warning',
  conforme: 'success',
  observado: 'danger',
  reingreso_en_ruta: 'warning',
  cerrado: 'info',
  anulado: 'info',
}

/** 2 → «2», 2.5 → «2.5» (hasta 3 decimales, sin ceros de sobra). */
export const cantidad = (n) => (n === null || n === undefined ? '' : String(Number(Number(n).toFixed(3))))

/** Fecha de Perú de hoy en «AAAA-MM-DD». */
export function hoyLima() {
  return new Date().toLocaleDateString('en-CA', { timeZone: 'America/Lima' })
}
