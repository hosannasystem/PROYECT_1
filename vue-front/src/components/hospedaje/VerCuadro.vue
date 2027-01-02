<script setup>
import CuadroHabitaciones from './CuadroHabitaciones.vue'
import { faltaEnCuadro } from '@/utils/hospedaje'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'

/** El cuadro de habitaciones de un pedido, como lo escribió el hotel. */
defineProps({ pedido: { type: Object, default: null } })
const visible = defineModel({ type: Boolean, required: true })
</script>

<template>
  <el-dialog v-model="visible" :title="pedido ? `Cuadro de habitaciones · pedido ${pedido.numero}` : ''" width="min(820px, 96vw)" top="6vh">
    <template v-if="pedido">
      <p class="mb-2 text-sm"><b>{{ pedido.proveedor || pedido.obra }}</b> · {{ fechaCorta(pedido.desde) }} al {{ fechaCorta(pedido.hasta) }}<span v-if="pedido.cuadro.guardado_en" class="text-gray-500"> · guardado {{ fechaHora(pedido.cuadro.guardado_en).texto }}</span></p>
      <el-alert v-if="pedido.cuadro.repetidas.length" class="!mb-3" type="error" show-icon :closable="false" :title="`También están en otro pedido las mismas noches: ${pedido.cuadro.repetidas.join(', ')}. El hotel debe cambiar el número.`" data-repetidas />
      <el-alert v-if="pedido.cuadro.estado === 'incompleto'" class="!mb-3" type="warning" show-icon :closable="false" :title="`Incompleto: ${faltaEnCuadro(pedido.cuadro)}.`" data-incompleto />
      <CuadroHabitaciones :cuartos="pedido.cuadro.cuartos" />
    </template>
    <template #footer><el-button @click="visible = false">Cerrar</el-button></template>
  </el-dialog>
</template>
