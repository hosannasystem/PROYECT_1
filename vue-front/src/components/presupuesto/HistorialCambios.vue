<script setup>
import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { cambiosPresupuesto, cambiosGastos } from '@/api/presupuestos'
import { numeroS10, diferenciasCambio, diferenciasGasto } from '@/utils/presupuesto'

/** Historial de cambios del presupuesto (o, con `gastos`, de los gastos generales), o de una sola fila: qué cambió, quién, cuándo, motivo y documento. */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  proyecto: { type: Object, default: null },
  partida: { type: Object, default: null },
  simbolo: { type: String, default: 'S/' },
  gastos: { type: Boolean, default: false },
})
const visible = defineModel({ type: Boolean, default: false })
const cambios = ref([])
const total = ref(0)
const porPagina = ref(50)
const pagina = ref(1)
const cargando = ref(false)

async function cargar() {
  cargando.value = true
  try {
    const r = await (props.gastos ? cambiosGastos : cambiosPresupuesto)(props.quien, props.proyecto.id, props.partida?.id, pagina.value)
    cambios.value = r.cambios
    total.value = r.total
    porPagina.value = r.por_pagina
  } catch {
    ElMessage.error('No se pudo cargar el historial.')
  } finally {
    cargando.value = false
  }
}
watch(visible, (abierta) => {
  if (!abierta) return
  cambios.value = []
  pagina.value = 1
  cargar()
})
const TIPOS = { nueva: ['Partida nueva', 'success'], partida: ['Partida', 'primary'], apu: ['APU', 'warning'], nuevo: ['Gasto nuevo', 'success'], gasto: ['Gasto', 'primary'], resumen: ['Resumen', 'warning'] }
const fecha = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
</script>

<template>
  <el-dialog v-model="visible" :title="partida ? `Cambios de ${partida.item} ${partida.descripcion}` : gastos ? 'Historial de cambios de los gastos generales' : 'Historial de cambios del presupuesto'" width="min(1100px, 96vw)" top="5vh">
    <el-table v-loading="cargando" :data="cambios" border size="small" max-height="65vh" empty-text="Todavía no hay cambios" data-tabla-cambios>
      <el-table-column label="Fecha y persona" width="160"><template #default="{ row }">{{ fecha(row.cambiado_en) }}<div class="text-gray-500">{{ row.cambiado_nombre }}</div></template></el-table-column>
      <el-table-column :label="gastos ? 'Gasto' : 'Partida'" width="210">
        <template #default="{ row }"><b>{{ row.despues.item }}</b> {{ row.despues.descripcion ?? 'Utilidad y otros costos' }}<div><el-tag size="small" :type="TIPOS[row.tipo][1]">{{ TIPOS[row.tipo][0] }}</el-tag></div></template>
      </el-table-column>
      <el-table-column label="Qué cambió" min-width="280">
        <template #default="{ row }">
          <div v-for="(d, i) in (gastos ? diferenciasGasto : diferenciasCambio)(row)" :key="i" data-diferencia><span class="text-gray-500">{{ d.campo }}:</span> <template v-if="d.antes !== null"><span class="line-through">{{ d.antes }}</span> → </template><b>{{ d.despues }}</b></div>
        </template>
      </el-table-column>
      <el-table-column label="Motivo" width="180"><template #default="{ row }">{{ row.motivo }}<div v-if="row.documento" class="text-gray-500">Doc. {{ row.documento }}</div></template></el-table-column>
      <el-table-column :label="gastos ? 'Total con IGV' : 'Total del presupuesto'" width="150" align="right"><template #default="{ row }"><span class="text-gray-500">{{ simbolo }} {{ numeroS10(row.total_antes) }}</span><div><b>{{ simbolo }} {{ numeroS10(row.total_despues) }}</b></div></template></el-table-column>
    </el-table>
    <el-pagination v-if="total > porPagina" v-model:current-page="pagina" class="mt-3" layout="prev, pager, next" :total="total" :page-size="porPagina" @current-change="cargar" />
  </el-dialog>
</template>
