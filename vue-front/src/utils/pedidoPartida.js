// Pedir por partida: cuánto queda y cuánto se pasa. El servidor lo vuelve a calcular al enviar (PedidoPorPartida).

/** Hacia arriba a 3 decimales, que es como se piden las cantidades. */
const arriba3 = (n) => Math.ceil(Number((n * 1000).toFixed(4))) / 1000

/** Lo que queda de esa fila, en su unidad de compra. `enFormulario`: lo que ya está en filas sin enviar. */
export function quedaPorPedir(insumo, fila, enFormulario = 0) {
  const deLaFila = Number(fila.cantidad) - Number(fila.pedido) - enFormulario / Number(fila.equivale)
  return Math.max(0, arriba3(deLaFila))
}

/*
 * Un mismo material para varias partidas va en un solo ítem: la fila lleva
 * `partes` (cuánto necesita cada partida) y `cantidad` es el total.
 */
const milesimas = (v) => Math.round((Number(String(v ?? '').replace(',', '.')) || 0) * 1000)
const CARGA = ['presupuesto_partida_id', 'insumo_clave', 'compra_clave', 'recurso_clave', '_partida', '_insumo', 'cantidad', 'centro_costo']
const solo = (de) => Object.fromEntries(CARGA.map((c) => [c, de[c] ?? null]))
const mismaCarga = (a, b) => a.presupuesto_partida_id === b.presupuesto_partida_id && a.insumo_clave === b.insumo_clave && a.compra_clave === b.compra_clave && a.recurso_clave === b.recurso_clave

/** Las partidas de una fila: sus partes o, si es para una sola, ella misma. */
export const partesDe = (f) => (f.partes?.length ? f.partes : f.presupuesto_partida_id ? [f] : [])
export const sumaPartes = (partes) => partes.reduce((s, p) => s + milesimas(p.cantidad), 0) / 1000

/** El total a pedir: lo que suman sus partidas, redondeado a la unidad siguiente si se eligió. */
export function totalizar(f) {
  if (!f.partes?.length) return
  const suma = sumaPartes(f.partes)
  if (Number.isInteger(suma)) f.redondeado = false
  f.cantidad = suma ? String(f.redondeado ? Math.ceil(suma) : suma) : ''
}
/** Deja la fila con esas partidas: con una sola vuelve a ser un ítem común. */
export function ponerPartes(f, partes) {
  if (partes.length > 1) Object.assign(f, { partes, presupuesto_partida_id: null, insumo_clave: null, compra_clave: null, recurso_clave: null, _partida: null, _insumo: null, centro_costo: '' })
  else Object.assign(f, solo(partes[0]), { partes: [], redondeado: false, centro_costo: partes[0].centro_costo || '' })
  totalizar(f)
}
/** Suma a la fila lo que otra pide: si es la misma partida e insumo, en su misma línea. */
export function sumarPartes(f, otras) {
  const partes = partesDe(f).map(solo)
  for (const o of otras.map(solo)) {
    const igual = partes.find((p) => mismaCarga(p, o))
    if (igual) igual.cantidad = String((milesimas(igual.cantidad) + milesimas(o.cantidad)) / 1000)
    else partes.push(o)
  }
  ponerPartes(f, partes)
}
const texto = (t) => String(t || '').trim().replace(/\s+/g, ' ').toUpperCase()
/** Qué material y unidad pide la fila, o null si no se puede juntar (sin partida, TYM o sin material). */
export function claveMaterial(f) {
  const partes = partesDe(f)
  const material = f.modo === 'catalogo' ? f.material_id && `#${f.material_id}` : texto(f.descripcion)
  if (!partes.length || !material || partes.some((p) => p._partida?.tym)) return null
  const insumo = partes.find((p) => p._insumo)?._insumo
  return `${material}|${f.modo === 'catalogo' ? '' : ((insumo ? insumo.unidad_medida_id : f.unidad_medida_id) ?? texto(insumo?.compra_unidad))}`
}
const compatibles = (a, b) => ['observaciones', 'fase_proyecto_id'].every((c) => !a[c] || !b[c] || a[c] === b[c])
/** Junta las filas del mismo material (si no tienen notas o fases distintas). Devuelve las filas y cuántos ítems se juntaron. */
export function juntarIguales(filas) {
  const quedan = []
  let juntados = 0
  for (const f of filas) {
    const clave = claveMaterial(f)
    const igual = clave && quedan.find((q) => claveMaterial(q) === clave && compatibles(q, f))
    if (!igual) {
      quedan.push(f)
      continue
    }
    sumarPartes(igual, partesDe(f))
    igual.observaciones ||= f.observaciones
    igual.fase_proyecto_id ||= f.fase_proyecto_id
    juntados++
  }
  return { filas: quedan, juntados }
}

/** Lo que piden esas filas del requerimiento de un insumo, en la unidad del APU. */
export const pedidoEnFilas = (filas, insumo, compra) =>
  filas.flatMap(partesDe).filter((f) => f._insumo && f.presupuesto_partida_id === insumo.partida_id && f.insumo_clave === insumo.clave && (compra === undefined || f.compra_clave === compra))
    .reduce((s, f) => s + (Number(String(f.cantidad).replace(',', '.')) || 0) * Number(f._insumo.equivale), 0)

/** Cuánto pasa lo previsto, en la unidad del APU (0 = no pasa). */
export function pasaPrevisto(filas, insumo) {
  if (insumo.detalle) return 0 // solo detalle: no tiene tope
  const pasa = Number(insumo.pedido) + pedidoEnFilas(filas, insumo) - Number(insumo.previsto)
  return pasa >= 0.00099 ? pasa : 0
}
