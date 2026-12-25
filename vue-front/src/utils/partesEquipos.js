/** Partes diarios de equipos: textos según el tipo. */
export const GRUPO_TIEMPO = { maquinaria: 'MAQUINARIA', mano_obra: 'MANO DE OBRA' }
export const medida = (tipo) =>
  tipo === 'pesado'
    ? { titulo: 'Horómetro', inicial: 'HORÓMETRO INICIAL', final: 'HORÓMETRO FINAL', total: 'TOTAL HORAS', unidad: 'horas' }
    : { titulo: 'Kilometraje', inicial: 'KM INICIAL', final: 'KM FINAL', total: 'TOTAL KM', unidad: 'km' }
/** 65 → «1:05»; null → «». */
export const horas = (min) => (min ? `${Math.floor(min / 60)}:${String(min % 60).padStart(2, '0')}` : '')
/** Junta por grupo, sin cambiar el orden: [[grupo, [filas]]]. */
export function porGrupo(filas) {
  const m = new Map()
  for (const f of filas) m.set(f.grupo, [...(m.get(f.grupo) || []), f])
  return [...m]
}
