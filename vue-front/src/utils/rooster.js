// Ayudas del rooster: colores de la leyenda (los elige RRHH) y fechas.
import { MESES, INICIAL_DIA } from '@/utils/tareo'

/** Texto oscuro o claro según el color de fondo, para que se lea la letra. */
export function tinta(hex) {
  const m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex || '')
  if (!m) return '#1f2937'
  const [r, g, b] = m.slice(1).map((x) => parseInt(x, 16))
  return r * 0.299 + g * 0.587 + b * 0.114 > 150 ? '#1f2937' : '#ffffff'
}

/** Estilo de una letra de la leyenda del rooster: { background, color }. */
export const estiloLetra = (l) => (l ? { background: l.color, color: tinta(l.color) } : null)

/** «2026-12-05» → «05/12/2026». */
export const fechaCorta = (f) => (f ? `${f.slice(8, 10)}/${f.slice(5, 7)}/${f.slice(0, 4)}` : '')

/** Los días del rooster con su número, inicial y si es domingo. */
export const diasDe = (fechas) => fechas.map((f) => {
  const s = new Date(Date.UTC(Number(f.slice(0, 4)), Number(f.slice(5, 7)) - 1, Number(f.slice(8, 10)))).getUTCDay()
  return { fecha: f, dia: Number(f.slice(8, 10)), inicial: INICIAL_DIA[s], domingo: s === 0 }
})

/** Meses que cubre el rooster, con cuántos días tiene cada uno: [{ mes: 'DICIEMBRE 2026', dias: 7 }]. */
export const mesesDe = (fechas) => {
  const r = []
  for (const f of fechas) {
    const mes = `${MESES[Number(f.slice(5, 7)) - 1]} ${f.slice(0, 4)}`
    if (r.length && r[r.length - 1].mes === mes) r[r.length - 1].dias++
    else r.push({ mes, dias: 1 })
  }
  return r
}

export const TIPO_ESTADO = { borrador: 'info', revision: 'warning', cerrado: 'success' }
