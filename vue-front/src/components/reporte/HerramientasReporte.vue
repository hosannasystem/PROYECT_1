<script setup>
import { Delete, Plus } from '@element-plus/icons-vue'
import { numeroS10 } from '@/utils/presupuesto'

/** Herramientas manuales usadas en una partida: nombre y cantidad, opcionales. */
defineProps({
  partida: { type: Object, required: true },
  escrito: { type: Object, required: true }, // lo de esta partida en DiaReporte: aquí se escribe .herramientas
  edita: { type: Boolean, default: false },
})
const emit = defineEmits(['cambio'])
</script>

<template>
  <div data-herramientas>
    <template v-if="edita">
      <div v-for="(h, i) in escrito.herramientas" :key="i" class="mb-2 flex max-w-xl items-center gap-2">
        <el-input v-model="h.nombre" size="small" maxlength="100" placeholder="Herramienta" :data-herramienta="i" @input="emit('cambio')" />
        <el-input v-model="h.cantidad" size="small" inputmode="decimal" maxlength="8" placeholder="Cantidad" class="!w-28 shrink-0" :data-cuantas="i" @input="emit('cambio')" />
        <el-button link type="danger" :icon="Delete" aria-label="Quitar" @click="escrito.herramientas.splice(i, 1), emit('cambio')" />
      </div>
      <el-button size="small" :icon="Plus" data-boton="agregar-herramienta" @click="escrito.herramientas.push({ nombre: '', cantidad: '' })">Agregar herramienta</el-button>
    </template>
    <ul v-else-if="partida.herramientas.length" class="list-disc pl-5 text-sm">
      <li v-for="h in partida.herramientas" :key="h.nombre">{{ h.nombre }}: <b>{{ numeroS10(h.cantidad) }}</b></li>
    </ul>
    <p v-else class="text-sm text-gray-500">No se escribieron herramientas.</p>
  </div>
</template>
