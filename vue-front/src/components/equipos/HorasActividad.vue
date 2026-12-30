<script setup>
import { fechaCorta } from '@/utils/requerimiento'

/** Detalle de una actividad: qué equipo trabajó en ella cada día, con sus horas asignadas y trabajadas. */
defineProps({ actividad: { type: Object, required: true }, horas: { type: Object, required: true } })
defineEmits(['cerrar'])
const h = (n) => (n === null || n === undefined ? '—' : `${n} h`)
const dif = (p) => (p.asignadas === null || p.trabajadas === null ? null : Math.round((p.trabajadas - p.asignadas) * 100) / 100)
const color = (n) => (n < 0 ? 'text-red-600' : n > 0 ? 'text-green-700 dark:text-green-400' : '')
const signo = (n) => (n > 0 ? `+${h(n)}` : h(n))
</script>

<template>
  <el-dialog :model-value="true" :title="`Horas de ${actividad.codigo}`" width="min(1000px, 96vw)" append-to-body @close="$emit('cerrar')">
    <p class="mb-3 text-sm">{{ actividad.nombre }}</p>
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
      <table class="w-full min-w-[820px] text-sm" data-tabla="horas-actividad">
        <thead class="bg-[#1f7a4d] text-white text-left">
          <tr><th v-for="c in ['FECHA', 'PARTE', 'EQUIPO', 'OPERADOR', 'ASIGNADAS', 'TRABAJADAS', 'DIFERENCIA', 'TIEMPO MUERTO', 'APROBACIÓN']" :key="c" class="px-3 py-2">{{ c }}</th></tr>
        </thead>
        <tbody>
          <tr v-for="p in horas.partes" :key="p.numero" class="border-t border-gray-100 dark:border-gray-800 align-top" :data-parte="p.numero">
            <td class="px-3 py-2 whitespace-nowrap">{{ fechaCorta(p.fecha) }}<div class="text-xs text-gray-500">{{ p.turno }}</div></td>
            <td class="px-3 py-2">N.º {{ p.numero }}</td>
            <td class="px-3 py-2"><b>{{ p.codigo }}</b><div class="text-xs text-gray-500">{{ p.equipo }}</div></td>
            <td class="px-3 py-2">{{ p.operador }}</td>
            <td class="px-3 py-2">{{ h(p.asignadas) }}</td>
            <td class="px-3 py-2 font-semibold">{{ h(p.trabajadas) }}<div v-if="p.trabajadas === null" class="text-xs font-normal text-amber-600">{{ p.por_repartir === null ? 'El operador no anotó las horas' : `${p.por_repartir} h entre varias actividades: el operador no anotó cuántas en cada una` }}</div></td>
            <td class="px-3 py-2" :class="color(dif(p))">{{ signo(dif(p)) }}</td>
            <td class="px-3 py-2 text-xs">
              <div v-if="p.muerto">{{ p.muerto }} h con motor encendido</div>
              <div v-if="p.apagado">{{ p.apagado }} h {{ p.horometro === null ? '' : 'con motor apagado' }}</div>
              <span v-if="!p.muerto && !p.apagado" class="text-gray-400">Ninguno</span>
            </td>
            <td class="px-3 py-2"><el-tag size="small" :type="p.aprobado ? 'success' : 'warning'">{{ p.situacion }}</el-tag></td>
          </tr>
        </tbody>
        <tfoot class="border-t-2 border-gray-300 dark:border-gray-600 font-semibold">
          <tr><td colspan="4" class="px-3 py-2">TOTAL</td><td class="px-3 py-2">{{ h(horas.asignadas) }}</td><td class="px-3 py-2">{{ h(horas.trabajadas) }}</td><td class="px-3 py-2" :class="color(horas.diferencia)">{{ signo(horas.diferencia) }}</td><td colspan="2"></td></tr>
        </tfoot>
      </table>
    </div>
    <p class="mt-3 text-xs text-gray-500">Trabajadas: las que anotó el operador en la actividad o, si no anotó, el horómetro del parte menos el tiempo muerto con el motor encendido. Solo cuentan los partes ya terminados por el operador.</p>
  </el-dialog>
</template>
