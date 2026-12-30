// Ayudas del «Reporte diario».
export const ESTADOS_REPORTE = {
  borrador: { texto: 'Borrador', tipo: 'info' },
  enviado: { texto: 'Por revisar', tipo: 'warning' },
  observado: { texto: 'Observado', tipo: 'danger' },
  aprobado: { texto: 'Aprobado', tipo: 'success' },
}

/** «2026-12-29» → «martes 29/12/2026». */
export function fechaConDia(f) {
  const [a, m, d] = f.split('-')
  return `${new Intl.DateTimeFormat('es-PE', { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${f}T00:00:00Z`))} ${d}/${m}/${a}`
}

const cuatro = (n) => Math.round(n * 10000) / 10000
/** Lo escrito como número, o null si está vacío; NaN si no es un metrado válido. */
export function metradoEscrito(v) {
  const t = String(v ?? '').trim()
  return t === '' ? null : /^\d{1,9}(\.\d{1,4})?$/.test(t) ? Number(t) : NaN
}
/** { acumulado, saldo, avance (%), pasa } de una partida con lo escrito hoy; al regularizar, «pasa» cuenta lo de días posteriores, y «sobra» dice por cuánto. */
export function avanceDe(p, escrito) {
  const acumulado = cuatro(Number(p.anterior) + (metradoEscrito(escrito) || 0))
  const base = Number(p.metrado)
  const sobra = cuatro(acumulado + Number(p.posterior || 0) - base)
  return { acumulado, saldo: cuatro(base - acumulado), avance: base ? (acumulado * 100) / base : 0, sobra, pasa: metradoEscrito(escrito) > 0 && sobra > 0 }
}

/** Cómo llega la partida a este día, por lo reportado en días anteriores (no cambia al escribir). */
export function estadoPartida(p) {
  const [antes, base] = [Number(p.anterior), Number(p.metrado)]
  if (!(antes > 0)) return { texto: 'Sin iniciar', tipo: 'info' }
  return antes >= base ? { texto: 'Terminada', tipo: 'success' } : { texto: 'En avance', tipo: 'primary' }
}
/** «29/12, 28/12, 27/12 y 2 días más» */
export function fechasAntes(p) {
  const f = (p.dias_antes || []).map((x) => x.fecha.slice(5).split('-').reverse().join('/'))
  return f.slice(0, 3).join(', ') + (f.length > 3 ? ` y ${f.length - 3} ${f.length === 4 ? 'día' : 'días'} más` : '')
}

/** Las horas que da el APU para ese metrado, con 2 decimales. */
export const horasApu = (recurso, metrado) => Math.round(Number(recurso.cantidad || 0) * (metradoEscrito(metrado) || 0) * 100 + 1e-7) / 100
/** Horas escritas: null si está vacío, NaN si no es válido. */
export function horasEscritas(v) {
  const t = String(v ?? '').trim()
  return t === '' ? null : /^\d{1,5}(\.\d{1,2})?$/.test(t) ? Number(t) : NaN
}

const mismoNombre = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/\s+/g, ' ').trim()
/** Los partes diarios del equipo con ese nombre. */
export const partesDe = (partes, equipo) => (partes || []).filter((x) => mismoNombre(x.equipo) === mismoNombre(equipo))
/** Los de equipos que no están en la lista. */
export const partesSinFila = (partes, equipos) => (partes || []).filter((x) => !equipos.some((e) => mismoNombre(e) === mismoNombre(x.equipo)))

/** Cuántas personas trabajaron: null si está vacío (o 0), NaN si no es un entero. */
export function cuadrillaEscrita(v) {
  const t = String(v ?? '').trim()
  return t === '' || t === '0' ? null : /^[1-9]\d{0,2}$/.test(t) ? Number(t) : NaN
}
/** Las personas de más que en la cuadrilla del APU; 0 si no hay o no se sabe. */
export const refuerzoDe = (real, apu) => (real > 0 && apu !== null && apu !== undefined ? Math.max(0, real - Math.ceil(Number(apu))) : 0)

/** Horas de una persona en una partida: null si está vacío, NaN si no es válido (más de 0 y hasta 24). */
export function horasPersona(v) {
  const n = horasEscritas(v)
  return n === null || (n > 0 && n <= 24) ? n : NaN
}
const dosDecimales = (n) => Math.round(n * 100) / 100
/** La suma de las horas de los nombres de un cargo, como se escribe; vacía si no hay. */
export function sumaHoras(gente) {
  const horas = gente.map((g) => horasPersona(g.horas)).filter((h) => h > 0)
  return horas.length ? String(dosDecimales(horas.reduce((s, h) => s + h, 0))) : ''
}
/**
 * Cómo se reparte el día de cada trabajador. puestos: [{ trabajador_id, horas, item, cargo }] de todas las partidas.
 * Por id: { puestos, total (con lo de otras obras), quedan: horas de su tareo sin repartir (negativo si se pasa; null sin tareo o si no asistió) }.
 */
export function repartoPersonal(lista, puestos) {
  return Object.fromEntries(lista.map((t) => {
    const suyos = puestos.filter((x) => x.trabajador_id === t.id)
    const total = dosDecimales(suyos.reduce((s, x) => s + (horasPersona(x.horas) || 0), Number(t.otras_horas)))
    return [t.id, { puestos: suyos, total, quedan: t.tareo?.asistio ? dosDecimales(Number(t.tareo.horas) - total) : null }]
  }))
}
/** Lo que hay que avisar de cada trabajador según su tareo de ese día. reparto: el de repartoPersonal. */
export function avisosPersonal(lista, reparto) {
  const avisos = {}
  for (const t of lista) {
    const { puestos, total } = reparto[t.id]
    if (!puestos.length) continue
    if (t.tareo && !t.tareo.asistio) avisos[t.id] = `En el tareo de este día figura «${t.tareo.letra}».`
    else if (total > (t.tareo ? Number(t.tareo.horas) : 24)) avisos[t.id] = `Suma ${total} horas en el día${t.tareo ? ` y su tareo tiene ${Number(t.tareo.horas)}` : ''}.`
  }
  return avisos
}

export const tresDecimales = (n) => Math.round(n * 1000) / 1000
/** Cantidad consumida escrita: null si está vacía, NaN si no es válida. */
export function insumoEscrito(v) {
  const t = String(v ?? '').trim()
  return t === '' ? null : /^\d{1,9}(\.\d{1,3})?$/.test(t) ? Number(t) : NaN
}

/** Solo se consume lo que el almacén entregó con vales para esa partida. */
export const conVale = (insumo) => Number(insumo?.entregado) > 0
/** Lo consumido hoy hace pasar el total de lo entregado. */
export const consumeDeMas = (insumo, escrito) => insumoEscrito(escrito) > 0 && tresDecimales(Number(insumo.otros_dias) + insumoEscrito(escrito)) > Number(insumo.entregado)

/** «29/12/2026 14:05», en hora de Perú. */
export const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).replace(',', '') : '')
