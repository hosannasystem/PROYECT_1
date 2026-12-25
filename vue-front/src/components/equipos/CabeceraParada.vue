<script setup>
import { fechaHora } from '@/utils/estadoPersonal'

/** Encabezado azul de la hoja de parada mientras se llena. */
defineProps({ parada: { type: Object, required: true } })
</script>

<template>
  <div class="rounded-2xl bg-[#0070c0] text-white p-4" data-cabecera>
    <div class="text-xs text-white/80">HOJA DE PARADA DE EQUIPO · N.º {{ parada.numero }}</div>
    <div class="font-semibold text-lg">{{ parada.equipo }} ({{ parada.codigo }})</div>
    <div class="text-sm">{{ parada.operador }} · parado desde el {{ fechaHora(parada.inicio) }}</div>
    <div class="text-xs text-white/80">{{ parada.proyecto.codigo }} — {{ parada.proyecto.nombre }}</div>
  </div>
</template>
