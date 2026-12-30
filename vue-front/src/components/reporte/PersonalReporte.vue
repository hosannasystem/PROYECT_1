<script setup>
import { computed } from 'vue'
import { Delete, Right } from '@element-plus/icons-vue'
import { numeroS10 } from '@/utils/presupuesto'
import { horasPersona } from '@/utils/reporteDiario'

/** Los trabajadores de un cargo en una partida, con sus horas. Opcional. */
const props = defineProps({
  gente: { type: Array, required: true }, // [{ trabajador_id, nombre, horas }]: al llenar, la de DiaReporte
  cargo: { type: String, required: true },
  lista: { type: Array, default: () => [] },
  avisos: { type: Object, default: () => ({}) }, // id del trabajador => aviso
  reparto: { type: Object, default: () => ({}) }, // id del trabajador => lo que ya tiene en el día
  edita: { type: Boolean, default: false },
})
const emit = defineEmits(['cambio', 'pasar'])
const suCargo = (t) => (t.cargo || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().trim() === props.cargo.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().trim()
/** Primero los de ese cargo. */
const porAgregar = computed(() => {
  const libres = props.lista.filter((t) => !props.gente.some((g) => g.trabajador_id === t.id))
  return [...libres.filter(suCargo), ...libres.filter((t) => !suCargo(t))]
})
/** Lo que ya tiene en el día: «2 h en 1.03, le quedan 6 h». */
function suDia(t) {
  const { puestos, total, quedan } = props.reparto[t.id]
  if (t.tareo && !t.tareo.asistio) return `En el tareo: ${t.tareo.letra}`
  const lleva = total ? `${total} h en ${[...new Set(puestos.map((x) => x.item)), ...(Number(t.otras_horas) ? ['otra obra'] : [])].join(', ')}` : ''
  if (quedan === null) return lleva
  const libre = quedan > 0 ? `${lleva ? 'le quedan' : 'tiene'} ${quedan} h` : 'sin horas libres'
  return lleva ? `${lleva}, ${libre}` : libre
}
/** Si ya tiene horas en otro sitio, se proponen las que le quedan de su tareo. */
function agregar(id) {
  const { total, quedan } = props.reparto[id]
  props.gente.push({ trabajador_id: id, nombre: props.lista.find((t) => t.id === id).nombre, horas: total && quedan > 0 ? String(quedan) : '' })
  emit('cambio')
}
function quitar(i) {
  props.gente.splice(i, 1)
  emit('cambio')
}
</script>

<template>
  <div class="mt-1" :data-personal="cargo">
    <div v-for="(g, i) in gente" :key="g.trabajador_id" class="mb-1">
      <div class="flex items-center gap-2 pl-3">
        <span class="min-w-0 flex-1">{{ g.nombre }}</span>
        <template v-if="edita">
          <el-input v-model="g.horas" size="small" inputmode="decimal" maxlength="5" placeholder="Horas" class="derecha !w-20 shrink-0" :class="{ 'con-error': Number.isNaN(horasPersona(g.horas)) }" :data-horas-persona="g.nombre" @input="emit('cambio')" />
          <el-button link type="danger" size="small" :icon="Delete" :aria-label="`Quitar a ${g.nombre}`" @click="quitar(i)" />
        </template>
        <span v-else class="shrink-0">{{ numeroS10(g.horas) }} h</span>
      </div>
      <el-button v-if="edita" link type="primary" size="small" :icon="Right" class="ml-3" :data-pasar="g.nombre" @click="emit('pasar', g)">Pasar a otra partida</el-button>
      <div v-if="avisos[g.trabajador_id]" class="pl-3 text-xs text-amber-600 dark:text-amber-400" :data-aviso-persona="g.nombre">{{ avisos[g.trabajador_id] }}</div>
    </div>
    <el-select v-if="edita" :model-value="null" filterable size="small" placeholder="+ Agregar personal" no-data-text="No hay más personal registrado en esta obra" class="max-w-80" :data-agregar-personal="cargo" @change="agregar">
      <el-option v-for="t in porAgregar" :key="t.id" :value="t.id" :label="`${t.nombre} (${t.cargo || 'sin cargo'})`">
        {{ t.nombre }} ({{ t.cargo || 'sin cargo' }})<span v-if="suDia(t)" class="ml-2 text-xs text-gray-500" :data-su-dia="t.nombre">{{ suDia(t) }}</span>
      </el-option>
    </el-select>
  </div>
</template>

<style scoped>
.derecha :deep(input) { text-align: right; }
.con-error :deep(.el-input__wrapper) { box-shadow: 0 0 0 1px var(--el-color-danger) inset; }
</style>
