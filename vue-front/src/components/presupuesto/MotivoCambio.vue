<script setup>
// Motivo (obligatorio) y número del documento de referencia de un cambio del presupuesto con la base fijada.
const motivo = defineModel('motivo', { type: String, default: '' })
const documento = defineModel('documento', { type: String, default: '' })
</script>

<template>
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm" data-motivo-cambio>
    <label class="sm:col-span-2">
      <span class="block mb-1">Motivo del cambio <b class="text-red-600">*</b></span>
      <el-input v-model="motivo" maxlength="500" placeholder="Ej. Se cambió el alcance de la partida" data-campo="motivo" />
    </label>
    <label>
      <span class="block mb-1">N.º de documento (opcional)</span>
      <el-input v-model="documento" maxlength="60" placeholder="Ej. 125-2026" data-campo="documento" />
    </label>
  </div>
</template>
