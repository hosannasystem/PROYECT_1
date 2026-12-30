<script setup>
import { computed } from 'vue'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'

/** Lo que tocaba avanzar según el cronograma contra lo valorizado, sin IGV. */
const props = defineProps({
  datos: { type: Object, required: true }, // de verMontos
  valorizacion: { type: Object, required: true },
})
const ESTADOS = { adelantada: ['Adelantada', 'success'], atrasada: ['Atrasada', 'danger'], al_dia: ['Al día', 'info'] }
const filas = computed(() => props.datos.avance.map((a) => ({ ...props.datos.valorizaciones.find((v) => v.id === a.id), ...a })))
const suya = computed(() => filas.value.find((f) => f.id === props.valorizacion.id))
const pct = (n) => `${numeroS10(n)} %`
</script>

<template>
  <el-empty v-if="!suya" description="Para comparar, la obra necesita un cronograma con la conformidad del residente." data-sin-cronograma />
  <div v-else>
    <div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-2" data-avance-val>
      <span>Al {{ fechaCorta(suya.hasta) }} la obra va</span>
      <el-tag :type="ESTADOS[suya.estado][1]" size="large" effect="dark" data-avance-estado>{{ ESTADOS[suya.estado][0] }}{{ suya.estado === 'al_dia' ? '' : ` ${pct(Math.abs(suya.diferencia))}` }}</el-tag>
      <span>Debía ir en <b>{{ pct(suya.programado.acumulado) }}</b></span>
      <span>Va en <b>{{ pct(suya.ejecutado.acumulado) }}</b></span>
    </div>
    <el-table :data="filas" row-key="id" border size="small" data-programado>
      <el-table-column label="N.º" prop="numero" width="55" align="center" fixed />
      <el-table-column label="Periodo" width="175" fixed><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</template></el-table-column>
      <el-table-column v-for="[c, t] in [['programado', 'Programado'], ['ejecutado', 'Ejecutado']]" :key="c" :label="t" align="center">
        <el-table-column label="% del periodo" min-width="105" align="right"><template #default="{ row }">{{ pct(row[c].periodo) }}</template></el-table-column>
        <el-table-column label="% acumulado" min-width="105" align="right"><template #default="{ row }"><b>{{ pct(row[c].acumulado) }}</b></template></el-table-column>
        <el-table-column :label="`Acumulado (${simboloMoneda(datos.moneda)})`" min-width="125" align="right"><template #default="{ row }">{{ numeroS10(row[c].monto_acumulado) }}</template></el-table-column>
      </el-table-column>
      <el-table-column label="Diferencia" align="center">
        <el-table-column label="%" min-width="85" align="right"><template #default="{ row }">{{ pct(row.diferencia) }}</template></el-table-column>
        <el-table-column :label="simboloMoneda(datos.moneda)" min-width="115" align="right"><template #default="{ row }">{{ numeroS10(row.diferencia_monto) }}</template></el-table-column>
        <el-table-column label="La obra va" min-width="105" align="center"><template #default="{ row }"><el-tag size="small" :type="ESTADOS[row.estado][1]">{{ ESTADOS[row.estado][0] }}</el-tag></template></el-table-column>
      </el-table-column>
    </el-table>
    <p class="mt-2 text-sm text-gray-500">Montos sin IGV. Lo programado sale del cronograma conforme, igual que en la curva S. Cada valorización cerrada se compara con el cronograma que valía cuando se cerró.</p>
  </div>
</template>
