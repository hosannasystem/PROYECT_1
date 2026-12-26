<script setup>
import { horas } from '@/utils/partesEquipos'
import { hora12 } from '@/utils/engrasesEquipos'

/** Los puntos de engrase de una hoja, como en la hoja modelo (solo leer). */
defineProps({ hoja: { type: Object, required: true } })
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1.5'
</script>

<template>
  <div class="overflow-x-auto">
    <table class="w-full min-w-[820px] border-collapse text-xs sm:text-sm" data-tabla-engrase>
      <thead><tr><th v-for="t in ['CÓD. MATERIAL', 'MATERIALES', 'U.M.', 'CANTIDAD', 'DESCRIPCIÓN DEL TRABAJO', 'HRS. INICIO', 'HRS. FINAL', 'DURACIÓN', hoja.tipo === 'pesado' ? 'HORÓMETRO' : 'KM']" :key="t" class="bg-black text-white px-2 py-1.5 text-left font-medium">{{ t }}</th></tr></thead>
      <tbody>
        <tr v-for="(i, n) in hoja.items" :key="n">
          <td :class="CELDA">{{ i.material_codigo }}</td><td :class="CELDA">{{ i.material }}</td><td :class="CELDA">{{ i.unidad }}</td><td :class="CELDA" class="text-right">{{ i.cantidad }}</td><td :class="CELDA">{{ i.descripcion }}</td>
          <td :class="CELDA" class="whitespace-nowrap">{{ hora12(i.hora_inicio) }}</td><td :class="CELDA" class="whitespace-nowrap">{{ hora12(i.hora_final) }}</td><td :class="[CELDA, i.minutos > 720 ? 'text-amber-600 font-semibold' : '']" class="whitespace-nowrap">{{ horas(i.minutos) }} h</td><td :class="CELDA" class="text-right">{{ i.lectura }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
