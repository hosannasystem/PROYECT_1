<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft } from '@element-plus/icons-vue'
import TablaActa from '@/components/equipos/TablaActa.vue'
import FotosActa from '@/components/equipos/FotosActa.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { verActa, guardarActa, borrarActa, enviarActa, decidirActa, descargarActa } from '@/api/actasEquipos'
import { copiarContenido, quitarFilas, SITUACIONES } from '@/utils/actasEquipos'
import { useSinGuardar } from '@/composables/useSinGuardar'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Un acta de inspección: se llena por partes y se puede guardar a medias. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff' (gerente: solo ver)
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const cargando = ref(true)
const d = ref(null)
const f = ref(null) // { fecha, contenido, observaciones, fotos }; null = solo ver
const imagenes = ref([]) // las fotos elegidas, a la par de f.fotos: { blob, url } o null. No se guardan.
const errores = ref({})
const guardando = ref(false)
const base = ref('')
const acta = computed(() => d.value?.acta)
const cambios = computed(() => f.value !== null && JSON.stringify(f.value) !== base.value)
const conFotos = computed(() => imagenes.value.some(Boolean)) // se perderían al salir
useSinGuardar(computed(() => cambios.value || conFotos.value), 'Acta de inspección')

function poner(r) {
  d.value = r
  errores.value = {}
  f.value = r.puede_editar ? { fecha: r.acta.fecha, contenido: copiarContenido(r.secciones, r.acta.contenido), observaciones: r.acta.observaciones || '', fotos: r.acta.fotos.map((x) => ({ nombre: x.nombre || '', comentario: x.comentario || '' })) } : null
  // Al guardar, las fotos elegidas siguen en su campo.
  if (!f.value) imagenes.value = []
  else f.value.fotos.forEach((_, i) => { imagenes.value[i] ??= null })
  base.value = JSON.stringify(f.value)
}
onMounted(async () => {
  try {
    poner(await verActa(props.quien, route.params.id))
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir el acta.'))
  } finally {
    cargando.value = false
  }
})
/** Hace una petición que devuelve el acta. true si salió bien. */
async function hacer(peticion, falla, exito = (r) => r.message) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await peticion()
    poner(r)
    const texto = exito(r)
    if (texto) ElMessage.success(texto)
    return true
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    const n = Object.keys(errores.value).length
    ElMessage.error(n > 1 ? `Faltan o están mal ${n} datos: mira lo marcado en rojo.` : errorDe(e, falla))
    return false
  } finally {
    guardando.value = false
  }
}
const grabar = (exito) => hacer(() => guardarActa(acta.value.id, { ...f.value, version: acta.value.version }), 'No se pudo guardar.', exito)
const guardar = () => grabar((r) => (r.acta.faltan ? `Acta guardada. ${faltanTexto(r.acta.faltan)}.` : 'Acta guardada y llenada.'))
const faltanTexto = (n) => (n === 1 ? 'Falta 1 fila por llenar' : `Faltan ${n} filas por llenar`)
const preguntar = (texto, titulo, boton, type = 'info') => ElMessageBox.confirm(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'Cancelar', type }).then(() => true, () => false)
/** Guarda lo que falte y manda el PDF con las fotos. */
async function enviar() {
  if (cambios.value && !(await grabar(() => ''))) return
  if (acta.value.faltan) return ElMessage.warning(`${faltanTexto(acta.value.faltan)}: complétalo o elimina lo que no aplique.`)
  if (!d.value.correo) return ElMessage.warning('El gerente aún no registró el correo de equipos de este proyecto.')
  const sin = f.value.fotos.map((_, i) => i).filter((i) => !imagenes.value[i])
  if (sin.length) {
    errores.value = Object.fromEntries(sin.map((i) => [`fotos.${i}.imagen`, ['Sube la foto o elimina este campo.']]))
    return ElMessage.warning('Hay campos sin foto.')
  }
  const n = f.value.fotos.length
  if (!(await preguntar(`Se enviará a ${d.value.correo} en PDF, ${n ? `con ${n} ${n === 1 ? 'foto' : 'fotos'}` : 'SIN fotos'}. Después solo se podrá corregir si el jefe la devuelve.`, 'Enviar acta', 'Enviar'))) return
  if (await hacer(() => enviarActa(acta.value.id, imagenes.value.slice(0, n).map((x) => x.blob), acta.value.version), 'No se pudo enviar.')) refrescarMenu()
}
const refrescarMenu = () => authStore.fetchUser().catch(() => {}) // el número del menú
async function aprobar() {
  if (!(await preguntar('¿Aprobar esta acta? Ya no se podrá cambiar.', 'Aprobar acta', 'Aprobar'))) return
  if (await hacer(() => decidirActa(acta.value.id, 'aprobar', { version: acta.value.version }), 'No se pudo aprobar.')) refrescarMenu()
}
const devolviendo = ref(false)
const motivo = ref('')
function abrirDevolver() {
  motivo.value = ''
  errores.value = {}
  devolviendo.value = true
}
async function devolver() {
  if (!(await hacer(() => decidirActa(acta.value.id, 'devolver', { version: acta.value.version, motivo: motivo.value }), 'No se pudo devolver.'))) return
  devolviendo.value = false
  refrescarMenu()
}
/** Quita los avisos rojos de las fotos: cambió una, o se movieron de lugar. */
const limpiarFoto = () => (errores.value = Object.fromEntries(Object.entries(errores.value).filter(([c]) => !/^fotos\.\d+\.imagen$/.test(c))))
const bajando = ref('')
async function descargar(formato) {
  bajando.value = formato
  try {
    const a = acta.value
    descargarArchivo(await descargarActa(props.quien, a.id, formato), `acta-${a.clase}-${a.numero}-${a.equipo_codigo}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar.')
  } finally {
    bajando.value = ''
  }
}
async function borrar() {
  if (!(await ElMessageBox.confirm(`¿Eliminar el acta de ${acta.value.clase} N.° ${acta.value.numero}? No se puede recuperar.`, 'Eliminar acta', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false))) return
  guardando.value = true
  try {
    const r = await borrarActa(acta.value.id, acta.value.version)
    imagenes.value = []
    f.value = null // nada que cuidar: el acta ya no existe
    ElMessage.success(r.message)
    router.push('/empleado/actas-equipos')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo eliminar.'))
  } finally {
    guardando.value = false
  }
}
const alQuitar = async (x) => { if (await quitarFilas(x)) errores.value = {} }
</script>

<template>
  <div>
    <router-link :to="`/${quien}/actas-equipos`" class="inline-flex items-center gap-1 text-sm text-brand-primary dark:text-white mb-3"><el-icon><ArrowLeft /></el-icon> Actas de inspección</router-link>
    <div v-loading="cargando" class="min-h-40">
      <div v-if="acta" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-5" data-acta-abierta>
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 class="text-lg font-semibold text-brand-primary dark:text-white" data-titulo>ACTA DE {{ acta.clase_texto }} N.° {{ acta.numero }}</h2>
            <div class="text-sm font-medium">{{ acta.equipo_codigo }} — {{ acta.equipo_nombre }}</div>
            <div class="text-xs text-gray-500">{{ acta.proyecto }} · Equipo {{ acta.tipo }}</div>
          </div>
          <div class="flex flex-wrap items-center gap-2 [&_.el-button]:!ml-0">
            <el-tag :type="SITUACIONES[acta.situacion].tipo" data-situacion>{{ SITUACIONES[acta.situacion].texto }}</el-tag>
            <el-tag v-if="f" :type="acta.faltan ? 'warning' : 'success'" data-faltan>{{ acta.faltan ? faltanTexto(acta.faltan) : 'Todo llenado' }}</el-tag>
            <el-button size="small" type="success" plain :loading="bajando === 'pdf'" :disabled="cambios" data-boton="pdf" @click="descargar('pdf')">Descargar en PDF</el-button>
            <el-button size="small" type="success" plain :loading="bajando === 'excel'" :disabled="cambios" data-boton="excel" @click="descargar('excel')">Descargar en Excel</el-button>
          </div>
        </div>
        <el-alert v-if="acta.devuelto" type="error" show-icon :closable="false" :title="`${acta.devuelto.nombre} devolvió el acta: ${acta.devuelto.motivo}`" description="Corrige, sube otra vez las fotos y envíala de nuevo." class="!mb-4" data-devuelto />
        <div class="flex flex-wrap items-center gap-2 text-sm">
          <b>FECHA DE {{ acta.clase_texto }}</b>
          <input v-if="f" v-model="f.fecha" type="date" :max="d.hoy" class="rounded border bg-white dark:bg-gray-900 px-2 py-1" :class="errores.fecha ? 'border-red-500' : 'border-gray-300 dark:border-gray-600'" data-campo="fecha" />
          <span v-else>{{ fechaCorta(acta.fecha) }}</span>
          <span v-if="errores.fecha" class="text-red-500 text-xs" data-error>{{ errores.fecha[0] }}</span>
        </div>

        <TablaActa v-for="(s, i) in d.secciones" :key="s.clave" :seccion="s" :numero="i + 1" :filas="(f?.contenido || acta.contenido)[s.clave] || []" :rotulo="acta.clase_texto" :editando="!!f" :errores="errores" @quitar="alQuitar" @movidas="errores = {}" />

        <FotosActa :campos="f?.fotos || acta.fotos" :imagenes="imagenes" :editando="!!f" :max="d.max_fotos" :errores="errores" :correo="acta.enviado?.correo" @limpiar="limpiarFoto" />

        <div>
          <div class="font-semibold text-sm mb-1">OBSERVACIONES ENTREGADAS POR EL PROVEEDOR</div>
          <el-input v-if="f" v-model="f.observaciones" type="textarea" :rows="3" maxlength="2000" show-word-limit data-campo="observaciones" />
          <p v-else class="text-sm whitespace-pre-line">{{ acta.observaciones || '—' }}</p>
          <div v-if="errores.observaciones" class="text-red-500 text-xs" data-error>{{ errores.observaciones[0] }}</div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs text-center max-w-2xl" data-firmas>
          <div class="border-t border-blue-800 dark:border-blue-400 pt-1"><b>{{ (acta.enviado || {}).nombre || acta.elaborado_nombre }}</b><div v-if="acta.enviado">{{ acta.enviado.cargo }}<br />{{ fechaHora(acta.enviado.en).texto }}</div><div class="text-gray-500">Elaborado por{{ acta.enviado ? '' : ' (sin enviar)' }}</div></div>
          <div class="border-t border-blue-800 dark:border-blue-400 pt-1"><b>{{ acta.aprobado?.nombre || '—' }}</b><div v-if="acta.aprobado">{{ acta.aprobado.cargo }}<br />{{ fechaHora(acta.aprobado.en).texto }}</div><div class="text-gray-500">Aprobado por</div></div>
        </div>
        <div v-if="d.puede_aprobar" class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
          <el-button type="success" size="large" :loading="guardando" data-boton="aprobar" @click="aprobar">Aprobar</el-button>
          <el-button type="danger" plain size="large" :disabled="guardando" data-boton="devolver" @click="abrirDevolver">Devolver para corregir</el-button>
        </div>

        <div v-if="f" class="sticky bottom-0 -mx-4 sm:-mx-6 px-4 sm:px-6 py-3 bg-white/95 dark:bg-gray-900/95 border-t border-gray-200 dark:border-gray-800 flex flex-wrap items-center gap-2 [&_.el-button]:!ml-0 rounded-b-2xl">
          <el-button type="primary" color="#002060" :loading="guardando" :disabled="!cambios" data-boton="guardar" @click="guardar">Guardar</el-button>
          <el-button type="success" :disabled="guardando" data-boton="enviar" @click="enviar">Enviar</el-button>
          <el-button type="danger" plain :disabled="guardando" data-boton="borrar" @click="borrar">Eliminar acta</el-button>
          <span v-if="cambios" class="text-xs text-amber-600" data-cambios>Hay cambios sin guardar</span>
        </div>
      </div>
    </div>
    <el-dialog v-model="devolviendo" title="Devolver el acta" width="min(480px, 94vw)" append-to-body>
      <p class="text-sm mb-2">Quien la llenó verá lo que escribas, corregirá y la enviará otra vez.</p>
      <el-input v-model="motivo" type="textarea" :rows="3" maxlength="500" show-word-limit placeholder="¿Qué se debe corregir?" data-campo="motivo" />
      <div v-if="errores.motivo" class="text-xs text-red-500 mt-1" data-error>{{ errores.motivo[0] }}</div>
      <template #footer>
        <el-button :disabled="guardando" @click="devolviendo = false">Cancelar</el-button>
        <el-button type="danger" :loading="guardando" data-boton="guardar-devolver" @click="devolver">Devolver</el-button>
      </template>
    </el-dialog>
  </div>
</template>
