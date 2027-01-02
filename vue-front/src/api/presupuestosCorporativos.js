import request from '@/utils/request'
import { useAuthStore } from '@/stores/AuthStore'

// Presupuestos pequeños de la oficina central: del gerente y del administrador corporativo.
const base = () => `/${useAuthStore().actor === 'staff' ? 'staff' : 'empleado'}/presupuestos-corporativos`

export const listarCorporativos = () => request({ url: base(), method: 'get' })
/** { total } que esperan mi aprobación. */
export const corporativosPorAprobar = () => request({ url: `${base()}/resumen`, method: 'get' })
export const verCorporativo = (id) => request({ url: `${base()}/${id}`, method: 'get' })
/** { grupos, total }: presupuestado, gastado, en trámite y saldo, con las compras de cada partida. */
export const controlCorporativo = (id) => request({ url: `${base()}/${id}/control`, method: 'get' })
/** data.cerrar = true: queda guardado del todo. */
export const guardarCorporativo = (id, data) => request({ url: id ? `${base()}/${id}` : base(), method: id ? 'put' : 'post', data })
export const eliminarCorporativo = (id) => request({ url: `${base()}/${id}`, method: 'delete' })
/** accion: aprobar | devolver | reabrir (las dos últimas, con motivo) */
export const accionCorporativo = (id, accion, data) => request({ url: `${base()}/${id}/${accion}`, method: 'post', data })
/** tipo: pdf | excel */
export const archivoCorporativo = (id, tipo) => request({ url: `${base()}/${id}/${tipo}`, method: 'get', responseType: 'blob' })
