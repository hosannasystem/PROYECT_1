/** «13:10» → «1:10 p. m.» */
export function hora12(h) {
  if (!h) return ''
  const [hh, mm] = h.split(':').map(Number)
  return `${hh % 12 || 12}:${String(mm).padStart(2, '0')} ${hh < 12 ? 'a. m.' : 'p. m.'}`
}
/** Minutos entre dos horas; si la final es menor, pasó la medianoche. */
export function duracion(inicio, final) {
  if (!inicio || !final) return 0
  const min = (h) => Number(h.slice(0, 2)) * 60 + Number(h.slice(3, 5))
  return (min(final) - min(inicio) + 1440) % 1440
}
