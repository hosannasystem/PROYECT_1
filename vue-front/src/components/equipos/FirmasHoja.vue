<script setup>
import { fechaHora } from '@/utils/requerimiento'

/** Final del parte diario y de la hoja de parada: quién aprueba, devoluciones y quién la realizó. */
defineProps({ hoja: { type: Object, required: true } })
</script>

<template>
  <div class="space-y-4">
    <section class="grid gap-3 sm:grid-cols-2" data-firmas>
      <div v-for="x in hoja.firmas" :key="x.rol" class="rounded-lg border px-3 py-2" :class="x.nombre ? 'border-green-500' : 'border-dashed border-gray-300 dark:border-gray-600'">
        <div class="text-xs text-gray-500">{{ x.nombre ? 'APROBADO POR' : 'FALTA APROBAR' }}: {{ x.rol.toUpperCase() }}</div>
        <template v-if="x.nombre"><b>{{ x.nombre }}</b><div class="text-xs">{{ fechaHora(x.en).texto }}</div></template>
      </div>
    </section>
    <details v-if="hoja.devoluciones.length && hoja.situacion !== 'observado'" class="text-xs" data-devoluciones>
      <summary class="cursor-pointer text-amber-700 dark:text-amber-400">Fue devuelto para corregir {{ hoja.devoluciones.length === 1 ? '1 vez' : `${hoja.devoluciones.length} veces` }}</summary>
      <p v-for="(x, i) in hoja.devoluciones" :key="i" class="mt-1 break-words">{{ fechaHora(x.en).texto }} · {{ x.nombre }} ({{ x.rol }}): {{ x.motivo }}</p>
    </details>
    <footer v-if="hoja.realizado" class="text-right" data-realizado>
      <div class="text-gray-500">REALIZADO POR:</div>
      <div class="font-semibold">{{ hoja.realizado.nombre }}</div>
      <div>{{ hoja.realizado.cargo }} · {{ fechaHora(hoja.realizado.en).texto }}</div>
      <div v-if="hoja.digitado" class="text-xs text-gray-500">Llenado por {{ hoja.digitado.nombre }}; aceptado por {{ hoja.aceptado_nombre ? `${hoja.aceptado_nombre} por el operador` : 'el operador' }}.</div>
    </footer>
  </div>
</template>
