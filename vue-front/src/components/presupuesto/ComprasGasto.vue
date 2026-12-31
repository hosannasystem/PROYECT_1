<script setup>
import { fechaCorta } from '@/utils/requerimiento'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/** Pedidos de un insumo (o fuera del presupuesto) con su orden, si ya tienen. */
defineProps({ compras: { type: Array, required: true }, moneda: { type: String, default: 'PEN' } })
</script>

<template>
  <el-table :data="compras" border size="small" data-compras>
    <el-table-column label="Requerimiento o valorización" width="160"><template #default="{ row }">{{ row.requerimiento }}<div class="text-gray-500">{{ fechaCorta(row.fecha) }} · {{ row.area }}</div></template></el-table-column>
    <el-table-column label="Descripción" min-width="160"><template #default="{ row }">{{ row.descripcion }}<div v-if="row.detalle" class="text-xs text-green-700 dark:text-green-400" data-compra-detalle>Detalle: {{ row.detalle }}</div><div v-if="row.centro" class="text-amber-700 dark:text-amber-400" data-de-centro>No está en el presupuesto: centro {{ row.centro }}</div><div v-if="row.sale_de" class="text-gray-500" data-sale-de>Sale de: {{ row.sale_de }}</div></template></el-table-column>
    <el-table-column label="Cantidad" width="140" align="right"><template #default="{ row }">{{ numeroS10(row.cantidad, 4) }}<template v-if="row.de"> de {{ numeroS10(row.de, 4) }}</template> {{ row.unidad }}<div v-if="row.de" class="text-gray-500" data-parte-gasto>lo de esta partida</div></template></el-table-column>
    <el-table-column label="Orden" min-width="170">
      <template #default="{ row }">
        <template v-if="row.orden">{{ row.orden.numero }} · {{ row.orden.estado_texto }}<div class="text-gray-500">{{ row.orden.proveedor }}</div></template>
        <template v-else-if="row.recibido"><span class="text-amber-600" data-recibido-sin-orden>Recibido sin orden</span> · guía {{ row.recibido.guia }}<div class="text-gray-500">{{ row.recibido.proveedor }}</div></template>
        <span v-else class="text-gray-400">Todavía sin orden</span>
      </template>
    </el-table-column>
    <el-table-column label="Precio de la orden" width="150" align="right">
      <template #default="{ row }">
        <template v-if="row.orden || row.recibido">{{ (row.orden || row.recibido).moneda }} {{ numeroS10((row.orden || row.recibido).precio, 4) }}<div class="text-gray-500">{{ (row.orden || row.recibido).incluye_igv ? 'con IGV' : 'sin IGV' }}{{ row.recibido ? ', acordado' : '' }}</div></template>
      </template>
    </el-table-column>
    <el-table-column label="Monto sin IGV" width="130" align="right">
      <template #default="{ row }">
        <b v-if="row.monto !== null">{{ simboloMoneda(moneda) }} {{ numeroS10(row.monto) }}</b>
        <span v-else-if="row.orden || row.recibido" class="text-red-600">Falta tipo de cambio</span>
      </template>
    </el-table-column>
  </el-table>
</template>
