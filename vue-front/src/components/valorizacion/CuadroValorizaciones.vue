<script setup>
import { computed } from 'vue'
import { numeroS10 } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { ESTADOS_VALORIZACION } from '@/utils/valorizacion'

/** Todas las valorizaciones de la obra, una por fila, con lo que se paga de cada una. */
const props = defineProps({ datos: { type: Object, required: true } }) // de verMontos
const COLUMNAS = [['valorizacion', 'Valorización', 115], ['reajustes', 'Reajustes', 95], ['directo', 'Adelanto directo', 110], ['materiales', 'Adelanto materiales', 110], ['deductivos', 'Deductivos', 100],
  ['neta', 'Neta sin IGV', 115], ['igv', 'IGV', 105], ['total', 'Total con IGV', 115], ['retencion', 'Retención', 105], ['cancelar', 'A cancelar', 115]]
const filas = computed(() => props.datos.pagos.map((p) => ({ ...p, ...props.datos.valorizaciones.find((v) => v.id === p.id) })))
const totales = () => ['Total', '', ...COLUMNAS.map(([c]) => numeroS10(filas.value.reduce((t, f) => t + Number(f[c]), 0)))]
</script>

<template>
  <div>
    <el-table :data="filas" row-key="id" border size="small" show-summary :summary-method="totales" data-cuadro-val>
      <el-table-column label="N.º" prop="numero" width="55" align="center" fixed />
      <el-table-column label="Periodo" width="190" fixed>
        <template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}<div><el-tag size="small" :type="ESTADOS_VALORIZACION[row.estado][1]">{{ ESTADOS_VALORIZACION[row.estado][0] }}</el-tag></div></template>
      </el-table-column>
      <el-table-column v-for="[c, t, ancho] in COLUMNAS" :key="c" :label="t" :min-width="ancho" align="right" :fixed="c === 'cancelar' ? 'right' : false">
        <template #default="{ row }"><span :class="['neta', 'cancelar'].includes(c) ? 'font-semibold' : ''">{{ numeroS10(row[c]) }}</span></template>
      </el-table-column>
    </el-table>
    <p class="mt-2 text-sm text-gray-500">Las que no están cerradas todavía pueden cambiar. Los adelantos, deductivos y retención se restan.</p>
  </div>
</template>
