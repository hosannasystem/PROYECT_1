<script setup>
import { computed } from 'vue'
import { numeroS10, claseNivel, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta, totalesPorPeriodo, sumasDeTitulos } from '@/utils/cronograma'

/** El cronograma: una fila por partida y una columna por periodo, en soles, metrado o %. */
const props = defineProps({
  filas: { type: Array, required: true },
  periodos: { type: Array, required: true },
  ver: { type: String, default: 'monto' }, // monto | metrado | porcentaje
  moneda: { type: String, default: 'PEN' },
  alto: { type: String, default: '60vh' },
})
const totales = computed(() => totalesPorPeriodo(props.filas, props.periodos))
const titulos = computed(() => sumasDeTitulos(props.filas, props.periodos))
const pct = (n) => `${numeroS10(n)} %`

function celda(f, i) {
  if (f.es_titulo) {
    const m = titulos.value.get(f.item)?.[i]
    return m && props.ver === 'monto' ? numeroS10(m) : ''
  }
  const x = f.programado?.[i]
  if (!x) return ''
  if (props.ver === 'metrado') return numeroS10(x.metrado, 4)
  return props.ver === 'monto' ? numeroS10(x.monto) : Number(f.parcial) ? pct((Number(x.monto) * 100) / Number(f.parcial)) : ''
}
/** Pie de la tabla: siempre en la moneda y en %, porque los metrados no se suman. */
function pie({ columns }) {
  const primera = columns.length - props.periodos.length
  const linea = (campo, n) => columns.map((_, c) => (c >= primera ? n(totales.value[c - primera][campo]) : ''))
  const [m, p, a] = [linea('monto', numeroS10), linea('parcial', pct), linea('acumulado', pct)]
  return columns.map((_, c) => (c === 1 ? ['Costo directo', 'Avance del periodo', 'Avance acumulado'] : [m[c], p[c], a[c]]).join('\n'))
}
</script>

<template>
  <el-table :data="filas" row-key="id" border size="small" :max-height="alto" show-summary :summary-method="pie" class="cuadro-periodos" data-cuadro-periodos>
    <el-table-column label="Ítem" width="100" fixed><template #default="{ row }"><span :class="claseNivel(row.es_titulo ? row.nivel : 9)">{{ row.item }}</span></template></el-table-column>
    <el-table-column label="Descripción" min-width="260" fixed show-overflow-tooltip><template #default="{ row }"><span :class="[claseNivel(row.es_titulo ? row.nivel : 9), row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span></template></el-table-column>
    <el-table-column label="Und." prop="unidad" width="60" />
    <el-table-column label="Metrado" width="95" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.metrado, 4) }}</template></el-table-column>
    <el-table-column :label="`Parcial ${simboloMoneda(moneda)}`" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.parcial) }}</template></el-table-column>
    <el-table-column v-for="(p, i) in periodos" :key="i" width="122" align="right">
      <template #header>
        <div class="leading-tight text-center">
          <div>Periodo {{ i + 1 }}</div>
          <div class="font-normal" :title="`${fechaCorta(p.desde)} al ${fechaCorta(p.hasta)}`">{{ fechaCorta(p.desde, false) }} - {{ fechaCorta(p.hasta, false) }}</div>
          <div class="font-normal text-gray-400">{{ p.dias }} {{ p.dias === 1 ? 'día' : 'días' }}</div>
        </div>
      </template>
      <template #default="{ row }"><span :class="{ 'font-semibold': row.es_titulo }">{{ celda(row, i) }}</span></template>
    </el-table-column>
  </el-table>
</template>

<style scoped>
.cuadro-periodos :deep(.el-table__footer .cell) {
  white-space: pre-line;
  font-weight: 600;
}
</style>
