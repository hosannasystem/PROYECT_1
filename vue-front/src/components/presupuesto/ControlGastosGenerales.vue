<script setup>
import { computed } from 'vue'
import TablaMontos from './TablaMontos.vue'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/**
 * Control del gasto por monto: presupuestado, gastado, en trámite y saldo de
 * los gastos generales y, en TYM, también del costo directo (con `directo`).
 * Aparte, sin entrar en el saldo: lo «Reembolsable» de TYM (el cliente paga el
 * gasto real) y lo que no se compra (sueldos).
 */
const props = defineProps({ datos: { type: Object, required: true }, moneda: { type: String, default: 'PEN' }, directo: { type: Boolean, default: false } })
const nombre = computed(() => (props.directo ? 'Partida' : 'Gasto general'))
const reembolsables = computed(() => props.datos.reembolsables)
const dinero = (v) => `${simboloMoneda(props.moneda)} ${numeroS10(v)}`
const tarjetas = computed(() => [
  { clave: 'presupuestado', texto: `${props.directo ? 'Costo directo presupuestado' : 'Gastos generales presupuestados'}${reembolsables.value.filas.length || props.datos.no_se_compran.length ? ' (lo que se compra)' : ''}` },
  { clave: 'gastado', texto: 'Gastado (órdenes aprobadas)' },
  { clave: 'en_tramite', texto: 'En trámite (por aprobar o recibido sin orden)' },
  { clave: 'saldo', texto: 'Saldo', rojo: Number(props.datos.total.saldo) < 0 },
])
</script>

<template>
  <el-empty v-if="!datos.filas.length && !datos.no_se_compran.length && !reembolsables.filas.length" :description="`Esta obra todavía no tiene ${directo ? 'costo directo' : 'gastos generales'} en su presupuesto`" />
  <div v-else :data-control-gastos="directo ? 'directo' : 'generales'">
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
        <div class="text-xs text-gray-500">{{ t.texto }}</div>
        <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total-gastos="t.clave">{{ dinero(datos.total[t.clave]) }}</div>
      </div>
    </div>
    <el-alert v-if="datos.total.sin_cambio || reembolsables.total.sin_cambio" class="!mb-3" type="warning" show-icon :closable="false" title="Hay compras en otra moneda que no se sumaron porque falta el tipo de cambio de su fecha. Pide a Contabilidad o Logística que lo registre." />
    <p class="mb-2 text-xs text-gray-500">Abre la flecha de una fila para ver sus requerimientos y órdenes.</p>
    <TablaMontos v-if="datos.filas.length" :filas="datos.filas" :moneda="moneda" :nombre="nombre" data-tabla-control-gastos />
    <section v-if="reembolsables.filas.length" class="mt-6" data-reembolsables>
      <h3 class="font-semibold">Reembolsable: gastado {{ dinero(reembolsables.total.gastado) }} de {{ dinero(reembolsables.total.presupuestado) }}</h3>
      <p class="mb-2 text-sm text-gray-500">El cliente paga el gasto real según las facturas: lo gastado es lo que se le cobra. En trámite {{ dinero(reembolsables.total.en_tramite) }}. No está en los totales de arriba.</p>
      <TablaMontos :filas="reembolsables.filas" :moneda="moneda" :nombre="nombre" />
    </section>
    <section v-if="datos.no_se_compran.length" class="mt-6" data-no-se-compran>
      <h3 class="font-semibold">No se compran ({{ directo ? 'mano de obra, equipos propios y otros' : 'sueldos y otros' }}): {{ dinero(datos.no_se_compran_total) }}</h3>
      <p class="mb-2 text-sm text-gray-500">No pasan por requerimientos, así que aquí no hay su gasto. No están en los totales de arriba.<template v-if="directo"> Sus horas se comparan en la pestaña «Horas (HH y HM)».</template></p>
      <el-table :data="datos.no_se_compran" border size="small" class="max-w-3xl">
        <el-table-column label="Ítem" prop="item" width="80" />
        <el-table-column :label="nombre" prop="descripcion" min-width="260" />
        <el-table-column label="Presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
      </el-table>
    </section>
  </div>
</template>
