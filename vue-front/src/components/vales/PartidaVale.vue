<script setup>
/** La partida de un ítem del vale (solo ver); si no es la de su requerimiento, para cuál se pidió y por qué cambió o para qué otro fin sale. */
defineProps({ item: { type: Object, required: true } })
</script>

<template>
  <div data-partida-vale>
    <span v-if="item.partida_item">{{ item.centro_costo ? item.centro_costo + ' · ' : '' }}{{ item.partida_item }} {{ item.partida_descripcion }}</span>
    <span v-else-if="item.partida_pedida" data-otro-fin>Otro fin</span>
    <span v-else class="text-gray-400">Sin partida</span>
    <div v-if="item.partida_pedida" class="text-xs text-amber-600 dark:text-amber-400" data-cambio-partida>
      Se pidió para {{ item.partida_pedida }}.<template v-if="item.motivo_partida"> Motivo: {{ item.motivo_partida }}</template>
    </div>
  </div>
</template>
