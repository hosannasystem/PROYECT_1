// Ayudas del «Resumen de metrados».

/** Cuándo cierra una valorización que empieza ese día: a fin de mes (diaCorte null) o en el próximo día de corte. Si el mes es más corto, su último día. */
export function cierreDesde(desde, diaCorte) {
  if (!desde) return ''
  const [a, m, d] = desde.split('-').map(Number)
  const enMes = (anio, mes) => {
    const ultimo = new Date(Date.UTC(anio, mes, 0)).getUTCDate()
    return new Date(Date.UTC(anio, mes - 1, Math.min(diaCorte || ultimo, ultimo))).toISOString().slice(0, 10)
  }
  const este = enMes(a, m)
  return Number(este.slice(8)) >= d ? este : enMes(m === 12 ? a + 1 : a, m === 12 ? 1 : m + 1)
}

/** «Mes cerrado» o «Corte el día 20». */
export const textoCorte = (v) => (v.dia_corte ? `Corte el día ${v.dia_corte}` : 'Mes cerrado')

/** Cómo se dice cada estado y el color de su etiqueta. */
export const ESTADOS_VALORIZACION = { abierta: ['Abierta', 'primary'], observada: ['Observada', 'danger'], cerrada: ['Cerrada: falta conformidad', 'warning'], conforme: ['Conforme', 'success'] }

export const NOMBRE_ADELANTO = { directo: 'Adelanto directo', materiales: 'Adelanto de materiales' }
