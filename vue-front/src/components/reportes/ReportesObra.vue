<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import ReporteGastos from './ReporteGastos.vue'
import ReporteValorizado from './ReporteValorizado.vue'
import { opcionesReportes } from '@/api/reportesObra'
import { nombreProyecto } from '@/utils/presupuesto'

/** «Reportes» de una obra entre dos fechas. quien: 'empleado' | 'staff'. */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const cual = ref('gastos')
const REPORTES = {
  gastos: { texto: 'Gastos', titulo: 'Reporte de gastos', que: 'Lo gastado en la obra entre dos fechas. Todo sin IGV.', vista: ReporteGastos },
  valorizado: { texto: 'Valorizado', titulo: 'Reporte de lo valorizado', que: 'Las valorizaciones que cierran entre dos fechas, contra lo programado y lo gastado. Sin IGV.', vista: ReporteValorizado },
}
const cargando = ref(true)
const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value))
onMounted(async () => {
  try {
    proyectos.value = (await opcionesReportes(props.quien)).proyectos
    if (proyectos.value.length === 1) proyectoId.value = proyectos.value[0].id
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
    <el-radio-group v-model="cual" class="mb-4" data-cual-reporte>
      <el-radio-button v-for="(r, k) in REPORTES" :key="k" :value="k" :data-reporte="k">{{ r.texto }}</el-radio-button>
    </el-radio-group>
    <component :is="REPORTES[cual].vista" v-if="proyecto" :quien="quien" :proyecto="proyecto" />
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige un proyecto' : 'Todavía no hay proyectos con presupuesto'" />
  </div>
</template>
