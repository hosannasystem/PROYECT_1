// Pedir por partida: cuánto queda y cuánto se pasa. El servidor lo vuelve a calcular al enviar (PedidoPorPartida).

/** Hacia arriba a 3 decimales, que es como se piden las cantidades. */
const arriba3 = (n) => Math.ceil(Number((n * 1000).toFixed(4))) / 1000

/** Lo que queda de esa fila, en su unidad de compra. `enFormulario`: lo que ya está en filas sin enviar. */
export function quedaPorPedir(insumo, fila, enFormulario = 0) {
  const deLaFila = Number(fila.cantidad) - Number(fila.pedido) - enFormulario / Number(fila.equivale)
  return Math.max(0, arriba3(deLaFila))
}

/** Lo que piden esas filas del requerimiento de un insumo, en la unidad del APU. */
export const pedidoEnFilas = (filas, insumo, compra) =>
  filas.filter((f) => f._insumo && f.presupuesto_partida_id === insumo.partida_id && f.insumo_clave === insumo.clave && (compra === undefined || f.compra_clave === compra))
    .reduce((s, f) => s + (Number(String(f.cantidad).replace(',', '.')) || 0) * Number(f._insumo.equivale), 0)

/** Cuánto pasa lo previsto, en la unidad del APU (0 = no pasa). */
export function pasaPrevisto(filas, insumo) {
  if (insumo.detalle) return 0 // solo detalle: no tiene tope
  const pasa = Number(insumo.pedido) + pedidoEnFilas(filas, insumo) - Number(insumo.previsto)
  return pasa >= 0.00099 ? pasa : 0
}
