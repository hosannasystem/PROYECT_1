<script setup>
import { ref, computed, watch } from 'vue'
import { fechaHora } from '@/utils/requerimiento'

/** «Soluciones de hoja de parada»: qué hizo el área de equipos con cada ítem. Emite guardar([{ item_id, solucion }]) con lo que cambió. */
const props = defineProps({
  parada: { type: Object, required: true },
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
})
const emit = defineEmits(['guardar', 'cambio'])
const textos = ref({})
const leer = () => (textos.value = Object.fromEntries(props.parada.items.map((x) => [x.id, x.solucion || ''])))
watch(() => props.parada, leer, { immediate: true })
const cambios = computed(() => props.parada.items.filter((x) => (textos.value[x.id] || '').trim() !== (x.solucion || '')).map((x) => ({ item_id: x.id, solucion: textos.value[x.id] })))
watch(cambios, (c) => emit('cambio', c.length > 0))
// En una hoja aprobada se agregan las que faltan; las que ya están no cambian.
const fija = (x) => props.parada.situacion === 'aprobado' && !!x.solucion
</script>

<template>
  <section class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-3" data-soluciones>
    <h3 class="font-semibold text-[#00803c] dark:text-green-400">Soluciones</h3>
    <p class="text-xs text-gray-500">Escribe qué se hizo con cada ítem. Queda con tu nombre y la hora.</p>
    <p v-if="!parada.items.length" class="text-sm text-gray-400">El operador todavía no anotó qué tiene el equipo.</p>
    <div v-for="(x, i) in parada.items" :key="x.id">
      <div class="text-sm font-medium mb-1 break-words">{{ i + 1 }}. {{ x.descripcion }}</div>
      <el-input v-model="textos[x.id]" type="textarea" autosize maxlength="500" :disabled="fija(x)" placeholder="SE CAMBIÓ LA LLANTA" :data-campo="`solucion-${i + 1}`" />
      <div v-if="errores[`soluciones.${x.id}`]" class="text-xs text-red-500 mt-1" data-error>{{ errores[`soluciones.${x.id}`][0] }}</div>
      <div v-if="x.solucion" class="text-xs text-gray-500 mt-1">{{ x.solucion_nombre }}, {{ fechaHora(x.solucion_en).texto }}</div>
    </div>
    <el-button v-if="parada.items.length" type="success" :loading="guardando" :disabled="!cambios.length" data-boton="guardar-soluciones" @click="emit('guardar', cambios)">Guardar soluciones</el-button>
  </section>
</template>
