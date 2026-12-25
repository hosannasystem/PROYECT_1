<script setup>
import { fechaCorta, fechaHora } from '@/utils/requerimiento'

/** Encabezado azul del parte mientras se llena y, si lo devolvieron, el motivo. */
defineProps({ parte: { type: Object, required: true }, soloMotivo: { type: Boolean, default: false } })
</script>

<template>
  <div class="space-y-3">
    <div v-if="parte.situacion === 'observado'" class="rounded-2xl border border-red-300 bg-red-50 dark:bg-red-950/40 dark:border-red-800 p-4 text-sm text-red-700 dark:text-red-300" data-devuelto>
      <b>Devuelto para corregir</b> por {{ parte.devoluciones[0].nombre }} ({{ parte.devoluciones[0].rol }}), {{ fechaHora(parte.devoluciones[0].en).texto }}:
      <p class="mt-1 font-medium whitespace-pre-wrap break-words">{{ parte.devoluciones[0].motivo }}</p>
    </div>
    <div v-if="!soloMotivo" class="rounded-2xl bg-[#0070c0] text-white p-4" data-cabecera>
      <div class="text-xs text-white/80">PARTE DE EQUIPO DIARIO · N.º {{ parte.numero }}</div>
      <div class="font-semibold text-lg">{{ parte.equipo }} ({{ parte.codigo }})</div>
      <div class="text-sm">{{ fechaCorta(parte.fecha) }} · turno {{ parte.turno }} · {{ parte.operador }}</div>
      <div class="text-xs text-white/80">{{ parte.proyecto.codigo }} — {{ parte.proyecto.nombre }}</div>
    </div>
  </div>
</template>
