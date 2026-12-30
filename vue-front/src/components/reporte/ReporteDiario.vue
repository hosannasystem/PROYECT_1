<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, EditPen, Message, View } from '@element-plus/icons-vue'
import DiaReporte from './DiaReporte.vue'
import CorreosReporte from './CorreosReporte.vue'
import RegularizarReportes from './RegularizarReportes.vue'
import { opcionesReportes, mesReportes, descargarResumenMes } from '@/api/reportesDiarios'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { nombreProyecto } from '@/utils/presupuesto'
import { ESTADOS_REPORTE, fechaConDia } from '@/utils/reporteDiario'
import { useAuthStore } from '@/stores/AuthStore'

/** «Reporte diario»: los días de la obra, mes por mes, y al elegir uno se abre. */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const authStore = useAuthStore()
const proyectos = ref([])
const proyectoId = ref(null)
const hoy = ref('')
const mes = ref('')
const datos = ref(null)
const dia = ref(null)
const cargando = ref(false)
const bajando = ref(false)
const correos = ref(false)
const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value))
const deHoy = computed(() => datos.value?.dias.find((d) => d.fecha === hoy.value))

onMounted(async () => {
  cargando.value = true
  try {
    const r = await opcionesReportes(props.quien)
    proyectos.value = r.proyectos
    hoy.value = r.hoy
    mes.value = r.hoy.slice(0, 7)
    const listas = r.proyectos.filter((p) => p.listo)
    if (r.proyectos.length === 1 || listas.length === 1) {
      proyectoId.value = (listas[0] || r.proyectos[0]).id
      await cargar()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  } finally {
    cargando.value = false
  }
})
async function cargar() {
  if (!proyectoId.value) return
  const cual = `${proyectoId.value} ${mes.value}`
  cargando.value = true
  try {
    const r = await mesReportes(props.quien, proyectoId.value, mes.value)
    if (cual === `${proyectoId.value} ${mes.value}`) datos.value = r
  } catch (e) {
    datos.value = null
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los reportes.')
  } finally {
    cargando.value = false
  }
}
async function descargarMes() {
  bajando.value = true
  try {
    descargarArchivo(await descargarResumenMes(props.quien, proyectoId.value, mes.value), `reporte-diario-${proyecto.value.codigo}-resumen-${mes.value}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = false
  }
}
/** Cambiaron varios días: la lista y el aviso del menú. */
function recargar() {
  cargar()
  authStore.fetchUser().catch(() => {})
}
/** Se abrió: muestra el mes de su primer día. */
function abierta(desde) {
  mes.value = desde.slice(0, 7)
  cargar()
}
function volver() {
  dia.value = null
  cargar()
}
</script>

<template>
  <DiaReporte v-if="dia" :key="`${proyectoId}-${dia}`" :quien="quien" :proyecto="proyecto" :fecha="dia" @volver="volver" />
  <div v-else v-loading="cargando" class="min-h-60">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">{{ quien === 'empleado' && authStore.empleado?.llena_reporte_diario ? 'Realizar reporte' : 'Reporte diario' }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo que se hizo cada día según el cronograma. Lo llena Producción y lo revisa Control de proyecto.</p>
      </div>
      <div class="flex max-w-full flex-wrap items-center gap-2">
      <el-button v-if="quien === 'staff' && proyecto" :icon="Message" data-boton="correos" @click="correos = true">Correos</el-button>
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-96 max-w-full" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
      </div>
    </div>
    <CorreosReporte v-if="quien === 'staff' && proyecto" v-model="correos" :proyecto-id="proyecto.id" :obra="nombreProyecto(proyecto)" />
    <template v-if="proyecto">
      <el-alert v-if="!proyecto.listo" type="warning" show-icon :closable="false" title="Esta obra todavía no tiene un cronograma conforme: primero Control de proyecto lo sube y el residente le da su conformidad." data-sin-cronograma />
      <template v-else-if="datos">
        <RegularizarReportes v-if="datos.inicio" :proyecto-id="proyecto.id" :codigo="proyecto.codigo" :mes="mes" :hoy="hoy" :inicio="datos.inicio" :regularizacion="datos.regularizacion" @cambio="(r) => (datos = r)" @abierta="abierta" @recargar="recargar" />
        <div class="mb-3 flex flex-wrap items-center gap-3">
          <el-date-picker v-model="mes" type="month" value-format="YYYY-MM" format="MMMM YYYY" :clearable="false" class="!w-48" data-mes @change="cargar" />
          <el-button v-if="mes === hoy.slice(0, 7) && datos.inicio <= hoy" type="primary" :icon="deHoy?.estado ? View : EditPen" data-boton="hoy" @click="dia = hoy">Reporte de hoy</el-button>
          <el-button class="!ml-0" :icon="Download" :loading="bajando" data-boton="resumen" @click="descargarMes">Resumen del mes (Excel)</el-button>
        </div>
        <el-table :data="datos.dias" border size="small" class="cursor-pointer" data-dias @row-click="(r) => (dia = r.fecha)">
          <el-table-column label="Día" min-width="190"><template #default="{ row }">{{ fechaConDia(row.fecha) }}</template></el-table-column>
          <el-table-column label="Estado" min-width="150">
            <template #default="{ row }">
              <el-tag v-if="row.estado" :type="ESTADOS_REPORTE[row.estado].tipo">{{ ESTADOS_REPORTE[row.estado].texto }}</el-tag>
              <span v-else class="text-gray-400">Sin reporte</span>
              <span v-if="!row.se_trabaja" class="ml-2 text-xs text-gray-500">(no laborable)</span>
              <span v-if="row.regulariza && row.estado !== 'aprobado' && (row.se_trabaja || row.estado)" class="ml-2 text-xs text-amber-600 dark:text-amber-400" data-por-regularizar>por regularizar</span>
            </template>
          </el-table-column>
          <el-table-column label="Partidas" width="90" align="right"><template #default="{ row }">{{ row.estado ? row.partidas : '' }}</template></el-table-column>
          <el-table-column label="Llenó" prop="llenado_nombre" min-width="160" show-overflow-tooltip />
          <el-table-column label="Revisó" prop="revisado_nombre" min-width="160" show-overflow-tooltip />
          <el-table-column width="80" align="center"><template #default="{ row }"><el-button link type="primary" :data-abrir="row.fecha" @click.stop="dia = row.fecha">Abrir</el-button></template></el-table-column>
          <template #empty>{{ datos.inicio > hoy ? `La obra empieza el ${fechaConDia(datos.inicio)}.` : 'No hay días de trabajo en este mes.' }}</template>
        </el-table>
      </template>
    </template>
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige una obra' : 'No tienes obras'" />
  </div>
</template>
