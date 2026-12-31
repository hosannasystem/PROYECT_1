<script setup>
import { computed } from 'vue'
import ConsideracionesEquipo from '@/components/equipos/ConsideracionesEquipo.vue'

/**
 * Un equipo de la valorización: sus datos, y en azul lo que se digita. Vacío,
 * vale lo del sistema (se ve en gris). Quien aprueba ve lo corregido al lado
 * de lo que decía el sistema.
 */
const f = defineModel({ type: Object, required: true })
const props = defineProps({
  e: { type: Object, required: true }, // el equipo en la hoja calculada
  k: { type: Number, required: true },
  simbolo: { type: String, required: true },
  editar: { type: Boolean, default: false },
  primera: { type: Boolean, default: false },
  errores: { type: Object, default: () => ({}) },
})
const num = (v) => (v === null || v === undefined ? '—' : Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
const datos = computed(() => {
  const e = props.e
  return [
    ['Horómetro inicial', num(e.inicial)], ['Horómetro final', num(e.final)], ['Horas de horómetro', `${num(e.horometro)} h`], ['Horas trabajadas', `${num(e.trabajadas)} h`, 'trabajadas'],
    ['Partes aprobados', e.partes], ['Días del periodo', e.dias], ['Días disponibles', num(e.dias_disponibles)], ['Disponibilidad física', `${num(e.disponibilidad)}%`, 'disponibilidad'],
    ['Horas mínimas del contrato', e.horas_minimas === null ? '—' : `${num(e.horas_minimas)} h al mes`], ['Horas mínimas equivalentes', e.minimas_equivalentes === null ? '—' : `${num(e.minimas_equivalentes)} h`],
    ['Tarifa (sin IGV)', `${props.simbolo} ${num(e.precio)} por hora`],
  ]
})
const CAMPOS = [
  { c: 'calentamiento', t: 'No se considera: calentamiento de equipo (h)', s: 'calentamiento' },
  { c: 'mantenimiento', t: 'No se considera: salida a mantenimiento y otros tiempos no productivos (h)', s: 'mantenimiento' },
  { c: 'dias_no_disponibles', t: 'Días no disponibles' },
  { c: 'horas_pagadas', t: 'Horas pagadas', s: 'pagadas', n: 'Vacío: las trabajadas.' },
  { c: 'horas_minimas_pagar', t: 'Horas mínimas a pagar', n: 'Solo si se paga el mínimo: reemplaza a las horas pagadas.' },
]
const corregido = (x) => x.s && f.value[x.c] !== null && f.value[x.c] !== '' && Number(f.value[x.c]) !== props.e.sistema[x.s]
</script>

<template>
  <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 overflow-hidden" :data-equipo="e.codigo">
    <div class="bg-[#002060] text-white px-4 py-2 text-sm font-semibold">{{ e.codigo }} — {{ e.equipo }}</div>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-x-8 gap-y-3 p-4 text-sm">
      <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 content-start">
        <template v-for="[t, v, c] in datos" :key="t"><dt class="text-gray-500 dark:text-gray-400">{{ t }}</dt><dd class="text-right font-medium" :data-dato="c">{{ v }}</dd></template>
      </dl>
      <div class="space-y-2">
        <div v-for="x in CAMPOS" :key="x.c">
          <div class="flex items-center justify-between gap-3">
            <span>{{ x.t }}</span>
            <el-input v-if="editar" v-model="f[x.c]" inputmode="decimal" :placeholder="x.s ? num(e.sistema[x.s]) : x.c === 'dias_no_disponibles' ? '0.00' : '—'" class="celda-digitar !w-28 shrink-0" :data-campo="x.c" />
            <b v-else class="font-medium" :data-valor="x.c">{{ num(x.s ? e[x.s] : f[x.c] || (x.c === 'dias_no_disponibles' ? 0 : null)) }}</b>
          </div>
          <p v-if="errores[`items.${k}.${x.c}`]" class="text-xs text-red-600" data-error>{{ errores[`items.${k}.${x.c}`] }}</p>
          <p v-else-if="corregido(x)" class="text-xs text-amber-600" :data-corregido="x.c">Corregido a mano. El sistema decía {{ num(e.sistema[x.s]) }}.</p>
          <p v-else-if="x.n && editar" class="text-xs text-gray-400">{{ x.n }}</p>
          <ConsideracionesEquipo v-if="x.c === 'mantenimiento' && (editar || f.consideraciones.length)" v-model="f.consideraciones" class="mt-2" :editar="editar" :simbolo="simbolo" :campo="`items.${k}.consideraciones`" :errores="errores" />
        </div>
        <div v-if="primera && (editar || f.anterior_horas || f.anterior_monto)" class="rounded-lg bg-gray-50 dark:bg-gray-800 p-2 space-y-1">
          <div class="text-xs text-gray-500">Acumulado anterior al sistema (sin IGV)</div>
          <div v-for="[c, t] in [['anterior_horas', 'Horas'], ['anterior_monto', `Monto (${simbolo})`]]" :key="c">
            <div class="flex items-center justify-between gap-3"><span>{{ t }}</span>
              <el-input v-if="editar" v-model="f[c]" inputmode="decimal" placeholder="0.00" class="celda-digitar !w-32 shrink-0" :data-campo="c" /><b v-else class="font-medium">{{ num(f[c]) }}</b></div>
            <p v-if="errores[`items.${k}.${c}`]" class="text-xs text-red-600" data-error>{{ errores[`items.${k}.${c}`] }}</p>
          </div>
        </div>
        <el-input v-if="editar" v-model="f.observacion" type="textarea" :rows="2" maxlength="500" placeholder="Observación (opcional)" data-campo="observacion" />
        <p v-else-if="f.observacion" class="text-gray-600 dark:text-gray-300">Observación: {{ f.observacion }}</p>
      </div>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-4 border-t border-gray-200 dark:border-gray-700 text-sm text-black">
      <div class="bg-[#ffe699] px-4 py-2">Horas a pagar<div class="font-bold" data-dato="horas">{{ num(e.horas) }} h</div></div>
      <div class="bg-[#bdd7ee] px-4 py-2">Monto valorizado<div class="font-bold" data-dato="monto">{{ simbolo }} {{ num(e.monto) }}</div></div>
      <div class="bg-[#f8cbad] px-4 py-2">Penalidad ({{ e.penalidad_pct }}%)<div class="font-bold" data-dato="penalidad">{{ simbolo }} {{ num(e.penalidad) }}</div></div>
      <div class="bg-[#c6e0b4] px-4 py-2">Neto a pagar (sin IGV)<div class="font-bold" data-dato="neto">{{ simbolo }} {{ num(e.neto) }}</div><div v-if="e.ajuste_monto" class="text-xs" data-dato="ajuste">Incluye {{ e.ajuste_monto < 0 ? '-' : '+' }}{{ simbolo }} {{ num(Math.abs(e.ajuste_monto)) }} de consideraciones</div></div>
    </div>
  </div>
</template>

<style scoped>
/* Lo que se digita va en azul, como en la hoja modelo. */
.celda-digitar {
  --el-input-text-color: #1d4ed8;
}
.celda-digitar :deep(input) {
  text-align: right;
}
:global(.dark) .celda-digitar {
  --el-input-text-color: #93c5fd;
}
</style>
