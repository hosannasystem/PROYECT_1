<script setup>
import { computed } from 'vue'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/**
 * Lo que se compró para la obra sin estar en su presupuesto: de qué centro de costo adicional es, de dónde
 * sale el dinero y quién lo decidió. Y la utilidad que queda.
 */
const props = defineProps({ datos: { type: Object, required: true }, moneda: { type: String, default: 'PEN' }, puedeDecidir: { type: Boolean, default: false } })
const dinero = (v) => `${simboloMoneda(props.moneda)} ${numeroS10(v)}`
const sumar = (filas) => filas.reduce((s, f) => s + Math.round(Number(f.monto || 0) * 100), 0) / 100
const ESPERA = { orden: 'Se decide cuando su orden se mande a aprobar', conformidad: 'Se decide cuando el presupuesto esté conforme' }
const porDecidir = computed(() => props.datos.compras.filter((f) => !f.decision))
const deOtros = computed(() => props.datos.compras.filter((f) => f.decision && f.decision.destino !== 'utilidad'))
const tarjetas = computed(() => [
  { clave: 'prevista', texto: 'Utilidad prevista', valor: props.datos.utilidad.prevista },
  { clave: 'usada', texto: 'Compras pagadas con la utilidad', valor: props.datos.utilidad.usada },
  { clave: 'queda', texto: 'Utilidad que queda', valor: props.datos.utilidad.queda, rojo: Number(props.datos.utilidad.queda) < 0 },
  { clave: 'por_decidir', texto: `Por decidir (${porDecidir.value.length})`, valor: sumar(porDecidir.value) },
])
/** Lo comprado de cada centro de costo adicional y a dónde se cargó. */
const porCentro = computed(() => {
  const grupos = props.datos.compras.reduce((m, f) => m.set(f.centro || '', [...(m.get(f.centro || '') || []), f]), new Map())
  return [...grupos].sort(([a], [b]) => !a - !b || a.localeCompare(b, 'es', { numeric: true })).map(([centro, filas]) => ({
    centro, compras: filas.length, monto: sumar(filas), sin_cambio: filas.some((f) => f.monto === null),
    ...Object.fromEntries(['utilidad', 'partida', 'gasto'].map((d) => [d, sumar(filas.filter((f) => f.decision?.destino === d))])), por_decidir: sumar(filas.filter((f) => !f.decision)),
  }))
})
const PARTES = [['utilidad', 'De la utilidad'], ['partida', 'De partidas'], ['gasto', 'De gastos generales'], ['por_decidir', 'Por decidir']]
</script>

<template>
  <div data-fuera-gasto>
    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
      <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
        <div class="text-xs text-gray-500">{{ t.texto }}</div>
        <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total-fuera="t.clave">{{ dinero(t.valor) }}</div>
      </div>
    </div>
    <p class="mb-3 text-sm text-gray-500">La utilidad que queda solo descuenta estas compras: no cuenta si alguna partida gasta más o menos de lo presupuestado.<template v-if="deOtros.length"> Otras compras por {{ dinero(sumar(deOtros)) }} salen de partidas o gastos generales y ya están en su saldo.</template></p>
    <el-alert v-if="datos.compras.some((f) => f.monto === null)" class="!mb-3" type="warning" show-icon :closable="false" title="Hay compras en otra moneda que no se sumaron porque falta el tipo de cambio de su fecha. Pide a Contabilidad o Logística que lo registre." />
    <template v-if="datos.compras.length">
      <h3 class="mb-1 font-semibold">Por centro de costo</h3>
      <el-table :data="porCentro" row-key="centro" border size="small" class="mb-5" data-tabla-por-centro>
        <el-table-column label="Centro de costo adicional" min-width="240"><template #default="{ row }"><b v-if="row.centro">{{ row.centro }}</b><span v-else class="text-gray-500">Sin centro de costo</span><div v-if="row.sin_cambio" class="text-xs text-red-600">falta tipo de cambio</div></template></el-table-column>
        <el-table-column label="Compras" prop="compras" width="90" align="right" />
        <el-table-column label="Monto sin IGV" width="125" align="right"><template #default="{ row }"><b>{{ numeroS10(row.monto) }}</b></template></el-table-column>
        <el-table-column v-for="[c, t] in PARTES" :key="c" :label="t" width="145" align="right"><template #default="{ row }">{{ row[c] ? numeroS10(row[c]) : '' }}</template></el-table-column>
      </el-table>
      <h3 class="mb-1 font-semibold">Compra por compra</h3>
    </template>
    <el-table :data="datos.compras" row-key="id" border size="small" empty-text="No hay compras fuera del presupuesto" data-tabla-fuera-gasto>
      <el-table-column label="Requerimiento" width="160"><template #default="{ row }">{{ row.requerimiento }}<div class="text-gray-500">{{ fechaCorta(row.fecha) }} · {{ row.area }}</div></template></el-table-column>
      <el-table-column label="Qué se compró" min-width="210"><template #default="{ row }">{{ numeroS10(row.cantidad, 4) }} {{ row.unidad }} · <b>{{ row.descripcion }}</b><div class="text-gray-500">{{ row.centro ? `Centro ${row.centro}` : 'Se pidió sin decir a qué se carga' }}</div></template></el-table-column>
      <el-table-column label="Orden" min-width="180">
        <template #default="{ row }">
          <div v-for="o in row.ordenes" :key="o.numero">{{ o.numero }} · {{ o.estado_texto }}<div class="text-gray-500">{{ o.proveedor }}</div></div>
          <div v-for="g in row.guias" :key="g"><span class="text-amber-600">Recibido sin orden</span> · guía {{ g }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Monto sin IGV" width="125" align="right"><template #default="{ row }"><b v-if="row.monto !== null">{{ dinero(row.monto) }}</b><span v-else class="text-red-600">Falta tipo de cambio</span></template></el-table-column>
      <el-table-column label="Sale de" min-width="230">
        <template #default="{ row }">
          <template v-if="row.decision"><b>{{ row.decision.texto }}</b><div v-if="row.decision.nota" class="text-gray-500">{{ row.decision.nota }}</div><div class="text-gray-500">Lo decidió {{ row.decision.nombre }} · {{ fechaHora(row.decision.en).texto }}</div></template>
          <span v-else-if="row.espera" class="text-gray-500">{{ ESPERA[row.espera] }}</span>
          <template v-else><el-tag size="small" type="warning">Por decidir</el-tag> <router-link v-if="puedeDecidir" to="/empleado/fuera-presupuesto" class="text-brand-primary underline dark:text-blue-300" data-ir-decidir>Decidir</router-link><div v-else class="text-gray-500">Lo decide el administrador corporativo</div></template>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>
