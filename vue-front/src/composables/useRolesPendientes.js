import { reactive } from 'vue'
import { rolesPendientes } from '@/api/pedidosAlimentacion'

/** Cuántos roles de alimentación esperan al gerente (si él los aprueba), para el número de su menú. */
const estado = reactive({ total: 0 })

export function useRolesPendientes() {
  async function refrescar() {
    try {
      estado.total = (await rolesPendientes()).total
    } catch {
      estado.total = 0
    }
  }
  return { roles: estado, refrescar }
}
