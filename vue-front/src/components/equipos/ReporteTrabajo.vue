<script setup>
import { fechaCorta, fechaHora } from '@/utils/requerimiento'

/** Un «reporte en trabajo» del operador, solo para leer. */
defineProps({ reporte: { type: Object, required: true } })
</script>

<template>
  <article class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 space-y-3 text-sm" :data-reporte="reporte.id">
    <div class="flex items-start justify-between gap-3">
      <div>
        <div class="font-medium">{{ reporte.equipo }} ({{ reporte.codigo }})</div>
        <div class="text-xs text-gray-500">{{ fechaCorta(reporte.fecha) }} {{ fechaHora(reporte.creado_en).hora }} · {{ reporte.operador }}</div>
      </div>
      <el-tag :type="reporte.atendido ? 'success' : 'warning'" data-estado>{{ reporte.atendido ? 'Atendido' : 'Pendiente' }}</el-tag>
    </div>
    <table class="w-full border-collapse text-xs">
      <thead><tr class="text-left text-white [&>th]:bg-[#00b0f0] [&>th]:px-2 [&>th]:py-1"><th class="w-10">ÍTEM</th><th>DESCRIPCIÓN</th><th class="w-20">U.M.</th><th class="w-20">CANTIDAD</th></tr></thead>
      <tbody><tr v-for="(x, i) in reporte.items" :key="i" class="[&>td]:border [&>td]:border-gray-200 dark:[&>td]:border-gray-700 [&>td]:px-2 [&>td]:py-1"><td>{{ i + 1 }}</td><td class="break-words">{{ x.descripcion }}</td><td>{{ x.unidad }}</td><td>{{ x.cantidad }}</td></tr></tbody>
    </table>
    <p v-if="reporte.atendido" class="text-xs text-green-700 dark:text-green-400 break-words" data-atendido>Atendió {{ reporte.atendido.nombre }}, {{ fechaHora(reporte.atendido.en).texto }}<template v-if="reporte.atendido.respuesta">: <b>{{ reporte.atendido.respuesta }}</b></template></p>
    <slot />
  </article>
</template>
