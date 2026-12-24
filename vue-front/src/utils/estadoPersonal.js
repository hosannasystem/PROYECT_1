// Textos de «Estado de personal».

/** 20 → «20 minutos»; 365 → «6 h 5 min» */
export function tiempo(minutos) {
  const m = Number(minutos || 0)
  if (m < 60) return m === 1 ? '1 minuto' : `${m} minutos`
  return `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60} min` : ''}`
}

export const diasTexto = (n) => (n === 1 ? '1 día' : `${n} días`)

/** «2026-12-24 10:30» → «24/12/2026» y «10:30 a. m.» */
export const soloFecha = (v) => (v ? v.slice(0, 10).split('-').reverse().join('/') : '')
export function soloHora(v) {
  if (!v) return ''
  const h = Number(v.slice(11, 13))
  return `${h % 12 || 12}:${v.slice(14, 16)} ${h < 12 ? 'a. m.' : 'p. m.'}`
}
export const fechaHora = (v) => (v ? `${soloFecha(v)} ${soloHora(v)}` : '')
