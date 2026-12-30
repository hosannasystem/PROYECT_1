<script setup>
import { computed } from 'vue'
import { numeroS10 } from '@/utils/presupuesto'
import { horasPersona } from '@/utils/reporteDiario'

/** Una fila por trabajador: en qué partidas estuvo y cuánto de su tareo falta repartir. */
const props = defineProps({
  lista: { type: Array, required: true },
  reparto: { type: Object, required: true }, // de repartoPersonal
  avisos: { type: Object, default: () => ({}) },
  adicional: { type: Boolean, default: false }, // su lista trae también a los de la obra principal
})
const DE_PARTIDAS = /^(OPERARIO|OFICIAL|PE[OÓ]N)$/i
/** Los que están en alguna partida y, para que no se olviden, los obreros que asistieron y no están en ninguna. */
const filas = computed(() => props.lista.map((t) => ({ ...t, ...props.reparto[t.id] }))
  .filter((t) => t.puestos.length || (!props.adicional && t.quedan > 0 && DE_PARTIDAS.test((t.cargo || '').trim()))))
</script>

<template>
  <div v-if="filas.length" class="mt-4" data-personal-dia>
    <h3 class="mb-1 text-sm font-semibold">Personal del día</h3>
    <p class="mb-2 text-sm text-gray-600 dark:text-gray-300">Las horas de cada trabajador en todas las partidas, contra las de su tareo.</p>
    <el-table :data="filas" row-key="id" border size="small">
      <el-table-column label="Trabajador" min-width="220">
        <template #default="{ row }">
          {{ row.nombre }} <span class="text-xs text-gray-500">{{ row.cargo || 'sin cargo' }}</span>
          <div v-if="avisos[row.id]" class="text-xs text-amber-600 dark:text-amber-400">{{ avisos[row.id] }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Partidas" min-width="280">
        <template #default="{ row }">
          <div v-for="(x, i) in row.puestos" :key="i">{{ x.item }} <span class="text-xs text-gray-500">{{ x.cargo }}</span>: {{ horasPersona(x.horas) > 0 ? `${numeroS10(x.horas)} h` : 'sin horas' }}</div>
          <div v-if="Number(row.otras_horas)">Otra obra: {{ numeroS10(row.otras_horas) }} h</div>
          <span v-if="!row.puestos.length" class="text-amber-600 dark:text-amber-400">Sin partida</span>
        </template>
      </el-table-column>
      <el-table-column label="Total" width="90" align="right"><template #default="{ row }"><b>{{ numeroS10(row.total) }}</b></template></el-table-column>
      <el-table-column label="Tareo" width="110" align="right"><template #default="{ row }">{{ !row.tareo ? 'Sin tareo' : row.tareo.asistio ? numeroS10(row.tareo.horas) : row.tareo.letra }}</template></el-table-column>
      <el-table-column label="Por repartir" width="110" align="right"><template #default="{ row }"><span :class="{ 'text-amber-600 dark:text-amber-400': row.quedan }">{{ row.quedan === null ? '-' : numeroS10(row.quedan) }}</span></template></el-table-column>
    </el-table>
  </div>
</template>
