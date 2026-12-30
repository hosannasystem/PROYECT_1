<script setup>
import { numeroS10 } from '@/utils/presupuesto'
import HorasReporte from './HorasReporte.vue'
import InsumosReporte from './InsumosReporte.vue'
import HerramientasReporte from './HerramientasReporte.vue'

/**
 * Lo consumido hoy en una partida, al lado de lo que da su APU para ese
 * metrado. Escribe en el mismo sitio que la hoja «Horas»: se guarda con el reporte.
 */
defineProps({
  partida: { type: Object, default: null },
  escrito: { type: Object, required: true }, // el de DiaReporte
  edita: { type: Boolean, default: false },
  otros: { type: Array, default: () => [] },
  personal: { type: Array, default: () => [] },
  avisos: { type: Object, default: () => ({}) },
  reparto: { type: Object, default: () => ({}) }, // de repartoPersonal
  errores: { type: Object, default: () => ({}) },
  erroresInsumos: { type: Object, default: () => ({}) }, // de insumos y herramientas
})
const visible = defineModel({ type: Boolean, default: false })
</script>

<template>
  <el-dialog v-model="visible" title="Consumo de la partida" width="min(980px, 96vw)" top="4vh" append-to-body data-consumo-partida>
    <template v-if="partida">
      <p class="text-sm"><b>{{ partida.item }}</b> {{ partida.descripcion }}</p>
      <p class="mb-3 text-sm">Metrado de hoy: <b>{{ numeroS10(edita ? escrito[partida.id].metrado : partida.hoy, 4) }} {{ partida.unidad }}</b></p>
      <h3 class="mb-1 text-sm font-semibold">Insumos</h3>
      <p v-if="edita" class="mb-2 text-sm text-gray-600 dark:text-gray-300">Escribe lo que de verdad se consumió hoy. Si un insumo no se usó, escribe 0. La casilla se abre cuando el almacén entrega un vale para esta partida, y no se puede enviar más de lo entregado. No descuenta del almacén: eso ya lo hizo el vale.</p>
      <div v-if="erroresInsumos[partida.id]" class="mb-2 text-sm text-red-600 dark:text-red-400" data-error-insumos>{{ erroresInsumos[partida.id] }}</div>
      <InsumosReporte :partida="partida" :escrito="escrito[partida.id]" :edita="edita" @cambio="delete erroresInsumos[partida.id]" />
      <h3 class="mb-1 mt-4 text-sm font-semibold">Mano de obra y equipos</h3>
      <p v-if="edita" class="mb-2 text-sm text-gray-600 dark:text-gray-300">Escribe las horas que de verdad se trabajaron. Si un cargo o equipo no trabajó, escribe 0. Si agregas los nombres, las horas se suman y la cuadrilla se cuenta sola. A quien cambió de partida agrégalo en cada una, con las horas que trabajó ahí. Si trabajó más gente que en el APU, escríbelo en «Cuadrilla real» y saldrá el refuerzo.</p>
      <div v-if="errores[partida.id]" class="mb-2 text-sm text-red-600 dark:text-red-400" data-error-consumo>{{ errores[partida.id] }}</div>
      <HorasReporte :partidas="[partida]" :escrito="escrito" :edita="edita" :otros="otros" :personal="personal" :avisos="avisos" :reparto="reparto" :errores="errores" sola />
      <h3 class="mb-1 mt-4 text-sm font-semibold">Herramientas manuales</h3>
      <p v-if="edita" class="mb-2 text-sm text-gray-600 dark:text-gray-300">Son opcionales: el nombre y cuántas se usaron.</p>
      <HerramientasReporte :partida="partida" :escrito="escrito[partida.id]" :edita="edita" @cambio="delete erroresInsumos[partida.id]" />
    </template>
    <template #footer>
      <span v-if="edita" class="mr-3 text-sm text-gray-500">Se guarda con «Guardar borrador» o «Enviar a revisión».</span>
      <el-button type="primary" data-boton="listo-consumo" @click="visible = false">{{ edita ? 'Listo' : 'Cerrar' }}</el-button>
    </template>
  </el-dialog>
</template>
