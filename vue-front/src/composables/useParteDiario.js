import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useAuthStore } from '@/stores/AuthStore'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * Un parte diario (o una hoja de parada) abierto: cargarlo, guardarlo, borrarlo y no perder lo
 * escrito. Lo usan el operador y el personal de la obra.
 * - api: { ver(id), guardar(id, datos), borrar(id) }
 * - lista: nombre de la ruta a la que vuelve
 * - hoja: { llave, titulo, nombre } si no es un parte diario
 * - alAbrir(parte) => true si se abre para llenar
 */
export function useParteDiario({ api, lista, alAbrir, hoja = { llave: 'parte', titulo: 'Parte diario', nombre: 'el parte' } }) {
  const route = useRoute()
  const router = useRouter()
  const authStore = useAuthStore()
  const parte = ref(null)
  const cargando = ref(true)
  const guardando = ref(false)
  const editando = ref(false)
  const cambios = ref(false)
  const errores = ref({})

  const alCerrar = (e) => { if (cambios.value) e.preventDefault() }
  onMounted(async () => {
    window.addEventListener('beforeunload', alCerrar)
    try {
      parte.value = (await api.ver(route.params.id))[hoja.llave]
      editando.value = alAbrir(parte.value)
    } catch (e) {
      ElMessage.error(errorDe(e, `No se pudo cargar ${hoja.nombre}.`))
      router.replace({ name: lista })
    } finally {
      cargando.value = false
    }
  })
  onBeforeUnmount(() => window.removeEventListener('beforeunload', alCerrar))

  const preguntar = (texto, si) => ElMessageBox.confirm(texto, hoja.titulo, { confirmButtonText: si, cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false)
  onBeforeRouteLeave(async () => !cambios.value || (await preguntar('Hay cambios sin guardar. ¿Salir y perderlos?', 'Salir')))

  /** Envía una acción que devuelve la hoja; true si salió bien. */
  async function enviar(peticion) {
    if (guardando.value) return false
    guardando.value = true
    errores.value = {}
    try {
      const r = await peticion()
      parte.value = r[hoja.llave]
      cambios.value = false
      window.scrollTo({ top: 0 })
      ElMessage.success(r.message)
      authStore.fetchUser().catch(() => {}) // los avisos del Inicio y del menú
      return true
    } catch (e) {
      errores.value = e?.response?.data?.errors || {}
      const n = Object.keys(errores.value).length
      ElMessage.error(!e?.response ? 'No hay internet: no se guardó. No cierres esta página y vuelve a intentarlo cuando tengas señal.' : n > 1 ? `Faltan o están mal ${n} datos: mira lo marcado en rojo.` : errorDe(e, 'No se pudo guardar.'))
      setTimeout(() => document.querySelector('[data-form] [data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 50)
      return false
    } finally {
      guardando.value = false
    }
  }
  /** Al terminarlo se muestra la hoja; guardado a medias, sigue abierto. */
  async function guardar(datos) {
    if (await enviar(() => api.guardar(parte.value.id, { ...datos, version: parte.value.version }))) {
      editando.value = ['sin_terminar', 'observado'].includes(parte.value.situacion)
    }
  }
  async function borrar() {
    if (!(await preguntar(`¿Borrar ${hoja.nombre} n.º ${parte.value.numero}? Se pierde lo que se llenó.`, 'Borrar'))) return
    try {
      ElMessage.success((await api.borrar(parte.value.id)).message)
      cambios.value = false
      router.replace({ name: lista })
    } catch (e) {
      ElMessage.error(errorDe(e, 'No se pudo borrar.'))
    }
  }
  async function cancelar() {
    if (cambios.value && !(await preguntar('Hay cambios sin guardar. ¿Descartarlos?', 'Descartar'))) return
    cambios.value = false
    errores.value = {}
    editando.value = false
  }

  return { parte, cargando, guardando, editando, cambios, errores, preguntar, enviar, guardar, borrar, cancelar }
}
