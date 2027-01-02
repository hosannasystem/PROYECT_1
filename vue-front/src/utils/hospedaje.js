/** Estado del cuadro de habitaciones: [texto, color] */
export const ESTADO_CUADRO = { por_llenar: ['Por llenar', 'warning'], incompleto: ['Incompleto', 'warning'], completo: ['Completo', 'success'] }

/** Lo que falta en el cuadro, en palabras ('' si está completo). */
export function faltaEnCuadro(c) {
  return [
    c.faltan > 0 && (c.faltan === 1 ? 'falta 1 número de habitación' : `faltan ${c.faltan} números de habitación`),
    c.sin_habitacion > 0 && (c.sin_habitacion === 1 ? '1 persona sin habitación' : `${c.sin_habitacion} personas sin habitación`),
  ].filter(Boolean).join(' y ')
}
