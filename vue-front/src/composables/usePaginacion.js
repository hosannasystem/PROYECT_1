import { ref, computed, watch } from 'vue'

export function usePaginacion(fuente, tamanoInicial = 15) {
  const paginaActual = ref(1)
  const tamanoPagina = ref(tamanoInicial)

  const datosPaginados = computed(() => {
    const inicio = (paginaActual.value - 1) * tamanoPagina.value
    return fuente.value.slice(inicio, inicio + tamanoPagina.value)
  })

  watch(fuente, () => {
    paginaActual.value = 1
  })

  return { paginaActual, tamanoPagina, datosPaginados }
}
