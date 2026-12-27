<script setup>
import { numeroS10, claseNivel, COLUMNAS_FACTOR } from '@/utils/presupuesto'

/** Filas de gastos generales, por grupos (G1 → G1.2 → G1.2.1). Muestra también los errores y avisos de la revisión del Excel. Con modelo 'horas' o 'dias' son las filas de un presupuesto TYM. */
const props = defineProps({
  filas: { type: Array, required: true },
  simbolo: { type: String, default: 'S/' },
  alto: { type: String, default: undefined },
  puedeElegir: { type: Boolean, default: false },
  elegida: { type: Object, default: null },
  modelo: { type: String, default: 'gg' }, // gg | horas | dias
})
defineEmits(['elegir'])
const claseFila = ({ row }) => [row.es_titulo ? 'fila-titulo' : '', row.errores?.length ? 'fila-con-error' : '', props.puedeElegir ? 'cursor-pointer' : '', props.elegida && props.elegida.id === row.id ? 'fila-elegida' : ''].join(' ')
</script>

<template>
  <el-table :data="filas" border size="small" :height="alto" :row-class-name="claseFila" data-tabla-gastos @row-click="(f) => puedeElegir && $emit('elegir', f)">
    <el-table-column v-if="filas[0]?.fila" label="Fila" prop="fila" width="55" align="center" />
    <el-table-column label="Item" width="95">
      <template #default="{ row }"><span :class="claseNivel(row.nivel)" :data-gasto="row.item">{{ row.item }}</span></template>
    </el-table-column>
    <el-table-column label="Descripción" min-width="300">
      <template #default="{ row }">
        <div :style="{ paddingLeft: `${(row.nivel - 1) * 12}px` }">
          <span :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span> <el-tag v-if="row.se_compra === false" size="small" type="info" data-no-se-compra>No se compra</el-tag>
          <div v-for="(m, i) in row.errores" :key="`e${i}`" class="text-xs text-red-600 dark:text-red-400" data-error-fila>{{ m }}</div>
          <div v-for="(m, i) in row.avisos" :key="`a${i}`" class="text-xs text-amber-700 dark:text-amber-400" data-aviso-fila>{{ m }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column v-if="modelo !== 'gg'" label="Centro de costo" prop="centro_costo" width="95" />
    <el-table-column label="Unidad" prop="unidad" :width="modelo === 'gg' ? 80 : 105" />
    <el-table-column v-for="[campo, texto] in COLUMNAS_FACTOR[modelo]" :key="campo" :label="texto" :width="campo === 'duracion' && modelo === 'gg' ? 125 : 90" align="right">
      <template #default="{ row }"><span :data-factor="`${row.item}-${campo}`">{{ numeroS10(row[campo], 4) }}</span></template>
    </el-table-column>
    <el-table-column :label="`Precio ${simbolo}`" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.precio, 4) }}</template></el-table-column>
    <el-table-column :label="`Parcial ${simbolo}`" width="125" align="right">
      <template #default="{ row }"><span :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']" :data-parcial-gasto="row.item">{{ numeroS10(row.parcial) }}</span></template>
    </el-table-column>
  </el-table>
</template>

<style scoped>
:deep(.fila-titulo td) {
  background: rgb(249 250 251);
}
:global(.dark) :deep(.fila-titulo td) {
  background: rgb(31 41 55 / 0.5);
}
:deep(.fila-elegida td) {
  background: rgb(254 243 199) !important;
}
:global(.dark) :deep(.fila-elegida td) {
  background: rgb(120 53 15 / 0.4) !important;
}
:deep(.fila-con-error td) {
  background: rgb(254 242 242) !important;
}
:global(.dark) :deep(.fila-con-error td) {
  background: rgb(127 29 29 / 0.3) !important;
}
</style>
