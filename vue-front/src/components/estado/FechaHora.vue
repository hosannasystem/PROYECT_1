<script setup>
import { ref, watch } from 'vue'

/**
 * Fecha y hora para el celular: usa los selectores del propio teléfono. El
 * valor es «2026-12-24 10:30»; mientras falta una de las dos queda a medias
 * («2026-12-24 »). «Ahora» pone la hora de este momento en Perú.
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  etiqueta: { type: String, required: true },
  error: { type: String, default: '' },
  min: { type: String, default: undefined },
  max: { type: String, default: undefined },
})
const emit = defineEmits(['update:modelValue'])

// Se guardan aquí las dos partes: si cambian a la vez, ninguna pisa a la otra.
const fecha = ref('')
const hora = ref('')
watch(() => props.modelValue, (v) => { [fecha.value = '', hora.value = ''] = v.split(' ') }, { immediate: true })
const avisar = () => emit('update:modelValue', `${fecha.value} ${hora.value}`)
function ahora() {
  emit('update:modelValue', new Date().toLocaleString('sv-SE', { timeZone: 'America/Lima' }).slice(0, 16))
}
const CASILLA = 'w-full min-w-0 h-11 rounded-lg border bg-white dark:bg-gray-800 px-2 text-base focus:outline-none focus:ring-2 focus:ring-brand-primary/40'
</script>

<template>
  <div>
    <div class="flex items-center justify-between mb-1">
      <span class="text-sm font-semibold">{{ etiqueta }}</span>
      <button type="button" class="text-sm text-brand-primary underline px-2 py-1" data-ahora @click="ahora">Ahora</button>
    </div>
    <div class="grid grid-cols-2 gap-2">
      <input v-model="fecha" type="date" @input="avisar" :min="min" :max="max" :aria-label="`${etiqueta}: fecha`" :class="[CASILLA, error ? 'border-red-500' : 'border-gray-300 dark:border-gray-600']" data-fecha />
      <input v-model="hora" type="time" @input="avisar" :aria-label="`${etiqueta}: hora`" :class="[CASILLA, error ? 'border-red-500' : 'border-gray-300 dark:border-gray-600']" data-hora />
    </div>
    <div v-if="error" class="text-xs text-red-500 mt-1" data-error>{{ error }}</div>
  </div>
</template>
