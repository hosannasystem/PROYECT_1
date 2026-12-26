import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * Lista que se modifica y se guarda completa (Insertar ítem / Modificar /
 * Guardar). Los ids que se quitan van aparte, para no borrar lo que otra
 * persona agregó mientras tanto.
 * - origen: () => filas guardadas
 * - nueva: () => fila vacía
 * - nombre: (fila) => cómo se llama en el aviso al quitarla
 * - enviar: (filas, quitar) => promesa con la respuesta del servidor
 * - alGuardar: (respuesta) => void
 */
export function useListaEditable({ origen, nueva, nombre, enviar, alGuardar }) {
  const filas = ref([])
  const quitar = ref([])
  const editando = ref(false)
  const guardando = ref(false)
  const errores = ref({})
  let clave = 0

  function restaurar() {
    filas.value = origen().map((x) => ({ ...x, clave: ++clave }))
    quitar.value = []
    errores.value = {}
    editando.value = false
  }
  watch(origen, restaurar, { immediate: true })

  function insertar() {
    editando.value = true
    errores.value = {} // los avisos van por número de ítem
    filas.value.push({ id: null, ...nueva(), clave: ++clave })
  }
  async function sacar(i) {
    const f = filas.value[i]
    if (f.id) {
      try {
        await ElMessageBox.confirm(`¿Quitar «${nombre(f)}»? Se aplica al pulsar «Guardar».`, 'Quitar ítem', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
      } catch {
        return
      }
      quitar.value.push(f.id)
    }
    errores.value = {}
    filas.value.splice(filas.value.indexOf(f), 1)
  }
  async function guardar() {
    guardando.value = true
    errores.value = {}
    try {
      const r = await enviar(filas.value, quitar.value)
      ElMessage.success(r.message)
      editando.value = false
      alGuardar(r)
    } catch (e) {
      errores.value = e?.response?.data?.errors || {}
      ElMessage.error(errorDe(e, 'No se pudo guardar.'))
    } finally {
      guardando.value = false
    }
  }
  /** Aviso de una casilla, sin repetir «Ítem 3:» (ya está en su fila). */
  const error = (i, campo) => errores.value[`filas.${i}.${campo}`]?.[0]?.replace(/^Ítem \d+: /, '')

  return { filas, editando, guardando, errores, restaurar, insertar, sacar, guardar, error }
}
