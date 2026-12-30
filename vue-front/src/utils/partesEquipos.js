/** Partes diarios de equipos: textos según el tipo. */
export const medida = (tipo) =>
  tipo === 'pesado'
    ? { titulo: 'Horómetro', inicial: 'HORÓMETRO INICIAL', final: 'HORÓMETRO FINAL', total: 'TOTAL HORAS', unidad: 'horas' }
    : { titulo: 'Kilometraje', inicial: 'KM INICIAL', final: 'KM FINAL', total: 'TOTAL KM', unidad: 'km' }
/** 65 → «1:05»; null → «». */
export const horas = (min) => (min ? `${Math.floor(min / 60)}:${String(min % 60).padStart(2, '0')}` : '')
/** Número con punto, o null. */
export const num = (v) => (/^\d+(\.\d+)?$/.test(String(v ?? '').trim()) ? Number(v) : null)
export const redondo = (n) => Math.round(n * 100) / 100
/** Horas de horómetro de los tramos [{ inicial, final }] ya llenos. */
export const encendido = (tramos = []) => redondo(tramos.reduce((s, t) => s + Math.max(0, num(t.inicial) === null || num(t.final) === null ? 0 : num(t.final) - num(t.inicial)), 0))
/** Filas del resumen de horas: h = { asignadas, encendido, apagado, productivas, diferencia }, total = horas del horómetro. */
export function filasHoras(h, total, pesado) {
  const v = (n) => (n === null || n === undefined ? '—' : `${n} h`)
  const muerto = { clave: 'apagado', texto: pesado ? 'Tiempo muerto con motor apagado' : 'Tiempo no productivo', nota: pesado ? 'aparte: no se resta del horómetro' : '', valor: v(h.apagado) }
  if (!pesado) return [{ clave: 'asignadas', texto: 'Horas asignadas', valor: v(h.asignadas) }, muerto]
  return [
    { clave: 'asignadas', texto: 'Horas asignadas', valor: v(h.asignadas) },
    { clave: 'horometro', texto: 'Horas de horómetro', valor: v(total) },
    { clave: 'encendido', texto: 'Tiempo muerto con motor encendido', valor: v(h.encendido) },
    { clave: 'productivas', texto: 'Horas productivas', nota: 'horómetro menos ese tiempo muerto', valor: v(h.productivas), fuerte: true },
    muerto,
    { clave: 'diferencia', texto: 'Diferencia con lo asignado', valor: h.diferencia > 0 ? `+${v(h.diferencia)}` : v(h.diferencia), color: h.diferencia < 0 ? 'text-red-600' : h.diferencia > 0 ? 'text-green-700 dark:text-green-400' : '' },
  ]
}
/** Junta por grupo, sin cambiar el orden: [[grupo, [filas]]]. */
export function porGrupo(filas) {
  const m = new Map()
  for (const f of filas) m.set(f.grupo, [...(m.get(f.grupo) || []), f])
  return [...m]
}
/** Color de la etiqueta de cada situación del parte. */
export const COLOR_SITUACION = { sin_terminar: 'warning', por_aceptar: 'warning', observado: 'danger', por_aprobar: 'primary', aprobado: 'success' }
