import { reactive } from 'vue'
import { rolesPendientes } from '@/api/pedidosAlimentacion'
import { valorizacionesPendientes } from '@/api/valorizacionAlimentacion'
import { valorizacionesHospedajePendientes } from '@/api/valorizacionHospedaje'
import { personalPorAprobar } from '@/api/requerimientosPersonal'

/** Cuántos roles, valorizaciones de alimentación y de hospedaje y requerimientos de personal esperan al gerente (si él los aprueba), para los números de su menú. */
const estado = reactive({ total: 0, valorizaciones: 0, hospedaje: 0, personal: 0 })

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
  async function refrescarHospedaje() {
    try {
      estado.hospedaje = (await valorizacionesHospedajePendientes()).total
    } catch {
      estado.hospedaje = 0
    }
  }
  async function refrescarPersonal() {
    try {
      estado.personal = (await personalPorAprobar()).total
    } catch {
      estado.personal = 0
    }
  }
  return { roles: estado, refrescar, refrescarValorizaciones, refrescarHospedaje, refrescarPersonal }
}
