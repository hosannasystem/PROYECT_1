<script setup>
import { fechaCorta } from '@/utils/requerimiento'

/** Tabla de la hoja «Entrega y recepción de equipo»: qué recibió y qué entregó el operador. */
defineProps({ recepcion: { type: Object, required: true } })
const dice = (v) => (v === null ? '' : v ? 'OK' : 'FALTA')
</script>

<template>
  <div class="text-sm">
    <div class="mb-2 text-gray-600 dark:text-gray-300">
      <b>{{ recepcion.operador }}</b> ({{ recepcion.turno }}) · recibió el {{ fechaCorta(recepcion.recibido_el) }}
      <template v-if="recepcion.entregado_el">
        · entregó el {{ fechaCorta(recepcion.entregado_el) }} ({{ recepcion.motivo }})<span v-if="recepcion.entregado_nombre !== recepcion.operador">, lo anotó {{ recepcion.entregado_nombre }}</span>
        · <span v-if="recepcion.confirmado_nombre" class="text-green-700 dark:text-green-400">confirmó {{ recepcion.confirmado_nombre }}</span><span v-else class="text-amber-600">por confirmar</span>
      </template>
    </div>
    <p v-if="!recepcion.items.length" class="text-xs text-gray-400">Sin accesorios.</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full text-xs border border-gray-200 dark:border-gray-700" :class="{ 'min-w-[620px]': recepcion.entregado_el }">
        <thead class="text-left text-white">
          <tr>
            <th class="px-2 py-1.5 bg-[#00b0f0]">ITEM</th>
            <th class="px-2 py-1.5 bg-[#00b0f0]">DESCRIPCIÓN</th>
            <th class="px-2 py-1.5 bg-[#00b050]">RECIBE</th>
            <th class="px-2 py-1.5 bg-[#00b050]">CONDICIÓN</th>
            <th class="px-2 py-1.5 bg-[#00b050]">COMENTARIO</th>
            <template v-if="recepcion.entregado_el">
              <th class="px-2 py-1.5 bg-[#00b0f0]">ENTREGA</th>
              <th class="px-2 py-1.5 bg-[#00b0f0]">CONDICIÓN</th>
              <th class="px-2 py-1.5 bg-[#00b0f0]">COMENTARIO</th>
            </template>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(i, n) in recepcion.items" :key="i.id" class="border-t border-gray-100 dark:border-gray-800">
            <td class="px-2 py-1.5">{{ n + 1 }}</td>
            <td class="px-2 py-1.5">{{ i.descripcion }}<span v-if="i.cantidad > 1"> ({{ i.cantidad }})</span></td>
            <td class="px-2 py-1.5 font-semibold" :class="i.recibe ? '' : 'text-red-600'">{{ dice(i.recibe) }}</td>
            <td class="px-2 py-1.5">{{ i.recibe_condicion }}</td>
            <td class="px-2 py-1.5">{{ i.recibe_comentario }}</td>
            <template v-if="recepcion.entregado_el">
              <td class="px-2 py-1.5 font-semibold" :class="i.entrega === false ? 'text-red-600' : ''">{{ dice(i.entrega) }}</td>
              <td class="px-2 py-1.5">{{ i.entrega_condicion }}</td>
              <td class="px-2 py-1.5">{{ i.entrega_comentario }}</td>
            </template>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
