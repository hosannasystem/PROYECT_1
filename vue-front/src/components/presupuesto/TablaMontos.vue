<script setup>
import { computed } from 'vue'
import ComprasGasto from './ComprasGasto.vue'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { mesTexto } from '@/utils/horasObra'

/** Filas del control por monto. Al abrir la flecha, sus requerimientos y órdenes, y lo pagado en la planilla mensual. */
const props = defineProps({ filas: { type: Array, required: true }, moneda: { type: String, default: 'PEN' }, nombre: { type: String, required: true } })
/** Solo los gastos generales llevan duración. */
const deGastos = computed(() => props.filas.some((f) => f.duracion !== undefined))
</script>

<template>
  <el-table :data="filas" border size="small" row-key="id">
    <el-table-column type="expand">
      <template #default="{ row }">
        <div class="px-4 py-2">
          <div v-if="row.personal" class="mb-2" :data-personal-gasto="row.item"><b>Planilla del régimen general</b><ul class="list-disc pl-5"><li v-for="m in row.personal.meses" :key="m.mes">{{ mesTexto(m.mes) }}: {{ simboloMoneda(moneda) }} {{ numeroS10(m.monto) }} ({{ m.personas === 1 ? '1 persona' : `${m.personas} personas` }})</li></ul></div>
          <ComprasGasto v-if="row.compras.length" :compras="row.compras" :moneda="moneda" />
          <span v-else-if="!row.personal" class="text-gray-500">Todavía nadie pidió con cargo a esta fila.</span>
        </div>
      </template>
    </el-table-column>
    <el-table-column label="Ítem" prop="item" width="80" />
    <el-table-column :label="nombre" min-width="260">
      <template #default="{ row }">
        <span :data-control-gasto="row.item">{{ row.descripcion }}</span>
        <div v-if="row.grupo" class="text-xs text-gray-500">{{ row.grupo }}</div>
        <div v-if="row.personal" class="text-xs text-gray-500">Con {{ row.personal.personas === 1 ? '1 persona' : `${row.personal.personas} personas` }} de la planilla</div>
        <el-tag v-if="!row.valoriza" size="small" type="info">No se valoriza</el-tag>
        <el-tag v-if="row.pasa" size="small" type="danger" data-pasa-gasto>Pasa lo presupuestado</el-tag>
        <el-tag v-if="row.sin_cambio" size="small" type="danger">Falta tipo de cambio</el-tag>
      </template>
    </el-table-column>
    <template v-if="deGastos">
      <el-table-column label="Unidad" width="75" align="center"><template #default="{ row }"><span :data-unidad-gasto="row.item">{{ row.unidad }}</span></template></el-table-column>
      <el-table-column label="Duración" width="90" align="right"><template #default="{ row }"><span :data-duracion-gasto="row.item">{{ numeroS10(row.duracion, 4) }}</span></template></el-table-column>
    </template>
    <el-table-column label="Pedidos" width="75" align="center"><template #default="{ row }">{{ row.compras.length || '' }}</template></el-table-column>
    <el-table-column label="Costo presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
    <el-table-column label="Gastado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.gastado) }}</template></el-table-column>
    <el-table-column label="En trámite" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
    <el-table-column label="Saldo" width="120" align="right"><template #default="{ row }"><b :class="{ 'text-red-600': row.pasa }" :data-saldo-gasto="row.item">{{ numeroS10(row.saldo) }}</b></template></el-table-column>
  </el-table>
</template>
