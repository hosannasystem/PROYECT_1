import { reactive } from 'vue'
import { rolesPendientes } from '@/api/pedidosAlimentacion'
import { valorizacionesPendientes } from '@/api/valorizacionAlimentacion'

/** Cuántos roles y cuántas valorizaciones de alimentación esperan al gerente (si él los aprueba), para los números de su menú. */
const estado = reactive({ total: 0, valorizaciones: 0 })

export function useRolesPendientes() {
  async function refrescar() {
    try {
      estado.total = (await rolesPendientes()).total
    } catch {
      estado.total = 0
    }
  }
  async function refrescarValorizaciones() {
    try {
      estado.valorizaciones = (await valorizacionesPendientes()).total
    } catch {
      estado.valorizaciones = 0
    }
  }
  return { roles: estado, refrescar, refrescarValorizaciones }
}
