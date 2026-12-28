// Horas reales de una obra (del tareo y de los partes de equipos), para presupuestos TYM y con APUs.

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre']
/** «2026-12» → «diciembre 2026». */
export const mesTexto = (m) => `${MESES[Number(m.slice(5)) - 1]} ${m.slice(0, 4)}`

/** Lo que falta o no se cuenta, para avisarlo. tipo: 'hh' | 'hm'. */
export function notasHoras(d, tipo) {
  if (tipo === 'hh') {
    return [
      d.es_adicional && 'El tareo es de toda la obra, no de cada adicional: las HH reales se ven en el presupuesto del proyecto principal.',
      d.tareos_abiertos.length && `El tareo de ${d.tareos_abiertos.map(mesTexto).join(', ')} todavía no está cerrado: sus horas pueden cambiar.`,
    ].filter(Boolean)
  }
  return [
    d.partes_sin_terminar && `${d.partes_sin_terminar === 1 ? 'No se cuenta 1 parte' : `No se cuentan ${d.partes_sin_terminar} partes`} que el operador todavía no terminó o no aceptó.`,
    d.livianos.length && `Estos equipos marcan km, no horas, y no se cuentan: ${d.livianos.join(', ')}. Si alguno se cobra por hora, debe estar como PESADO en el máster de equipos.`,
  ].filter(Boolean)
}
