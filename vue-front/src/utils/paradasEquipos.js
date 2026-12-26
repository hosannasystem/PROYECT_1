/** Hoja de parada de equipo. */
export const MOTIVOS = [['mecanica', 'MECÁNICA'], ['seguridad', 'SEGURIDAD'], ['combustible', 'COMBUSTIBLE'], ['otro', 'OTRO']]
/** 1505 → { dias: 1, horas: 1, minutos: 5 } */
export const partesDe = (min) => ({ dias: Math.floor(min / 1440), horas: Math.floor((min % 1440) / 60), minutos: min % 60 })
/** 1505 → «1 día 1 h 5 min»; null → «Sigue parado» */
export function duracion(min) {
  if (min === null || min === undefined) return 'Sigue parado'
  const { dias, horas, minutos } = partesDe(min)
  return [dias && (dias === 1 ? '1 día' : `${dias} días`), horas && `${horas} h`, minutos && `${minutos} min`].filter(Boolean).join(' ')
}
/** «2026-12-25 06:03» (servidor) ↔ «2026-12-25T06:03» (casilla) */
export const paraCasilla = (v) => (v ? v.replace(' ', 'T') : '')
/** Minutos entre dos casillas; null si falta una o están al revés. */
export function minutosEntre(inicio, fin) {
  const m = (Date.parse(`${fin}:00Z`) - Date.parse(`${inicio}:00Z`)) / 60000
  return m > 0 ? m : null
}
