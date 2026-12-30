<script setup>
/** «¿A qué actividad va?»: una o varias de las que designó Control de proyecto al equipo (o de toda la obra, si no designó ninguna). */
defineProps({
  opciones: { type: Array, required: true },
  designadas: { type: Boolean, default: false }, // ¿son las del equipo?
  error: { type: String, default: '' },
})
const elegidas = defineModel({ type: Array, default: () => [] })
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
  </div>
</template>
