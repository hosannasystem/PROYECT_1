<script setup>
import { computed } from 'vue'
import FirmasHoja from '@/components/equipos/FirmasHoja.vue'
import { fechaCorta } from '@/utils/requerimiento'
import { soloFecha, soloHora } from '@/utils/estadoPersonal'
import { MOTIVOS, partesDe } from '@/utils/paradasEquipos'

/** «Hoja de parada de equipo» como en la hoja modelo, solo para leer, con las soluciones del área de equipos. */
const props = defineProps({ parada: { type: Object, required: true }, logo: { type: String, default: null } })
const total = computed(() => (props.parada.minutos === null ? null : partesDe(props.parada.minutos)))
const AZUL = 'bg-[#0070c0] text-white px-2 py-1 text-left font-medium'
const CELESTE = 'bg-[#00b0f0] text-white px-2 py-1 font-medium'
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1'
</script>

<template>
  <article class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 text-xs sm:text-sm space-y-4" data-hoja-parada>
    <header class="flex items-center gap-4">
      <img v-if="logo" :src="logo" alt="Logo de la empresa" class="h-14 w-20 object-contain shrink-0" />
      <div class="flex-1 text-center">
        <h2 class="bg-[#0070c0] text-white font-semibold py-1.5">HOJA DE PARADA DE EQUIPO</h2>
        <div class="bg-gray-200 dark:bg-gray-800 py-1">PROYECTO: {{ parada.proyecto.nombre }}</div>
        <div class="font-bold mt-1">NÚMERO {{ parada.numero }}</div>
      </div>
    </header>

    <div class="grid sm:grid-cols-2 gap-4 items-start">
      <table class="w-full border-collapse">
        <tbody>
          <tr v-for="[k, v] in [['FECHA', fechaCorta(parada.fecha)], ['EQUIPO', parada.equipo], ['CÓDIGO', parada.codigo], ['OPERADOR', parada.operador]]" :key="k"><th :class="AZUL" class="w-28">{{ k }}</th><td :class="CELDA">{{ v }}</td></tr>
        </tbody>
      </table>
      <div class="space-y-3">
        <table class="w-full border-collapse">
          <tbody>
            <tr v-for="[k, v] in [['INICIO DE PARADA', parada.inicio], ['FIN DE PARADA', parada.fin]]" :key="k"><th :class="CELESTE" class="w-36 text-left">{{ k }}</th><td :class="CELDA">{{ soloFecha(v) }}</td><td :class="CELDA">{{ soloHora(v) }}</td></tr>
          </tbody>
        </table>
        <table v-if="total" class="w-full border-collapse text-center" data-total-parada>
          <thead><tr><th :class="CELESTE">DÍAS</th><th :class="CELESTE">HORAS</th><th :class="CELESTE">MINUTOS</th></tr></thead>
          <tbody><tr><td :class="CELDA">{{ total.dias }}</td><td :class="CELDA">{{ total.horas }}</td><td :class="CELDA">{{ total.minutos }}</td></tr></tbody>
        </table>
        <div v-else class="rounded border border-red-400 text-red-600 text-center font-semibold py-1.5" data-sigue-parado>EL EQUIPO SIGUE PARADO</div>
      </div>
    </div>

    <table class="w-full border-collapse text-center table-fixed" data-tabla="motivos">
      <thead><tr><th colspan="4" :class="CELESTE" class="border-b border-white/60">MOTIVO DE PARADA</th></tr><tr><th v-for="[m, t] in MOTIVOS" :key="m" :class="CELESTE" class="!px-0.5 text-[10px] sm:text-sm">{{ t }}</th></tr></thead>
      <tbody><tr><td v-for="[m] in MOTIVOS" :key="m" :class="CELDA" class="break-words">{{ parada.motivos_lista.includes(m) ? (m === 'otro' ? parada.motivo_detalle : 'OK') : '' }}</td></tr></tbody>
    </table>

    <table class="w-full border-collapse" data-tabla="items">
      <thead><tr class="text-left"><th :class="CELESTE" class="w-10">ÍTEM</th><th :class="CELESTE">DESCRIPCIÓN</th><th :class="CELESTE" class="w-[22%]">SALIDA</th><th :class="CELESTE" class="w-[22%]">ENTRADA</th></tr></thead>
      <tbody>
        <template v-for="(x, i) in parada.items" :key="x.id">
          <tr><td :class="CELDA">{{ i + 1 }}</td><td :class="CELDA" class="break-words">{{ x.descripcion }}</td><td :class="CELDA" class="break-words">{{ x.salida }}</td><td :class="CELDA" class="break-words">{{ x.entrada }}</td></tr>
          <tr v-if="x.solucion" class="bg-green-50 dark:bg-green-950/30"><td :class="CELDA" /><td colspan="3" :class="CELDA" class="break-words" :data-solucion="i + 1"><b>SOLUCIÓN:</b> {{ x.solucion }} <span class="text-gray-500 text-xs">— {{ x.solucion_nombre }}</span></td></tr>
        </template>
        <tr v-if="!parada.items.length"><td colspan="4" :class="CELDA" class="text-center text-gray-400">Todavía no se anotó qué tiene</td></tr>
      </tbody>
    </table>

    <div><span :class="CELESTE">COMENTARIO</span><p class="mt-2 whitespace-pre-wrap break-words">{{ parada.comentario || '—' }}</p></div>

    <table v-if="parada.accesorios.length" class="w-full border-collapse" data-tabla="accesorios">
      <thead><tr class="text-left"><th :class="CELESTE" class="w-10">ÍTEM</th><th :class="CELESTE">ACCESORIOS DEL EQUIPO</th><th :class="CELESTE" class="w-16">CANT.</th><th :class="CELESTE" class="w-16">SALE</th></tr></thead>
      <tbody><tr v-for="(a, i) in parada.accesorios" :key="a.id"><td :class="CELDA">{{ i + 1 }}</td><td :class="CELDA">{{ a.descripcion }}</td><td :class="CELDA">{{ a.cantidad }}</td><td :class="CELDA">{{ a.sale ? 'OK' : '' }}</td></tr></tbody>
    </table>

    <FirmasHoja :hoja="parada" />
  </article>
</template>
