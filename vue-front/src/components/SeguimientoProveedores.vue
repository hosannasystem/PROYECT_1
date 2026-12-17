<script setup>
import { fechaHora } from '@/utils/requerimiento'

/**
 * «Seguimiento por proveedor»: a quién se envió cada producto y qué
 * respondió (Atendido, Atendido N de M, Observado o Pendiente).
 * Lo ven el solicitante, Logística, el gerente y Administración.
 */
defineProps({ filas: { type: Array, required: true } })

const TIPO = { atendido: 'success', parcial: 'primary', observado: 'danger', pendiente: 'warning' }
const PRODUCTO = {
  atendido: { texto: 'OK', clase: 'text-green-600 dark:text-green-400' },
  enviado: { texto: 'Sin respuesta', clase: 'text-gray-400' },
  observado: { texto: 'Observado', clase: 'text-red-600 dark:text-red-400' },
}
</script>

<template>
  <div class="mt-4 rounded-xl bg-cyan-50/60 dark:bg-cyan-900/20 ring-1 ring-cyan-200 dark:ring-cyan-800 p-3" data-seguimiento-proveedores>
    <div class="mb-2 text-sm font-semibold text-cyan-800 dark:text-cyan-300">Seguimiento por proveedor</div>
    <el-table :data="filas" border size="small" class="tabla-seguimiento">
      <el-table-column label="Proveedor" min-width="190">
        <template #default="{ row }">
          <div class="font-semibold" data-seg-proveedor>{{ row.proveedor }}</div>
          <div class="text-xs text-gray-500">RUC {{ row.ruc }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Productos" min-width="260">
        <template #default="{ row }">
          <div v-for="p in row.productos" :key="p.item" class="flex items-baseline justify-between gap-2">
            <span>{{ p.item }}. {{ p.descripcion }}</span>
            <span class="text-xs font-semibold whitespace-nowrap" :class="PRODUCTO[p.estado]?.clase">
              {{ PRODUCTO[p.estado]?.texto || p.estado_texto }}<template v-if="p.estado === 'atendido' && p.reingreso"> (reingreso)</template>
            </span>
          </div>
        </template>
      </el-table-column>
      <el-table-column label="Estado" width="170">
        <template #default="{ row }">
          <el-tag :type="TIPO[row.estado]" :class="{ 'tag-parcial': row.estado === 'parcial' }" size="small" :data-seg-estado="row.proveedor">
            {{ row.estado === 'atendido' ? '✔ ' : row.estado === 'pendiente' ? '⏳ ' : '' }}{{ row.estado_texto }}
          </el-tag>
          <div v-if="row.comentario" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ row.comentario }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Fecha" width="160">
        <template #default="{ row }">
          <span v-if="row.fecha">{{ fechaHora(row.fecha).texto }}</span>
          <span v-else class="text-gray-400">—</span>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>

<style scoped>
.tabla-seguimiento :deep(.el-table__header th.el-table__cell) {
  background-color: #0e7490 !important;
  color: #fff;
  font-weight: 600;
}
</style>
