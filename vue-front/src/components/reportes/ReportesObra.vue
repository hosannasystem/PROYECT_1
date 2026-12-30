<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import ReporteGastos from './ReporteGastos.vue'
import ReporteValorizado from './ReporteValorizado.vue'
import ReportePersonal from './ReportePersonal.vue'
import { opcionesReportes } from '@/api/reportesObra'
import { nombreProyecto } from '@/utils/presupuesto'

/** «Reportes» de una obra entre dos fechas. quien: 'empleado' | 'staff'. */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const elegido = ref('gastos')
const REPORTES = {
  gastos: { texto: 'Gastos', titulo: 'Reporte de gastos', que: 'Lo gastado en la obra entre dos fechas. Todo sin IGV.', vista: ReporteGastos },
  valorizado: { texto: 'Valorizado', titulo: 'Reporte de lo valorizado', que: 'Las valorizaciones que cierran entre dos fechas, contra lo programado y lo gastado. Sin IGV.', vista: ReporteValorizado },
  personal: { texto: 'Personal', titulo: 'Reporte del personal', que: 'Quiénes trabajaron entre dos fechas, su asistencia, sus horas y lo que costaron.', vista: ReportePersonal },
}
const cargando = ref(true)
const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value))
/** Los de la obra elegida; sin elegir, los que ve en alguna. */
const suyos = computed(() => Object.keys(REPORTES).filter((k) => (proyecto.value ? [proyecto.value] : proyectos.value).some((p) => p.reportes.includes(k))))
const cual = computed({ get: () => (suyos.value.includes(elegido.value) ? elegido.value : suyos.value[0] || 'gastos'), set: (k) => (elegido.value = k) })
onMounted(async () => {
  try {
    proyectos.value = (await opcionesReportes(props.quien)).proyectos
    if (proyectos.value.length === 1) proyectoId.value = proyectos.value[0].id
    else if (proyectos.value.filter((p) => p.reportes.includes('gastos')).length === 1) proyectoId.value = proyectos.value.find((p) => p.reportes.includes('gastos')).id
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">{{ REPORTES[cual].titulo }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ REPORTES[cual].que }}</p>
      </div>
      <el-select v-model="proyectoId" filterable placeholder="Elige el proyecto" class="!w-96 max-w-full" data-proyecto>
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
    </div>
    <el-radio-group v-if="suyos.length > 1" v-model="cual" class="mb-4" data-cual-reporte>
      <el-radio-button v-for="k in suyos" :key="k" :value="k" :data-reporte="k">{{ REPORTES[k].texto }}</el-radio-button>
    </el-radio-group>
    <component :is="REPORTES[cual].vista" v-if="proyecto" :quien="quien" :proyecto="proyecto" />
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige un proyecto' : 'Todavía no hay proyectos'" />
  </div>
</template>
