<script setup>
import { computed, ref } from 'vue'
import { ElMessage } from 'element-plus'
import TablaMontos from './TablaMontos.vue'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import ComprasGasto from './ComprasGasto.vue'
import { mesTexto } from '@/utils/horasObra'
import { guardarGastoServicio } from '@/api/controlGasto'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * Control del gasto por monto: presupuestado, gastado, en trámite y saldo de
 * los gastos generales (con lo pagado en las planillas mensuales) y, en TYM, también del costo directo (con `directo`).
 * Aparte, sin entrar en el saldo: lo «Reembolsable» de TYM (el cliente paga el
 * gasto real) y lo que no se compra (sueldos).
 */
const props = defineProps({ datos: { type: Object, required: true }, moneda: { type: String, default: 'PEN' }, directo: { type: Boolean, default: false }, proyectoId: { type: Number, default: null }, puedeEditar: { type: Boolean, default: false } })
const emit = defineEmits(['cambio'])
const nombre = computed(() => (props.directo ? 'Partida' : 'Gasto general'))
const reembolsables = computed(() => props.datos.reembolsables)
const dinero = (v) => `${simboloMoneda(props.moneda)} ${numeroS10(v)}`
/** Las órdenes de las valorizaciones de alimentación y de hospedaje: a qué gasto general van. */
const servicios = computed(() => props.datos.servicios || [])
const lineaDe = (s) => s.lineas.find((l) => l.id === s.gasto_id)
const guardando = ref(false)
async function elegirLinea(servicio, id) {
  guardando.value = true
  try {
    ElMessage.success((await guardarGastoServicio(props.proyectoId, servicio, id)).message)
    emit('cambio')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
const sinLinea = computed(() => props.datos.personal_sin_linea)
const conPersonal = computed(() => !!sinLinea.value || [...props.datos.filas, ...reembolsables.value.filas].some((f) => f.personal))
/** Líneas con una orden y también personal: podrían ser la misma persona. */
const dobles = computed(() => props.datos.filas.filter((f) => f.personal && f.compras.some((c) => c.orden)).map((f) => `${f.item} ${f.descripcion}`))
const tarjetas = computed(() => [
  { clave: 'presupuestado', texto: `${props.directo ? 'Costo directo presupuestado' : 'Gastos generales presupuestados'}${reembolsables.value.filas.length || props.datos.no_se_compran.length ? ' (lo que se compra)' : ''}` },
  { clave: 'gastado', texto: conPersonal.value ? 'Gastado (órdenes aprobadas y planilla)' : 'Gastado (órdenes aprobadas)' },
  { clave: 'en_tramite', texto: 'En trámite (por aprobar o recibido sin orden)' },
  { clave: 'saldo', texto: 'Saldo', rojo: Number(props.datos.total.saldo) < 0 },
])
</script>

<template>
  <el-empty v-if="!datos.filas.length && !sinLinea && !servicios.length && !datos.no_se_compran.length && !reembolsables.filas.length" :description="`Esta obra todavía no tiene ${directo ? 'costo directo' : 'gastos generales'} en su presupuesto`" />
  <div v-else :data-control-gastos="directo ? 'directo' : 'generales'">
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
        <div class="text-xs text-gray-500">{{ t.texto }}</div>
        <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total-gastos="t.clave">{{ dinero(datos.total[t.clave]) }}</div>
      </div>
    </div>
    <el-alert v-if="datos.total.sin_cambio || reembolsables.total.sin_cambio" class="!mb-3" type="warning" show-icon :closable="false" title="Hay compras en otra moneda que no se sumaron porque falta el tipo de cambio de su fecha. Pide a Contabilidad o Logística que lo registre." />
    <el-alert v-if="dobles.length" class="!mb-3" type="warning" show-icon :closable="false" :title="`Con orden y también con personal de la planilla: ${dobles.join('; ')}. Revisa que no sea la misma persona contada dos veces.`" data-aviso-doble />
    <p class="mb-2 text-xs text-gray-500">Abre la flecha de una fila para ver sus requerimientos y órdenes{{ conPersonal ? ', y lo pagado en la planilla' : '' }}.</p>
    <TablaMontos v-if="datos.filas.length" :filas="datos.filas" :moneda="moneda" :nombre="nombre" data-tabla-control-gastos />
    <section v-for="s in servicios" :key="s.de" class="mt-4 rounded-lg border p-3 text-sm" :class="s.sin_linea ? 'border-amber-300 bg-amber-50 dark:border-amber-700 dark:bg-amber-950/30' : 'border-gray-200 dark:border-gray-700'" :data-servicio="s.de">
      <div class="flex flex-wrap items-center gap-2">
        <span><b>{{ s.de === 'hospedaje' ? 'Hospedaje' : 'Alimentación' }} del personal:</b> las órdenes de sus valorizaciones van a</span>
        <el-select v-if="puedeEditar" :model-value="s.gasto_id ?? undefined" filterable size="small" :loading="guardando" :disabled="guardando" placeholder="Elige el gasto general" class="!w-96 max-w-full" :data-linea="s.de" @change="(id) => elegirLinea(s.de, id)"><el-option v-for="l in s.lineas" :key="l.id" :value="l.id" :label="`${l.item} ${l.descripcion}`" /></el-select>
        <b v-else>{{ lineaDe(s) ? `${lineaDe(s).item} ${lineaDe(s).descripcion}` : 'ninguna línea todavía' }}</b>
      </div>
      <template v-if="s.sin_linea"><p class="my-1 text-gray-600 dark:text-gray-300">Falta elegir a qué gasto general va{{ puedeEditar ? '' : ': lo hace el administrador corporativo' }}. Mientras tanto cuenta en los totales de arriba, sin línea.</p><ComprasGasto :compras="s.sin_linea.compras" :moneda="moneda" /></template>
    </section>
    <section v-if="sinLinea" class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-700 dark:bg-amber-950/30" data-personal-sin-linea>
      <div class="flex flex-wrap items-baseline justify-between gap-2"><b>Personal sin línea en el presupuesto</b><b class="text-red-600">{{ dinero(sinLinea.gastado) }}</b></div>
      <p class="text-gray-600 dark:text-gray-300">
        {{ sinLinea.personal.personas === 1 ? '1 persona' : `${sinLinea.personal.personas} personas` }} de la planilla del régimen general. Está sumado en los totales de arriba.
        <template v-if="sinLinea.personal.por_elegir">Falta elegir a qué gasto general {{ sinLinea.personal.por_elegir === 1 ? 'va 1' : `van ${sinLinea.personal.por_elegir}` }}: lo hace el administrador corporativo en Planillas → Régimen general.</template>
      </p>
      <ul class="list-disc pl-5 text-gray-600 dark:text-gray-300"><li v-for="m in sinLinea.personal.meses" :key="m.mes">{{ mesTexto(m.mes) }}: {{ dinero(m.monto) }}</li></ul>
    </section>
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
        <el-table-column label="Costo presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
      </el-table>
    </section>
  </div>
</template>
