<script setup>
import { numeroS10 } from '@/utils/presupuesto'
import HorasReporte from './HorasReporte.vue'

/**
 * Lo consumido hoy en una partida, al lado de lo que da su APU para ese
 * metrado. Escribe en el mismo sitio que la hoja «Horas»: se guarda con el reporte.
 */
defineProps({
  partida: { type: Object, default: null },
  escrito: { type: Object, required: true }, // el de DiaReporte
  edita: { type: Boolean, default: false },
  otros: { type: Array, default: () => [] },
  errores: { type: Object, default: () => ({}) },
})
const visible = defineModel({ type: Boolean, default: false })
</script>

<template>
  <el-dialog v-model="visible" title="Consumo de la partida" width="min(860px, 96vw)" top="8vh" append-to-body data-consumo-partida>
    <template v-if="partida">
      <p class="text-sm"><b>{{ partida.item }}</b> {{ partida.descripcion }}</p>
      <p class="mb-3 text-sm">Metrado de hoy: <b>{{ numeroS10(edita ? escrito[partida.id].metrado : partida.hoy, 4) }} {{ partida.unidad }}</b></p>
      <h3 class="mb-1 text-sm font-semibold">Mano de obra y equipos</h3>
      <p v-if="edita" class="mb-2 text-sm text-gray-600 dark:text-gray-300">Escribe las horas que de verdad se trabajaron. Si un cargo o equipo no trabajó, escribe 0.</p>
      <div v-if="errores[partida.id]" class="mb-2 text-sm text-red-600 dark:text-red-400" data-error-consumo>{{ errores[partida.id] }}</div>
      <HorasReporte :partidas="[partida]" :escrito="escrito" :edita="edita" :otros="otros" :errores="errores" sola />
    </template>
    <template #footer>
      <span v-if="edita" class="mr-3 text-sm text-gray-500">Se guarda con «Guardar borrador» o «Enviar a revisión».</span>
      <el-button type="primary" data-boton="listo-consumo" @click="visible = false">{{ edita ? 'Listo' : 'Cerrar' }}</el-button>
    </template>
  </el-dialog>
</template>
