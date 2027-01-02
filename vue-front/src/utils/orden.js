// Ayudas para las órdenes de compra y servicio.

/** Las valorizaciones de las que sale una orden: cómo se llaman y qué viene fijo. */
export const VALORIZACION_DE = {
  equipos: ['equipos', 'Las horas, la tarifa y los descuentos'],
  alimentacion: ['alimentación', 'Los platos y los precios'],
  hospedaje: ['hospedaje', 'Las noches y los precios'],
}

export const ESTADO_TIPO = {
  borrador: 'info',
  por_aprobar: 'warning',
  rechazada: 'danger',
  aprobada: 'success',
  enviada: 'primary',
  anulada: 'info',
}

export const ESTADO_TEXTO = {
  borrador: 'Borrador',
  por_aprobar: 'Por aprobar',
  rechazada: 'Rechazada',
  aprobada: 'Aprobada',
  enviada: 'Enviada',
  anulada: 'Anulada',
}

/** Estado de aprobación de cada uno en la lista. */
export const APROBACION_TEXTO = { pendiente: 'PENDIENTE', aprobado: 'APROBADO', rechazado: 'RECHAZADO' }
export const APROBACION_TIPO = { pendiente: 'warning', aprobado: 'success', rechazado: 'danger' }

/** 1234.5 → «1,234.50». */
export const dinero = (n, dec = 2) =>
  Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec })

/** Precio unitario: hasta 4 decimales, mínimo 2. */
export const precio = (n) =>
  Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 4 })

/** Totales como el servidor (con IGV incluido: total = suma; sin IGV: suma + 18 %). */
export function calcularTotales(lineas, incluyeIgv) {
  const r2 = (x) => Math.round((x + Number.EPSILON) * 100) / 100
  const totales = lineas.map(([c, p]) => r2(Number(c || 0) * Number(p || 0)))
  const suma = r2(totales.reduce((a, b) => a + b, 0))
  let subtotal, total
  if (incluyeIgv) {
    total = suma
    subtotal = r2(total / 1.18)
  } else {
    subtotal = suma
    total = r2(subtotal + r2(subtotal * 0.18))
  }
  return { lineas: totales, subtotal, igv: r2(total - subtotal), total }
}

/** ¿El precio de un producto recibido ya no es el que se acordó al mandar la guía? (misma moneda e IGV) */
export function cambioAcordado(item, monedaId, incluyeIgv) {
  const a = item.acordado
  return !!a && a.moneda_id === monedaId && a.incluye_igv === incluyeIgv && Number(item.precio) !== Number(a.precio)
}
