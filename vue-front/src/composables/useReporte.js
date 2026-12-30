import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/** Carga un reporte de la obra elegida; sin fechas, toda la obra. ver: (quien, proyectoId, fechas) => datos con `moneda`. */
export function useReporte(props, ver) {
  const datos = ref(null)
  const cargando = ref(false)
  let pedido = 0
  async function cargar(fechas = {}) {
    const n = ++pedido
    cargando.value = true
    try {
      const r = await ver(props.quien, props.proyecto.id, fechas)
      if (n === pedido) datos.value = r
    } catch (e) {
      if (n === pedido) ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el reporte.')
    } finally {
      if (n === pedido) cargando.value = false
    }
  }
  watch(() => props.proyecto.id, () => { datos.value = null; cargar() }, { immediate: true })
  const dinero = (v) => `${simboloMoneda(datos.value.moneda)} ${numeroS10(v)}`

  return { datos, cargando, cargar, dinero }
}
