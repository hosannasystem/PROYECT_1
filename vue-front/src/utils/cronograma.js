// Ayudas del «Cronograma».
export const DIAS = [
  { valor: 1, texto: 'Lunes' }, { valor: 2, texto: 'Martes' }, { valor: 3, texto: 'Miércoles' }, { valor: 4, texto: 'Jueves' },
  { valor: 5, texto: 'Viernes' }, { valor: 6, texto: 'Sábado' }, { valor: 7, texto: 'Domingo' },
]
/** «2026-11-27» → «27/11/2026» (o «27/11»). */
export const fechaCorta = (f, conAnio = true) => { const [a, m, d] = f.split('-'); return conAnio ? `${d}/${m}/${a}` : `${d}/${m}` }

export const textoDias = (dias) => DIAS.filter((d) => dias.includes(d.valor)).map((d) => d.texto.toLowerCase()).join(', ')

export const centimos = (v) => Math.round(Number(v || 0) * 100)

/** «2026-11-27» + 4 → «2026-12-01». */
export const sumarDias = (f, n) => new Date(Date.parse(`${f}T00:00:00Z`) + n * 86400000).toISOString().slice(0, 10)
/** Días de «a» a «b». */
export const diasEntre = (a, b) => Math.round((Date.parse(`${b}T00:00:00Z`) - Date.parse(`${a}T00:00:00Z`)) / 86400000)

/** Lo escrito en una celda, en céntimos: «1030.42», «1,030.42» o vacío (0). null si no es un monto. */
export function leerMonto(texto) {
  const t = String(texto ?? '').trim()
  if (t === '') return 0
  if (!/^(\d{1,12}|\d{1,3}(,\d{3}){1,3})(\.\d{0,2})?$/.test(t)) return null
  return centimos(t.replaceAll(',', ''))
}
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

/**
 * El avance real para la curva S, con los reportes aprobados: { corte, dias: [{ fecha, acumulado, acumulado_monto }], en(fecha) }.
 * corte: el último día con reporte. null si no hay ninguno. avance: { dias: [{ fecha, monto a costo directo }] }.
 */
export function curvaReal(avance, resumen) {
  const total = centimos(resumen.costo_directo)
  if (!avance?.dias.length || !total) return null
  let va = 0
  const dias = avance.dias.map((d) => {
    va += centimos(d.monto)
    return { fecha: d.fecha, acumulado: (va * 100) / total, acumulado_monto: Math.round((centimos(resumen.subtotal) * va) / total) / 100 }
  })
  const en = (fecha) => dias.findLast((d) => d.fecha <= fecha) || { acumulado: 0, acumulado_monto: 0 }
  return { corte: dias.at(-1).fecha, dias, en }
}
/** El % programado al terminar ese día: dentro de un periodo, en proporción a sus días. curva: de curvaS(). */
export function programadoAl(curva, periodos, fecha) {
  let antes = 0
  for (const [i, p] of periodos.entries()) {
    if (fecha < p.desde) return antes
    if (fecha < p.hasta) return antes + ((curva[i].acumulado - antes) * (diasEntre(p.desde, fecha) + 1)) / (diasEntre(p.desde, p.hasta) + 1)
    antes = curva[i].acumulado
  }
  return antes
}

/**
 * El pie del cronograma, igual que el del Excel: gastos generales, utilidad y
 * otros se reparten en cada periodo en proporción al costo directo; el IGV y el
 * valor total son solo de la obra entera. resumen: el pie del presupuesto.
 * @returns {{ texto: string, total: number|null, periodos: number[], pct?: boolean }[]}
 */
export function pieCronograma(totales, resumen) {
  const curva = curvaS(totales, resumen.subtotal)
  const reparte = (monto) => curvaS(totales, monto).map((t) => t.valorizado)
  const conPct = (texto, p) => (p === null || p === undefined ? texto : `${texto} (${Number(p).toFixed(2)} %)`)
  const fila = (texto, monto) => ({ texto, total: monto === null ? null : Number(monto), periodos: Number(monto) ? reparte(monto) : [] })
  return [
    fila('Costo directo', resumen.costo_directo),
    fila(conPct('Gastos generales', resumen.gastos_generales === null ? null : resumen.gastos_porcentaje), resumen.gastos_generales),
    fila(conPct('Utilidad', resumen.utilidad_porcentaje), resumen.utilidad),
    fila('Otros', resumen.otros_costos),
    fila('Costo total (sin IGV)', resumen.subtotal),
    { texto: 'IGV (18 %)', total: Number(resumen.igv), periodos: [] },
    { texto: 'Valor total', total: Number(resumen.total), periodos: [] },
    { texto: 'Avance parcial (%) del periodo', total: curva.length ? 100 : null, periodos: curva.map((t) => t.parcial), pct: true },
    { texto: 'Avance acumulado (%)', total: null, periodos: curva.map((t) => t.acumulado), pct: true },
    { texto: 'Valorizado acumulado', total: null, periodos: curva.map((t) => t.acumulado_monto) },
  ]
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
