// Ayudas del «Cronograma».
export const DIAS = [
  { valor: 1, texto: 'Lunes' }, { valor: 2, texto: 'Martes' }, { valor: 3, texto: 'Miércoles' }, { valor: 4, texto: 'Jueves' },
  { valor: 5, texto: 'Viernes' }, { valor: 6, texto: 'Sábado' }, { valor: 7, texto: 'Domingo' },
]
/** «2026-11-27» → «27/11/2026» (o «27/11»). */
export const fechaCorta = (f, conAnio = true) => { const [a, m, d] = f.split('-'); return conAnio ? `${d}/${m}/${a}` : `${d}/${m}` }

export const textoDias = (dias) => DIAS.filter((d) => dias.includes(d.valor)).map((d) => d.texto.toLowerCase()).join(', ')

const centimos = (v) => Math.round(Number(v || 0) * 100)
/** Lo programado en cada periodo y su acumulado: [{ monto, parcial, acumulado }], en soles y en %. */
export function totalesPorPeriodo(filas, periodos) {
  const montos = periodos.map((_, i) => filas.reduce((s, f) => s + centimos(f.programado?.[i]?.monto), 0))
  const total = montos.reduce((a, b) => a + b, 0)
  let va = 0
  return montos.map((m) => {
    va += m
    return { monto: m / 100, acumulado_monto: va / 100, parcial: total ? (m * 100) / total : 0, acumulado: total ? (va * 100) / total : 0 }
  })
}

/**
 * La curva S: el subtotal del presupuesto (sin IGV) repartido como el costo
 * directo. Se redondea el acumulado, así el último periodo da el subtotal exacto.
 */
export function curvaS(totales, subtotal) {
  const fin = centimos(subtotal)
  let antes = 0
  return totales.map((t) => {
    const va = Math.round((fin * t.acumulado) / 100)
    const r = { valorizado: (va - antes) / 100, acumulado_monto: va / 100, parcial: t.parcial, acumulado: t.acumulado }
    antes = va
    return r
  })
}

/** Los títulos llevan la suma de sus partidas: item => [monto de cada periodo]. */
export function sumasDeTitulos(filas, periodos) {
  const sumas = new Map(filas.filter((f) => f.es_titulo).map((f) => [f.item, periodos.map(() => 0)]))
  for (const f of filas) {
    if (f.es_titulo) continue
    const partes = f.item.split('.')
    for (let n = 1; n < partes.length; n++) {
      const s = sumas.get(partes.slice(0, n).join('.'))
      if (s) for (const [i, x] of Object.entries(f.programado || {})) s[i] += centimos(x.monto)
    }
  }
  return new Map([...sumas].map(([k, s]) => [k, s.map((c) => c / 100)]))
}
