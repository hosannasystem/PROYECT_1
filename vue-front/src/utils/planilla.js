// Ayudas de la «Planilla quincenal».
import { mesTexto } from './horasObra'

const ORDEN = ['OPERARIO', 'OFICIAL', 'PEON']
export const textoCategoria = (c) => (c === 'PEON' ? 'PEÓN' : c)
/** Operario, oficial, peón y después las demás. */
export const porCategoria = (a, b) => (ORDEN.indexOf(a) + 1 || 9) - (ORDEN.indexOf(b) + 1 || 9) || a.localeCompare(b)

/** «2026-12-16» → 2. */
export const numeroQuincena = (desde) => (desde.endsWith('-01') ? 1 : 2)
/** «1.ª quincena de diciembre 2026». */
export const nombreQuincena = (desde) => `${numeroQuincena(desde)}.ª quincena de ${mesTexto(desde.slice(0, 7))}`
