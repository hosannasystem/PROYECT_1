<script setup>
import { ref, watch, computed } from 'vue'
import { ElMessage } from 'element-plus'

/** DESDE y HASTA de un reporte, con atajos. Emite `cambio` con { desde, hasta }; vacío es toda la obra. */
const props = defineProps({ desde: { type: String, default: '' }, hasta: { type: String, default: '' } })
const emit = defineEmits(['cambio'])
const de = ref('')
const a = ref('')
watch(() => [props.desde, props.hasta], ([d, h]) => ([de.value, a.value] = [d, h]), { immediate: true })

const hoy = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Lima' }).format(new Date())
/** El primer y el último día de un mes; n: -1 es el mes pasado. */
function mes(n) {
  const [y, m] = hoy().split('-').map(Number)
  const dia = (d) => d.toISOString().slice(0, 10)
  return { desde: dia(new Date(Date.UTC(y, m - 1 + n, 1))), hasta: dia(new Date(Date.UTC(y, m + n, 0))) }
}
const ATAJOS = [
  { clave: 'todo', texto: 'Toda la obra', fechas: () => ({}) },
  { clave: 'mes', texto: 'Este mes', fechas: () => mes(0) },
  { clave: 'pasado', texto: 'Mes pasado', fechas: () => mes(-1) },
]
const cambiadas = computed(() => de.value !== props.desde || a.value !== props.hasta)
function ver() {
  if (!de.value || !a.value) return ElMessage.warning('Elige las fechas DESDE y HASTA.')
  if (a.value < de.value) return ElMessage.warning('HASTA no puede ser antes que DESDE.')
  emit('cambio', { desde: de.value, hasta: a.value })
}
</script>

<template>
  <div class="flex flex-wrap items-end gap-2" data-fechas-reporte>
    <label class="text-xs text-gray-500" data-desde>DESDE<br /><el-date-picker v-model="de" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-36" /></label>
    <label class="text-xs text-gray-500" data-hasta>HASTA<br /><el-date-picker v-model="a" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-36" /></label>
    <el-button type="primary" :plain="!cambiadas" data-ver-fechas @click="ver">Ver</el-button>
    <el-button v-for="x in ATAJOS" :key="x.clave" class="!ml-0" :data-atajo="x.clave" @click="emit('cambio', x.fechas())">{{ x.texto }}</el-button>
  </div>
</template>
