<script setup>
import { fechaCorta } from '@/utils/requerimiento'

/** El cuadro de habitaciones: el número y, debajo, quién duerme. Solo para ver. */
defineProps({
  cuartos: { type: Array, required: true }, // [{ numero, tipo_nombre, personas: [{ nombre }], pedido?, obra?, desde?, hasta? }]
  vacio: { type: String, default: 'El hotel todavía no escribe las habitaciones.' },
})
</script>

<template>
  <div v-if="cuartos.length" class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4" data-cuadro-habitaciones>
    <div v-for="c in cuartos" :key="`${c.pedido}-${c.numero}`" class="overflow-hidden rounded border border-slate-300 text-sm dark:border-gray-600" :data-cuarto="c.numero">
      <div class="flex items-baseline justify-between bg-[#002060] px-2 py-1 text-white"><b class="text-base">{{ c.numero }}</b><span class="text-[10px]">{{ c.tipo_nombre }}</span></div>
      <div class="px-2 py-1 leading-tight">
        <div v-for="x in c.personas" :key="x.clave">{{ x.nombre }}</div>
        <div v-if="!c.personas.length" class="text-gray-400">Sin nombres</div>
        <div v-if="c.pedido" class="mt-1 text-[11px] text-gray-500">{{ c.pedido }} · {{ c.obra }}<br>{{ fechaCorta(c.desde) }} al {{ fechaCorta(c.hasta) }}</div>
      </div>
    </div>
  </div>
  <p v-else class="text-sm text-gray-500" data-cuadro-vacio>{{ vacio }}</p>
</template>
