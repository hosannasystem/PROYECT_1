<script setup>
import ComprasGasto from './ComprasGasto.vue'
import { numeroS10 } from '@/utils/presupuesto'

/** Filas del control por monto. Al abrir la flecha, sus requerimientos y órdenes. */
defineProps({ filas: { type: Array, required: true }, moneda: { type: String, default: 'PEN' }, nombre: { type: String, required: true } })
</script>

<template>
  <el-table :data="filas" border size="small" row-key="id">
    <el-table-column type="expand">
      <template #default="{ row }">
        <div class="px-4 py-2">
          <ComprasGasto v-if="row.compras.length" :compras="row.compras" :moneda="moneda" />
          <span v-else class="text-gray-500">Todavía nadie pidió con cargo a esta fila.</span>
        </div>
      </template>
    </el-table-column>
    <el-table-column label="Ítem" prop="item" width="80" />
    <el-table-column :label="nombre" min-width="260">
      <template #default="{ row }">
        <span :data-control-gasto="row.item">{{ row.descripcion }}</span>
        <div v-if="row.grupo" class="text-xs text-gray-500">{{ row.grupo }}</div>
        <el-tag v-if="!row.valoriza" size="small" type="info">No se valoriza</el-tag>
        <el-tag v-if="row.pasa" size="small" type="danger" data-pasa-gasto>Pasa lo presupuestado</el-tag>
        <el-tag v-if="row.sin_cambio" size="small" type="danger">Falta tipo de cambio</el-tag>
      </template>
    </el-table-column>
    <el-table-column label="Pedidos" width="75" align="center"><template #default="{ row }">{{ row.compras.length || '' }}</template></el-table-column>
    <el-table-column label="Presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
    <el-table-column label="Gastado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.gastado) }}</template></el-table-column>
    <el-table-column label="En trámite" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
    <el-table-column label="Saldo" width="120" align="right"><template #default="{ row }"><b :class="{ 'text-red-600': row.pasa }" :data-saldo-gasto="row.item">{{ numeroS10(row.saldo) }}</b></template></el-table-column>
  </el-table>
</template>
