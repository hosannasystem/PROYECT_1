<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import FormEngrase from '@/components/equipos/FormEngrase.vue'
import TablaEngrase from '@/components/equipos/TablaEngrase.vue'
import AvisosEngrase from '@/components/equipos/AvisosEngrase.vue'
import ConsultasEquipos from '@/components/equipos/ConsultasEquipos.vue'
import { opcionesEquipos } from '@/api/equipos'
import { verEngrases, borrarEngrase, aprobarEngrase } from '@/api/engrasesEquipos'
import { useSinGuardar } from '@/composables/useSinGuardar'
import { useAuthStore } from '@/stores/AuthStore'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Puntos de engrase»: 1 digitar, 2 revisar y aprobar, 3 reporte, los
 * aprobados y cuándo toca el próximo de cada equipo.
 * Digita el asistente del jefe de equipos (o el jefe) y aprueba el jefe.
 */
const authStore = useAuthStore()
const cargando = ref(true)
const proyectos = ref([])
const proyectoId = ref(null)
const d = ref(null)
const pestana = ref('digitar')
const editando = ref(null) // id de la hoja que se corrige
const nueva = ref(0) // cambia para empezar otra hoja en blanco
const cambios = ref(false)
const ocupada = ref(null)
const { seguir } = useSinGuardar(cambios, 'Puntos de engrase')
const porAprobar = computed(() => (d.value?.hojas || []).filter((h) => !h.aprobado))
const tocan = computed(() => (d.value?.equipos || []).filter((e) => ['vencido', 'pronto'].includes(e.estado)).length)
const aprobadas = computed(() => (d.value?.hojas || []).filter((h) => h.aprobado))

function limpiar() {
  cambios.value = false
  editando.value = null
  nueva.value++
}
/** Hace algo solo si no se pierde lo escrito. */
async function cambiar(f) {
  if (!(await seguir())) return false
  limpiar()
  f?.()
  return true
}
async function cargar() {
  cargando.value = true
  try {
    d.value = await verEngrases(proyectoId.value)
    limpiar()
    // Quien aprueba empieza por lo que falta revisar; quien no digita solo mira.
    pestana.value = !d.value.puede_digitar || (d.value.puede_aprobar && porAprobar.value.length) ? 'revisar' : 'digitar'
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los puntos de engrase.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesEquipos()).proyectos
    proyectoId.value = proyectos.value[0].id
    await cargar()
  } catch (e) {
    cargando.value = false
    ElMessage.error(errorDe(e, 'No se pudieron cargar los puntos de engrase.'))
  }
})
function llego(r) {
  d.value = r
  limpiar()
  authStore.fetchUser().catch(() => {}) // el número del menú
}
async function hacer(h, titulo, pregunta, boton, accion) {
  try {
    await ElMessageBox.confirm(pregunta, titulo, { confirmButtonText: boton, cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  ocupada.value = h.id
  try {
    const r = await accion(h.id, h.version)
    ElMessage.success(r.message)
    llego(r)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || errorDe(e, 'No se pudo hacer.'))
  } finally {
    ocupada.value = null
  }
}
const eliminar = (h) => hacer(h, 'Eliminar hoja', `¿Eliminar los puntos de engrase de ${h.codigo} del ${fechaCorta(h.fecha)}?`, 'Eliminar', borrarEngrase)
const aprobar = (h) => hacer(h, 'Aprobar puntos de engrase', `¿Aprobar los de ${h.codigo} del ${fechaCorta(h.fecha)}? Después ya no se pueden cambiar.`, 'Aprobar', aprobarEngrase)
const TARJETA = 'bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-3'
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Puntos de engrase</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400"><template v-if="d && !d.puede_digitar">Solo para ver: los digita el asistente del jefe de equipos (o el jefe).</template><template v-else>Los digita el asistente y los aprueba el jefe de equipos. No descuenta materiales del almacén: eso lo hace el vale de salida.</template></p>
    </div>
    <el-select v-if="proyectos.length" v-model="proyectoId" :disabled="cambios" class="!w-full sm:!w-96 mb-3" data-proyecto @change="cargar">
      <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
    </el-select>

    <div v-loading="cargando" class="min-h-40">
      <el-tabs v-if="d" v-model="pestana" :before-leave="() => cambiar()">
        <el-tab-pane v-if="d.puede_digitar" name="digitar" label="1. Digitar">
          <p v-if="!d.equipos.length" class="text-sm text-amber-600">No hay equipos activos en el máster de este proyecto.</p>
          <div v-else :class="TARJETA">
            <FormEngrase v-if="pestana === 'digitar'" :key="`${proyectoId}-${nueva}`" :proyecto-id="proyectoId" :equipos="d.equipos" :hoy="d.hoy" @cambio="(v) => (cambios = v)" @guardado="(r) => { llego(r); pestana = 'revisar' }" @cancelar="cambiar()" />
          </div>
        </el-tab-pane>
        <el-tab-pane name="revisar" :label="`2. Revisar (${porAprobar.length})`">
          <p v-if="!porAprobar.length" class="text-sm text-gray-500" data-nada>No hay puntos de engrase por aprobar.</p>
          <div class="space-y-3">
            <section v-for="h in porAprobar" :key="h.id" :class="TARJETA" :data-hoja="h.codigo">
              <FormEngrase v-if="editando === h.id" :proyecto-id="proyectoId" :equipos="d.equipos" :hoy="d.hoy" :hoja="h" @cambio="(v) => (cambios = v)" @guardado="llego" @cancelar="cambiar()" />
              <template v-else>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"><b class="text-base">{{ h.codigo }}</b><span>{{ h.equipo }}</span><el-tag size="small" type="info">{{ h.tipo.toUpperCase() }}</el-tag><span class="font-medium">{{ fechaCorta(h.fecha) }}</span></div>
                <TablaEngrase :hoja="h" />
                <p class="text-xs text-gray-500">Digitó {{ h.digitado_nombre }}<template v-if="h.modificado_nombre"> · Último cambio: {{ h.modificado_nombre }}</template></p>
                <div v-if="d.puede_digitar" class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
                  <el-button type="warning" :disabled="!!ocupada" data-boton="editar" @click="cambiar(() => (editando = h.id))">Editar</el-button>
                  <el-button type="danger" plain :disabled="!!ocupada" data-boton="eliminar" @click="eliminar(h)">Eliminar</el-button>
                  <el-button v-if="d.puede_aprobar" type="success" :loading="ocupada === h.id" :disabled="cambios" data-boton="aprobar" @click="aprobar(h)">Aprobar</el-button>
                </div>
              </template>
            </section>
          </div>
        </el-tab-pane>
        <el-tab-pane name="reporte" label="3. Reporte">
          <ConsultasEquipos v-if="pestana === 'reporte'" :key="proyectoId" quien="empleado" solo="engrase" :proyecto="proyectoId" />
        </el-tab-pane>
        <el-tab-pane name="proximo" :label="tocan ? `Próximo engrase (${tocan})` : 'Próximo engrase'">
          <AvisosEngrase v-if="pestana === 'proximo'" :key="`${proyectoId}-${nueva}`" :proyecto-id="proyectoId" :equipos="d.equipos" :puede-editar="d.puede_digitar" @cambio="(v) => (cambios = v)" @guardado="llego" />
        </el-tab-pane>
        <el-tab-pane name="aprobados" :label="`Aprobados (${aprobadas.length})`">
          <p class="text-xs text-gray-500 mb-2">Se muestran los de los últimos {{ d.dias }} días.</p>
          <div class="space-y-3">
            <section v-for="h in aprobadas" :key="h.id" :class="TARJETA" :data-aprobada="h.codigo">
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"><b class="text-base">{{ h.codigo }}</b><span>{{ h.equipo }}</span><span class="font-medium">{{ fechaCorta(h.fecha) }}</span><el-tag size="small" type="success">Aprobado</el-tag></div>
              <TablaEngrase :hoja="h" />
              <p class="text-xs text-gray-500">Digitó {{ h.digitado_nombre }} · Aprobó {{ h.aprobado.nombre }}, {{ fechaHora(h.aprobado.en).texto }}</p>
            </section>
          </div>
        </el-tab-pane>
      </el-tabs>
    </div>
  </EmpleadoLayout>
</template>
