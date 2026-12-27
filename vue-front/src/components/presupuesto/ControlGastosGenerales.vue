<script setup>
import { computed } from 'vue'
import ComprasGasto from './ComprasGasto.vue'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/** Gastos generales del control del gasto, por monto: presupuestado, gastado, en trámite y saldo. Los que no se compran (sueldos) van aparte y no entran en el saldo. */
const props = defineProps({ datos: { type: Object, required: true }, moneda: { type: String, default: 'PEN' } })
const dinero = (v) => `${simboloMoneda(props.moneda)} ${numeroS10(v)}`
const tarjetas = computed(() => [
  { clave: 'presupuestado', texto: 'Gastos generales presupuestados' },
  { clave: 'gastado', texto: 'Gastado (órdenes aprobadas)' },
  { clave: 'en_tramite', texto: 'En trámite (por aprobar)' },
  { clave: 'saldo', texto: 'Saldo', rojo: Number(props.datos.total.saldo) < 0 },
])
</script>

<template>
  <el-empty v-if="!datos.filas.length && !datos.no_se_compran.length" description="Esta obra todavía no tiene gastos generales en su presupuesto" />
  <div v-else data-control-gastos>
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
        <div class="text-xs text-gray-500">{{ t.texto }}</div>
        <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total-gastos="t.clave">{{ dinero(datos.total[t.clave]) }}</div>
      </div>
    </div>
    <el-alert v-if="datos.total.sin_cambio" class="!mb-3" type="warning" show-icon :closable="false" title="Hay compras en otra moneda que no se sumaron porque falta el tipo de cambio de su fecha. Pide a Contabilidad o Logística que lo registre." />
    <p class="mb-2 text-xs text-gray-500">Abre la flecha de un gasto para ver sus requerimientos y órdenes.</p>
    <el-table :data="datos.filas" border size="small" row-key="id" data-tabla-control-gastos>
      <el-table-column type="expand">
        <template #default="{ row }">
          <div class="px-4 py-2">
            <ComprasGasto v-if="row.compras.length" :compras="row.compras" :moneda="moneda" />
            <span v-else class="text-gray-500">Todavía nadie pidió con cargo a este gasto.</span>
          </div>
        </template>
      </el-table-column>
      <el-table-column label="Ítem" prop="item" width="80" />
      <el-table-column label="Gasto general" min-width="260">
        <template #default="{ row }">
          <span :data-control-gasto="row.item">{{ row.descripcion }}</span>
          <div v-if="row.grupo" class="text-xs text-gray-500">{{ row.grupo }}</div>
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
    <section v-if="datos.no_se_compran.length" class="mt-6" data-no-se-compran>
      <h3 class="font-semibold">No se compran (sueldos y otros): {{ dinero(datos.no_se_compran_total) }}</h3>
      <p class="mb-2 text-sm text-gray-500">No pasan por requerimientos, así que aquí no hay su gasto. No están en los totales de arriba.</p>
      <el-table :data="datos.no_se_compran" border size="small" class="max-w-3xl">
        <el-table-column label="Ítem" prop="item" width="80" />
        <el-table-column label="Gasto general" prop="descripcion" min-width="260" />
        <el-table-column label="Presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
      </el-table>
    </section>
  </div>
</template>
