// Ayudas del tareo: colores de las casillas y fechas.

/**
 * Color de cada letra de la leyenda (del modelo del usuario): asistido
 * celeste, inducción amarillo, falta rojo, día libre blanco, liquidado
 * marrón. Las demás tienen un color propio; una letra nueva sin color sale gris.
 */
const COLORES = {
  A: ['#9fd8f7', '#0b1f5c'],
  I: ['#fde047', '#3f3f00'],
  F: ['#ef4444', '#ffffff'],
  DL: ['#ffffff', '#111827'],
  L: ['#a0522d', '#ffffff'],
  DM: ['#c7d2fe', '#1e1b4b'],
  P: ['#f0abfc', '#4a044e'],
  AU: ['#d1d5db', '#111827'],
  S: ['#bbf7d0', '#14532d'],
}

export function colorDe(abreviatura) {
  const [fondo, texto] = COLORES[abreviatura] || ['#e5e7eb', '#111827']
  return { background: fondo, color: texto }
}

export const MESES = ['ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SETIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE']
export const INICIAL_DIA = ['D', 'L', 'M', 'M', 'J', 'V', 'S'] // getDay(): 0 = domingo

/** «2026-12-05» del año, mes y día. */
export const fechaDe = (anio, mes, dia) => `${anio}-${String(mes).padStart(2, '0')}-${String(dia).padStart(2, '0')}`

/** Día de la semana (0 = domingo) sin que la zona horaria lo corra. */
export const diaSemana = (anio, mes, dia) => new Date(Date.UTC(anio, mes - 1, dia)).getUTCDay()

/** 8 → «8», 6.33 → «6.33», 9.5 → «9.5». */
export const horasTexto = (h) => (h === null || h === undefined || h === '' ? '' : String(Number(Number(h).toFixed(2))))

const minutos = (h) => (h ? Number(h.slice(0, 2)) * 60 + Number(h.slice(3, 5)) : null)

/**
 * Horas entre la entrada y la salida (igual que el servidor): si la salida
 * es menor, pasa la medianoche; se descuentan el refrigerio y el almuerzo
 * del turno que caen dentro.
 */
export function horasEntre(entrada, salida, turno = null) {
  const e = minutos(entrada)
  let s = minutos(salida)
  if (e === null || s === null) return null
  if (s <= e) s += 24 * 60
  let total = s - e
  if (turno) {
    for (const [ini, fin] of [['refrigerio_inicio', 'refrigerio_fin'], ['almuerzo_inicio', 'almuerzo_fin']]) {
      const a = minutos(turno[ini])
      let b = minutos(turno[fin])
      if (a === null || b === null) continue
      if (b <= a) b += 24 * 60
      for (const c of [0, 24 * 60]) {
        const cruce = Math.min(s, b + c) - Math.max(e, a + c)
        if (cruce > 0) total -= cruce
      }
    }
  }
  return Math.round((Math.max(0, total) / 60) * 100) / 100
}
