<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import PlanillaQuincenal from './PlanillaQuincenal.vue'
import PlanillaMensual from './PlanillaMensual.vue'
import { opcionesPlanilla } from '@/api/planillas'

/** «Planillas» de una obra: la quincenal de construcción civil y, para el administrador corporativo y el gerente, la mensual del régimen general. */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const opciones = ref(null)
const proyectoId = ref(null)
const cual = ref('civil') // civil | general
const proyecto = computed(() => opciones.value?.proyectos.find((p) => p.id === proyectoId.value))

onMounted(async () => {
  try {
    opciones.value = await opcionesPlanilla(props.quien)
    if (opciones.value.proyectos.length === 1) proyectoId.value = opciones.value.proyectos[0].id
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  }
})
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Planillas</h2>
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-80 max-w-full" data-proyecto>
        <el-option v-for="p in opciones?.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
      </el-select>
    </div>
    <template v-if="proyecto">
      <el-radio-group v-if="opciones.mensual" v-model="cual" class="mb-4" data-cual-planilla>
        <el-radio-button value="civil">Construcción civil (quincenal)</el-radio-button>
        <el-radio-button value="general">Régimen general (mensual)</el-radio-button>
      </el-radio-group>
      <PlanillaMensual v-if="cual === 'general'" :quien="quien" :proyecto="proyecto" />
      <PlanillaQuincenal v-else :quien="quien" :proyecto="proyecto" />
    </template>
    <el-empty v-else-if="opciones" :description="opciones.proyectos.length ? 'Elige una obra' : 'No tienes obras'" />
  </div>
</template>
