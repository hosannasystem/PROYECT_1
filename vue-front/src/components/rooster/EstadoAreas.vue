<script setup>
import { fechaCorta } from '@/utils/rooster'

/**
 * Aceptaciones de las áreas del proyecto y historial de cambios del rooster
 * (quién cambió qué casilla, desde qué área, letra de antes y de después).
 * Lo ven Recursos Humanos y las áreas que lo revisan.
 */
defineProps({ datos: { type: Object, required: true } })
const fechaHora = (en) => (en ? new Date(en).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' }) : '')
</script>

<template>
  <div class="grid gap-4 lg:grid-cols-2">
    <div class="rounded border border-gray-200 dark:border-gray-700 p-3" data-aceptaciones>
      <div class="font-semibold text-sm mb-2">Aceptación de las áreas del proyecto</div>
      <div v-if="!datos.aceptaciones.length" class="text-sm text-gray-500">No hay áreas con empleados activos en el proyecto (aparte de Recursos Humanos).</div>
      <ul v-else class="space-y-1 text-sm">
        <li v-for="a in datos.aceptaciones" :key="a.area_id" class="flex flex-wrap items-center gap-2" :data-aceptacion="a.area">
          <el-tag :type="a.aceptado ? 'success' : 'info'" size="small">{{ a.aceptado ? 'Aceptó' : 'Falta' }}</el-tag>
          <b>{{ a.area }}</b>
          <span v-if="a.aceptado" class="text-xs text-gray-500">{{ a.nombre }} · {{ fechaHora(a.en) }}</span>
        </li>
      </ul>
      <div v-if="datos.aprobado_por" class="text-xs text-gray-500 mt-2" data-aprobado-por>Último cambio aprobado por el residente: {{ datos.aprobado_por.nombre }} · {{ fechaHora(datos.aprobado_por.en) }}</div>
    </div>
    <div class="rounded border border-gray-200 dark:border-gray-700 p-3" data-historial>
      <div class="font-semibold text-sm mb-2">Cambios después de enviarlo ({{ datos.historial.length }})</div>
      <div v-if="!datos.historial.length" class="text-sm text-gray-500">Nadie lo modificó.</div>
      <div v-else class="max-h-56 overflow-auto">
        <table class="w-full text-xs">
          <thead><tr class="text-left text-gray-500"><th class="py-1">Cuándo</th><th>Quién (área)</th><th>Trabajador</th><th>Día</th><th>Antes → después</th></tr></thead>
          <tbody>
            <tr v-for="(h, i) in datos.historial" :key="i" class="border-t border-gray-100 dark:border-gray-800" :data-cambio="i">
              <td class="py-1 whitespace-nowrap">{{ fechaHora(h.en) }}</td>
              <td>{{ h.nombre }}<span v-if="h.area" class="text-gray-500"> ({{ h.area }})</span></td>
              <td>{{ h.trabajador }}</td>
              <td class="whitespace-nowrap">{{ fechaCorta(h.fecha) }}</td>
              <td class="whitespace-nowrap"><b>{{ h.antes || 'vacía' }}</b> → <b>{{ h.despues || 'vacía' }}</b></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
