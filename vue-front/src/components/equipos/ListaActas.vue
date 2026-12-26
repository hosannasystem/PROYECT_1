<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus } from '@element-plus/icons-vue'
import ModeloActa from '@/components/equipos/ModeloActa.vue'
import { opcionesActas, verActas, crearActa } from '@/api/actasEquipos'
import { SITUACIONES } from '@/utils/actasEquipos'
import { useSinGuardar } from '@/composables/useSinGuardar'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Actas de inspección»: se elige PESADO o LIVIANO y el tipo de acta
 * (ingreso, mensual o salida). En la otra pestaña, la lista modelo de ítems.
 */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff' (gerente: solo ver)
const router = useRouter()
const cargando = ref(true)
const proyectos = ref([])
const proyectoId = ref(null)
const d = ref(null)
const pestana = ref('actas')
const tipo = ref('pesado')
const clase = ref('ingreso')
const cambios = ref(false)
const { seguir } = useSinGuardar(cambios, 'Lista modelo')
const actas = computed(() => (d.value?.actas || []).filter((a) => a.tipo === tipo.value && a.clase === clase.value))
const cuantas = (c) => (d.value?.actas || []).filter((a) => a.tipo === tipo.value && a.clase === c).length
const equipos = computed(() => (d.value?.equipos || []).filter((e) => e.tipo === tipo.value))

async function cambiarTipo(t) {
  if (t === tipo.value || !(await seguir())) return
  cambios.value = false
  tipo.value = t
}
const antesDePestana = () => seguir().then((si) => { if (si) cambios.value = false; return si })
async function cargar() {
  cargando.value = true
  try {
    d.value = await verActas(props.quien, proyectoId.value)
    if (!equipos.value.length && d.value.equipos.length) tipo.value = d.value.equipos[0].tipo
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las actas.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesActas(props.quien)).proyectos
    proyectoId.value = proyectos.value[0]?.id ?? null
    if (proyectoId.value) await cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las actas.'))
  } finally {
    cargando.value = false
  }
})

const nueva = ref(null)
const errores = ref({})
const creando = ref(false)
function abrirNueva() {
  errores.value = {}
  nueva.value = { equipo_id: equipos.value.length === 1 ? equipos.value[0].id : null, clase: clase.value, fecha: d.value.hoy }
}
async function crear() {
  creando.value = true
  errores.value = {}
  try {
    const r = await crearActa(proyectoId.value, nueva.value)
    nueva.value = null
    ElMessage.success(r.message)
    router.push(`/empleado/actas-equipos/${r.acta.id}`)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    if (!Object.keys(errores.value).length) ElMessage.error(errorDe(e, 'No se pudo crear.'))
  } finally {
    creando.value = false
  }
}
const BOTON = 'rounded-lg border px-4 py-2 text-sm font-medium'
</script>

<template>
  <div>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Actas de inspección</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Actas de ingreso, mensual y de salida de cada equipo. <template v-if="d && !d.puede_editar">Solo para ver: las llena el asistente del jefe de equipos (o el jefe, si no hay asistente).</template></p>
    </div>
    <el-select v-if="proyectos.length" v-model="proyectoId" :disabled="cambios" class="!w-full sm:!w-96 mb-3" data-proyecto @change="cargar">
      <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
    </el-select>

    <div v-loading="cargando" class="min-h-40">
      <template v-if="d">
        <div class="flex flex-wrap gap-2 mb-2">
          <button v-for="[t, x] in [['pesado', 'PESADO'], ['liviano', 'LIVIANO']]" :key="t" type="button" :class="[BOTON, tipo === t ? 'bg-[#002060] border-[#002060] text-white' : 'border-gray-300 dark:border-gray-700']" :data-tipo="t" @click="cambiarTipo(t)">{{ x }}</button>
        </div>
        <el-tabs v-model="pestana" :before-leave="antesDePestana">
          <el-tab-pane name="actas" label="Actas">
            <div class="flex flex-wrap items-center gap-2 mb-3">
              <button v-for="(x, c) in d.clases" :key="c" type="button" :class="[BOTON, clase === c ? 'bg-[#ffc000] border-[#ffc000] text-black' : 'border-gray-300 dark:border-gray-700']" :data-clase="c" @click="clase = c">{{ x }} ({{ cuantas(c) }})</button>
              <el-button v-if="d.puede_editar" type="success" :icon="Plus" class="sm:!ml-auto" :disabled="!equipos.length" data-boton="crear-acta" @click="abrirNueva">Crear acta de {{ d.clases[clase].toLowerCase() }}</el-button>
            </div>
            <p v-if="!equipos.length && d.puede_editar" class="text-sm text-amber-600 mb-2">No hay equipos de este tipo en el máster.</p>
            <p v-if="!actas.length" class="text-sm text-gray-500" data-sin-actas>Todavía no hay actas de {{ d.clases[clase].toLowerCase() }}.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
              <router-link v-for="a in actas" :key="a.id" :to="`/${quien}/actas-equipos/${a.id}`" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-3 text-sm hover:border-[#0070c0]" :data-acta="a.id">
                <span class="flex items-center justify-between gap-2"><b>{{ a.equipo_codigo }}</b>
                  <el-tag size="small" :type="SITUACIONES[a.situacion].tipo" data-situacion>{{ SITUACIONES[a.situacion].texto }}<template v-if="a.situacion === 'borrador' && a.faltan"> · faltan {{ a.faltan }}</template></el-tag>
                </span>
                <span class="block text-xs text-gray-500">{{ a.equipo_nombre }}</span>
                <span class="block text-xs text-gray-500 mt-1">N.° {{ a.numero }} · {{ fechaCorta(a.fecha) }} · {{ a.elaborado_nombre }}</span>
              </router-link>
            </div>
          </el-tab-pane>
          <el-tab-pane name="modelo" label="Lista modelo de ítems">
            <ModeloActa v-if="pestana === 'modelo'" :key="`${proyectoId}-${tipo}`" :proyecto-id="proyectoId" :tipo="tipo" :modelo="d.modelos[tipo]" :secciones="d.secciones" :puede-editar="d.puede_editar" @cambio="(v) => (cambios = v)" @guardado="(r) => (d = r)" />
          </el-tab-pane>
        </el-tabs>
      </template>
    </div>

    <el-dialog :model-value="!!nueva" :title="`Crear acta de ${d?.clases[nueva?.clase]?.toLowerCase() ?? ''}`" width="min(440px, 94vw)" append-to-body @close="nueva = null">
      <el-form v-if="nueva" label-position="top" data-form="acta" @submit.prevent>
        <el-form-item label="Equipo" :error="errores.equipo_id?.[0]">
          <el-select v-model="nueva.equipo_id" filterable placeholder="Elige el equipo" class="w-full" data-campo="equipo">
            <el-option v-for="e in equipos" :key="e.id" :value="e.id" :label="`${e.codigo} — ${e.nombre}`" />
          </el-select>
        </el-form-item>
        <el-form-item :label="`Fecha de ${d.clases[nueva.clase].toLowerCase()}`" :error="errores.fecha?.[0]">
          <el-date-picker v-model="nueva.fecha" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" class="!w-full" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button :disabled="creando" @click="nueva = null">Cancelar</el-button>
        <el-button type="success" :loading="creando" data-boton="guardar-nueva" @click="crear">Crear y llenar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
