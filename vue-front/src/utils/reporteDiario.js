// Ayudas del «Reporte diario».
export const ESTADOS_REPORTE = {
  borrador: { texto: 'Borrador', tipo: 'info' },
  enviado: { texto: 'Por revisar', tipo: 'warning' },
  observado: { texto: 'Observado', tipo: 'danger' },
  aprobado: { texto: 'Aprobado', tipo: 'success' },
}

/** «2026-12-29» → «martes 29/12/2026». */
export function fechaConDia(f) {
  const [a, m, d] = f.split('-')
  return `${new Intl.DateTimeFormat('es-PE', { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${f}T00:00:00Z`))} ${d}/${m}/${a}`
}

const cuatro = (n) => Math.round(n * 10000) / 10000
/** Lo escrito como número, o null si está vacío; NaN si no es un metrado válido. */
export function metradoEscrito(v) {
  const t = String(v ?? '').trim()
  return t === '' ? null : /^\d{1,9}(\.\d{1,4})?$/.test(t) ? Number(t) : NaN
}
/** { acumulado, saldo, avance (%), pasa } de una partida con lo escrito hoy. */
export function avanceDe(p, escrito) {
  const acumulado = cuatro(Number(p.anterior) + (metradoEscrito(escrito) || 0))
  const base = Number(p.metrado)
  return { acumulado, saldo: cuatro(base - acumulado), avance: base ? (acumulado * 100) / base : 0, pasa: metradoEscrito(escrito) > 0 && acumulado > base }
}

/** Las horas que da el APU para ese metrado, con 2 decimales. */
export const horasApu = (recurso, metrado) => Math.round(Number(recurso.cantidad || 0) * (metradoEscrito(metrado) || 0) * 100 + 1e-7) / 100
/** Horas escritas: null si está vacío, NaN si no es válido. */
export function horasEscritas(v) {
  const t = String(v ?? '').trim()
  return t === '' ? null : /^\d{1,5}(\.\d{1,2})?$/.test(t) ? Number(t) : NaN
}

export const tresDecimales = (n) => Math.round(n * 1000) / 1000
/** Lo que da el APU de un insumo para ese metrado, con 4 decimales; null si el APU no lo dice (un detalle o algo agregado). */
export const insumoApu = (insumo, metrado) => (insumo.cantidad === null ? null : cuatro(Number(insumo.cantidad) * (metradoEscrito(metrado) || 0) + 1e-9))
/** Cantidad consumida escrita: null si está vacía, NaN si no es válida. */
export function insumoEscrito(v) {
  const t = String(v ?? '').trim()
  return t === '' ? null : /^\d{1,9}(\.\d{1,3})?$/.test(t) ? Number(t) : NaN
}

/** «29/12/2026 14:05», en hora de Perú. */
export const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).replace(',', '') : '')
