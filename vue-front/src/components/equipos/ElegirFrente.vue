<script setup>
import { computed } from 'vue'

/** «¿A qué actividad va?»: una o varias de las que designó Control de proyecto al equipo (o de toda la obra, si no designó ninguna), y cuántas horas por día en cada una. */
defineProps({
  opciones: { type: Array, required: true },
  designadas: { type: Boolean, default: false }, // ¿son las del equipo?
  error: { type: String, default: '' },
  errorHoras: { type: String, default: '' },
})
const elegidas = defineModel({ type: Array, default: () => [] })
const horas = defineModel('horas', { type: Object, default: () => ({}) }) // { [id]: '8' }
const suma = computed(() => Math.round(elegidas.value.reduce((s, id) => s + (Number(horas.value[id]) || 0), 0) * 100) / 100)
</script>

<template>
  <div data-elegir-frente>
    <label class="block text-sm mb-1">¿A qué actividad va? <span class="text-gray-400">(opcional)</span></label>
    <el-select v-if="opciones.length" v-model="elegidas" multiple filterable placeholder="Elige una o varias" class="w-full" data-campo="actividades">
      <el-option v-for="o in opciones" :key="o.id" :value="o.id" :label="`${o.codigo} ${o.nombre}`" />
    </el-select>
    <p class="text-xs text-gray-500 mt-1">
      {{ !opciones.length ? 'Control de proyecto no tiene actividades en ejecución hoy.' : designadas ? 'Son las que Control de proyecto designó a este equipo.' : 'Control de proyecto no designó ninguna vigente a este equipo: salen todas las de la obra.' }}
    </p>
    <div v-if="error" class="text-xs text-red-500 mt-1" data-error>{{ error }}</div>
    <div v-if="elegidas.length" class="mt-3 space-y-2" data-horas-frente>
      <div class="text-sm">Horas asignadas por día <span class="text-gray-400">(opcional)</span></div>
      <div v-for="o in opciones.filter((x) => elegidas.includes(x.id))" :key="o.id" class="flex items-center gap-2 text-sm">
        <span class="flex-1 min-w-0 truncate" :title="o.nombre"><b>{{ o.codigo }}</b> {{ o.nombre }}<span v-if="o.horas_control" class="block text-xs text-gray-500" data-control>Control de proyecto asignó {{ o.horas_control }} h por día</span></span>
        <el-input :model-value="horas[o.id] ?? ''" class="!w-20" inputmode="decimal" maxlength="5" placeholder="8" :data-horas="o.codigo" @update:model-value="(v) => (horas = { ...horas, [o.id]: v })" /> h
      </div>
      <div v-if="elegidas.length > 1 && suma" class="text-xs text-gray-500 text-right">Suman {{ suma }} h por día</div>
      <div v-if="errorHoras" class="text-xs text-red-500" data-error>{{ errorHoras }}</div>
    </div>
  </div>
</template>
