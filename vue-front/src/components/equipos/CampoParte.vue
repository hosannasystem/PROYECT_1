<script setup>
import { ref, watch } from 'vue'

/** Casilla del parte diario. El aviso rojo se va apenas se corrige. */
const props = defineProps({
  etiqueta: { type: String, required: true },
  error: { type: String, default: '' },
  numerico: { type: Boolean, default: false },
  tipo: { type: String, default: 'text' },
  largo: { type: Number, default: 200 },
  ejemplo: { type: String, default: '' },
  campo: { type: String, required: true },
})
const valor = defineModel({ type: [String, Number], default: '' })
const corregido = ref(false)
watch(() => props.error, () => (corregido.value = false))
watch(valor, () => (corregido.value = true))
</script>

<template>
  <label class="block">
    <span class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ etiqueta }}</span>
    <input
      v-model="valor"
      :type="tipo"
      :inputmode="numerico ? 'decimal' : undefined"
      :maxlength="tipo === 'date' ? undefined : largo"
      :placeholder="ejemplo"
      autocomplete="off"
      class="w-full min-w-0 rounded-lg border bg-white dark:bg-gray-900 px-3 py-2 text-sm placeholder:text-gray-400"
      :class="error && !corregido ? 'border-red-500' : 'border-gray-300 dark:border-gray-700'"
      :data-campo="campo"
    />
    <span v-if="error && !corregido" class="block text-xs text-red-500 mt-1" data-error>{{ error }}</span>
  </label>
</template>
