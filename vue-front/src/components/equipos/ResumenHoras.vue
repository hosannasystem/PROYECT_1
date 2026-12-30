<script setup>
import { computed } from 'vue'
import { filasHoras } from '@/utils/partesEquipos'

/** Horas asignadas contra trabajadas del parte diario, y el tiempo muerto. */
const props = defineProps({ horas: { type: Object, required: true }, total: { type: Number, default: null }, pesado: { type: Boolean, default: false } })
const filas = computed(() => filasHoras(props.horas, props.total, props.pesado))
</script>

<template>
  <table class="w-full border-collapse text-sm" data-resumen-horas>
    <tbody>
      <tr v-for="r in filas" :key="r.clave" :class="r.fuerte ? 'bg-sky-50 dark:bg-sky-950/40 font-semibold' : ''">
        <td class="border border-gray-200 dark:border-gray-700 px-2 py-1.5">{{ r.texto }} <span v-if="r.nota" class="block text-xs font-normal text-gray-500">{{ r.nota }}</span></td>
        <td class="border border-gray-200 dark:border-gray-700 px-2 py-1.5 w-24 text-right whitespace-nowrap" :class="r.color" :data-hora="r.clave">{{ r.valor }}</td>
      </tr>
    </tbody>
  </table>
</template>
