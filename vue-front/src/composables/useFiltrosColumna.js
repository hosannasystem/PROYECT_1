import { ref, computed, watch } from 'vue'

/**
 * Filtros como los de Excel, uno por columna (con FiltroColumna.vue), y páginas.
 * todas: ref de filas; columnas: [{ clave, numero, ordenar }] — ordenar: sus
 * valores salen por orden alfabético (si no, en el de las filas).
 */
export function useFiltrosColumna(todas, columnas) {
  const filtros = ref({})
  const pagina = ref(1)
  const porPagina = ref(100)

  function pasa(fila, columna) {
    const f = filtros.value[columna.clave]
    if (!f) return true
    const v = fila[columna.clave]
    if (!columna.numero) return f.includes(v ?? '')
    if (v === null || v === undefined || v === '') return false
    return (f.desde === null || Number(v) >= f.desde) && (f.hasta === null || Number(v) <= f.hasta)
  }
  const filtradas = computed(() => todas.value.filter((x) => columnas.every((c) => pasa(x, c))))
  /** Los valores que quedan con los filtros de las OTRAS columnas. */
  function opciones(columna) {
    const { clave } = columna
    const quedan = todas.value.filter((x) => columnas.every((c) => c.clave === clave || pasa(x, c)))
    const valores = [...new Set([...quedan.map((x) => x[clave] ?? ''), ...(filtros.value[clave] || [])])]
    if (columna.ordenar) valores.sort((a, b) => a.localeCompare(b, 'es', { numeric: true }))
    return valores.map((v) => ({ valor: v, texto: v || '(vacío)' }))
  }
  const filtrar = (clave, valor) => (filtros.value = { ...filtros.value, [clave]: valor })
  const quitarFiltros = () => (filtros.value = {})
  const cuantosFiltros = computed(() => Object.values(filtros.value).filter(Boolean).length)
  watch(filtradas, () => (pagina.value = 1))
  const enPagina = computed(() => filtradas.value.slice((pagina.value - 1) * porPagina.value, pagina.value * porPagina.value))

  return { filtros, filtradas, enPagina, pagina, porPagina, opciones, filtrar, quitarFiltros, cuantosFiltros }
}
