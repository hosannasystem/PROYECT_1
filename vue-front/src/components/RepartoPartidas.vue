<script setup>
import { computed, ref } from 'vue'
import { cantidad } from '@/utils/requerimiento'
import { numeroS10, grupoDeRecurso } from '@/utils/presupuesto'

/**
 * Un ítem que se pide para varias partidas: cuántas son y, al abrirlo, cuánto
 * va a cada una. Lo que pasa lo presupuestado o está fuera de presupuesto se ve
 * siempre. Solo para el personal: el proveedor no ve estas cantidades.
 */
const props = defineProps({
  repartos: { type: Array, required: true },
  total: { type: [String, Number], required: true },
  /** Agrega el código de la obra (requerimientos corporativos). */
  conObra: { type: Boolean, default: false },
})
const abierto = ref(false)
const pedido = computed(() => props.repartos.reduce((s, p) => s + Math.round(Number(p.necesita) * 1000), 0) / 1000)
const redondeado = computed(() => Number(props.total) > pedido.value)
const obra = (p) => (props.conObra ? p.partida.presupuesto?.proyecto?.codigo : '')
</script>

<template>
  <div class="text-xs leading-4" data-reparto>
    <el-button link type="primary" size="small" :aria-expanded="abierto" data-ver-reparto @click="abierto = !abierto">{{ abierto ? 'Ocultar reparto' : `Para ${repartos.length} partidas: ver reparto` }}</el-button>
    <template v-if="abierto">
      <div v-for="p in repartos" :key="p.id" class="flex gap-2 border-t border-gray-200 dark:border-gray-700 py-1" data-de-reparto>
        <b class="w-12 shrink-0 text-right">{{ cantidad(p.cantidad) }}</b>
        <span class="min-w-0 break-words"><b>{{ p.partida.item }}</b> {{ p.partida.descripcion }}<template v-if="p.recurso_clave"> · {{ grupoDeRecurso(p.recurso_clave) }}: {{ p.recurso }}</template><template v-if="p.centro_costo"> · {{ p.centro_costo }}</template><template v-if="obra(p)"> · {{ obra(p) }}</template></span>
      </div>
      <div v-if="redondeado" class="border-t border-gray-200 dark:border-gray-700 py-1 text-gray-500" data-redondeo>Las partidas piden {{ cantidad(pedido) }}; se redondeó a {{ cantidad(total) }}.</div>
    </template>
    <template v-for="p in repartos" :key="p.id">
      <div v-if="p.excede" class="text-red-600" data-excede>Partida {{ p.partida.item }}: pasa lo presupuestado en {{ numeroS10(p.excede, 4) }} {{ p.insumo_unidad }}</div>
      <div v-if="p.fuera_presupuesto" class="text-amber-700 dark:text-amber-400" data-fuera>Partida {{ p.partida.item }}: fuera de presupuesto</div>
    </template>
  </div>
</template>
