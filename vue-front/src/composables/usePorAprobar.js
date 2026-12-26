import { reactive } from 'vue'
import { resumenPorAprobar } from '@/api/porAprobar'

/**
 * Cuántos requerimientos esperan la aprobación de quien entró (para el
 * número del menú). Lo comparten el menú y la bandeja: al aprobar o
 * rechazar, la bandeja llama a `refrescar` y el número cambia.
 */
const estado = reactive({ esAprobador: false, pendientes: 0, cargado: false })

export function usePorAprobar() {
  async function refrescar(actor) {
    try {
      const r = await resumenPorAprobar(actor)
      estado.esAprobador = r.es_aprobador
      estado.pendientes = r.pendientes
      estado.cargado = true
    } catch {
      // Sin permiso o sin conexión: no se muestra el número.
    }
  }
  return { porAprobar: estado, refrescar }
}
