<script setup>
import { ref, watch } from 'vue'
import CampoParte from '@/components/equipos/CampoParte.vue'
import { MOTIVOS } from '@/utils/paradasEquipos'

/** Por qué se paró el equipo: uno o varios; si es otro, cuál. */
const props = defineProps({ errores: { type: Object, default: () => ({}) } })
const motivos = defineModel({ type: Array, required: true })
const detalle = defineModel('detalle', { type: String, default: '' })
const cambiar = (m) => (motivos.value = motivos.value.includes(m) ? motivos.value.filter((x) => x !== m) : [...motivos.value, m])
// El aviso rojo se va apenas marca uno.
const corregido = ref(false)
watch(() => props.errores, () => (corregido.value = false))
watch(motivos, () => (corregido.value = true))
</script>

<template>
  <div class="space-y-2">
    <div class="grid grid-cols-2 gap-2">
      <button v-for="[m, t] in MOTIVOS" :key="m" type="button" class="rounded-lg border px-2 py-2.5 text-sm font-medium" :class="motivos.includes(m) ? 'bg-[#00b0f0] border-[#00b0f0] text-white' : 'border-gray-300 dark:border-gray-700'" :aria-pressed="motivos.includes(m)" :data-motivo="m" @click="cambiar(m)">{{ motivos.includes(m) ? '✓ ' : '' }}{{ t }}</button>
    </div>
    <div v-if="errores.motivos && !corregido" class="text-xs text-red-500" data-error>{{ errores.motivos[0] }}</div>
    <CampoParte v-if="motivos.includes('otro')" v-model="detalle" etiqueta="¿CUÁL ES EL OTRO MOTIVO?" campo="motivo-detalle" :error="errores.motivo_detalle?.[0]" />
  </div>
</template>
