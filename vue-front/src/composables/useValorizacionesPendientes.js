import { reactive } from 'vue'
import { opcionesValorizacionEquipos } from '@/api/valorizacionProveedor'

/**
 * Cuántas valorizaciones de equipos esperan al gerente (por aprobar u
 * observadas por el proveedor), para el número de su menú. La pantalla lo
 * actualiza al aprobar o anular.
 */
const estado = reactive({ total: 0 })
const poner = (proyectos) => (estado.total = proyectos.reduce((s, p) => s + p.pendientes, 0))

export function useValorizacionesPendientes() {
  async function refrescar() {
    try {
      poner((await opcionesValorizacionEquipos('staff')).proyectos)
    } catch {
      estado.total = 0 // sin proyectos o sin conexión: no se muestra el número
    }
  }
  return { valorizaciones: estado, poner, refrescar }
}
