<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import CronogramaEquipo from '@/components/equipos/CronogramaEquipo.vue'
import ReporteTrabajo from '@/components/equipos/ReporteTrabajo.vue'
import { opcionesEquipos } from '@/api/equipos'
import { verMantenimientos, atenderReporte } from '@/api/mantenimientoEquipos'
import { useAuthStore } from '@/stores/AuthStore'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Mantenimiento de equipos»: se elige PESADO o LIVIANO y un equipo, y se
 * digita su cronograma. En la otra pestaña, los reportes en trabajo.
 * Digita el asistente (o el jefe, si no hay); los demás miran.
 */
const authStore = useAuthStore()
const cargando = ref(true)
const proyectos = ref([])
const proyectoId = ref(null)
const d = ref(null)
const pestana = ref('cronogramas')
const tipo = ref('pesado')
const equipoId = ref(null)
const cambios = ref(false)
const verInactivos = ref(false)
const lista = computed(() => (d.value?.equipos || []).filter((e) => e.tipo === tipo.value && (e.activo || verInactivos.value)))
const equipo = computed(() => lista.value.find((e) => e.id === equipoId.value))
const hayInactivos = computed(() => (d.value?.equipos || []).some((e) => !e.activo))
const cuantos = (t) => (d.value?.equipos || []).filter((e) => e.tipo === t && e.activo).length
const pendientes = computed(() => (d.value?.reportes || []).filter((r) => !r.atendido).length)

const salir = () => ElMessageBox.confirm('Hay cambios sin guardar. ¿Descartarlos?', 'Mantenimiento de equipos', { confirmButtonText: 'Descartar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false)
const alCerrar = (e) => { if (cambios.value) e.preventDefault() }
onBeforeRouteLeave(async () => !cambios.value || (await salir()))
/** Cambia algo solo si no se pierde lo escrito. */
async function cambiar(f) {
  if (cambios.value && !(await salir())) return
  cambios.value = false
  f()
}
async function cargar() {
  cargando.value = true
  try {
    d.value = await verMantenimientos(proyectoId.value)
    if (!cuantos(tipo.value)) tipo.value = cuantos('pesado') ? 'pesado' : 'liviano'
    equipoId.value = null
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los mantenimientos.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  window.addEventListener('beforeunload', alCerrar)
  try {
    proyectos.value = (await opcionesEquipos()).proyectos
    proyectoId.value = proyectos.value[0]?.id ?? null
    if (proyectoId.value) await cargar()
    if (pendientes.value) pestana.value = 'reportes'
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los mantenimientos.'))
  } finally {
    cargando.value = false
  }
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', alCerrar))
function guardado(r) {
  d.value = r
  authStore.fetchUser().catch(() => {}) // el número del menú
}

const atendiendo = ref(null)
const respuesta = ref('')
const guardando = ref(false)
function abrirAtender(r) {
  respuesta.value = ''
  atendiendo.value = r
}
async function atender() {
  guardando.value = true
  try {
    const r = await atenderReporte(atendiendo.value.id, respuesta.value, atendiendo.value.version)
    atendiendo.value = null
    ElMessage.success(r.message)
    guardado(r)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Mantenimiento de equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Cronograma de cada equipo y reportes de los operadores. <template v-if="d && !d.puede_editar">Solo para ver: los digita el asistente del jefe de equipos (o el jefe, si no hay asistente).</template></p>
    </div>
    <el-select v-if="proyectos.length" v-model="proyectoId" :disabled="cambios" class="!w-full sm:!w-96 mb-3" data-proyecto @change="cargar">
      <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
    </el-select>

    <div v-loading="cargando" class="min-h-40">
      <el-tabs v-if="d" v-model="pestana">
        <el-tab-pane name="cronogramas" label="Cronogramas">
          <div class="flex flex-wrap items-center gap-2 mb-3" data-seleccion>
            <button v-for="[t, x] in [['pesado', 'PESADO'], ['liviano', 'LIVIANO']]" :key="t" type="button" class="rounded-lg border px-4 py-2 text-sm font-medium" :class="tipo === t ? 'bg-[#002060] border-[#002060] text-white' : 'border-gray-300 dark:border-gray-700'" :data-tipo="t" @click="cambiar(() => { tipo = t; equipoId = null })">{{ x }} ({{ cuantos(t) }})</button>
            <el-checkbox v-if="hayInactivos" v-model="verInactivos" class="ml-2">Ver inactivos</el-checkbox>
          </div>
          <p v-if="!lista.length" class="text-sm text-gray-500">No hay equipos de este tipo en el máster.</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 mb-4">
            <button v-for="e in lista" :key="e.id" type="button" class="text-left rounded-xl border p-3 text-sm bg-white dark:bg-gray-900" :class="equipoId === e.id ? 'border-[#0070c0] ring-1 ring-[#0070c0]' : 'border-gray-200 dark:border-gray-700'" :data-equipo="e.codigo" @click="equipoId !== e.id && cambiar(() => (equipoId = e.id))">
              <span class="flex items-center justify-between gap-2"><b>{{ e.codigo }}</b>
                <el-tag v-if="e.avisos" size="small" type="danger" data-avisos>{{ e.avisos === 1 ? 'Toca 1 mantenimiento' : `Tocan ${e.avisos} mantenimientos` }}</el-tag>
                <el-tag v-else-if="!e.actividades.length" size="small" type="info">Sin cronograma</el-tag>
                <el-tag v-else-if="e.por_enviar" size="small" type="warning">Falta enviar</el-tag>
              </span>
              <span class="block text-xs text-gray-500">{{ e.nombre }}</span>
            </button>
          </div>
          <div v-if="equipo" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6">
            <CronogramaEquipo :key="equipo.id" :equipo="equipo" :puede-editar="d.puede_editar" @cambio="(v) => (cambios = v)" @guardado="guardado" />
          </div>
        </el-tab-pane>
        <el-tab-pane name="reportes" :label="`Reportes en trabajo (${pendientes})`">
          <p v-if="!d.reportes.length" class="text-sm text-gray-500">Los operadores todavía no reportaron nada.</p>
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <ReporteTrabajo v-for="r in d.reportes" :key="r.id" :reporte="r">
              <el-button v-if="d.puede_editar && !r.atendido" type="success" size="small" data-boton="atender" @click="abrirAtender(r)">Marcar como atendido</el-button>
            </ReporteTrabajo>
          </div>
        </el-tab-pane>
      </el-tabs>
    </div>

    <el-dialog :model-value="!!atendiendo" title="Atender reporte" width="min(460px, 94vw)" append-to-body @close="atendiendo = null">
      <p class="text-sm mb-2">{{ atendiendo?.operador }} verá que lo atendiste. Puedes escribirle qué se hizo (opcional).</p>
      <el-input v-model="respuesta" type="textarea" :rows="3" maxlength="500" show-word-limit placeholder="Se cambió el faro" data-campo="respuesta" />
      <template #footer>
        <el-button :disabled="guardando" @click="atendiendo = null">Cancelar</el-button>
        <el-button type="success" :loading="guardando" data-boton="guardar-atender" @click="atender">Atendido</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
