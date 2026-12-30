<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/** Un tipo de horas (HH o HM): lo que falta enlazar, los totales y cada fila presupuestada contra real, con sus meses. */
const props = defineProps({
  tipo: { type: String, required: true },
  datos: { type: Object, required: true },
  moneda: { type: String, default: 'PEN' },
  puedeEditar: { type: Boolean, default: false },
  mes: { type: Function, required: true },
})
const emit = defineEmits(['enlazar'])
const hh = computed(() => props.tipo === 'hh')
const que = computed(() => (hh.value ? 'cargo' : 'equipo'))
const dinero = (v) => `${simboloMoneda(props.moneda)} ${numeroS10(v)}`
const tarjetas = computed(() => {
  const t = props.datos.total
  return [
    { clave: 'presupuestadas', texto: 'Horas presupuestadas', valor: numeroS10(t.presupuestadas), abajo: dinero(t.monto) },
    { clave: 'reales', texto: hh.value ? 'Horas trabajadas (tareo)' : 'Horas de horómetro (partes diarios)', valor: numeroS10(t.reales), abajo: `${dinero(t.monto_real)} a precio del presupuesto` },
    { clave: 'saldo', texto: 'Saldo de horas', valor: numeroS10(t.saldo), rojo: Number(t.saldo) < 0 },
    { clave: 'avance', texto: 'Usado', valor: Number(t.presupuestadas) ? `${numeroS10((Number(t.reales) * 100) / Number(t.presupuestadas))} %` : '—' },
  ]
})

// ───── Enlazar: se propone la fila más parecida y la persona confirma ─────
const elegidas = ref({}) // clave → partida
watch(() => props.datos, (d) => {
  elegidas.value = Object.fromEntries(d.sin_enlazar.map((x) => [x.clave, elegidas.value[x.clave] ?? x.sugerida]))
}, { immediate: true })
function guardar() {
  const enlaces = props.datos.sin_enlazar.filter((x) => elegidas.value[x.clave]).map((x) => ({ clave: x.clave, partida_id: elegidas.value[x.clave] }))
  if (!enlaces.length) return ElMessage.warning(`Elige la fila de al menos un ${que.value}.`)
  emit('enlazar', enlaces, enlaces.length === 1 ? 'Enlace guardado.' : `${enlaces.length} enlaces guardados.`)
}
const soltar = (clave) => emit('enlazar', [{ clave, partida_id: null }], `${clave} quedó sin enlazar: elige arriba su nueva fila.`)
</script>

<template>
  <div>
    <section v-if="datos.sin_enlazar.length" class="mb-5 rounded-lg border border-amber-300 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-950/30" data-sin-enlazar>
      <h3 class="font-semibold">{{ hh ? 'Cargos del tareo' : 'Equipos de los partes diarios' }} sin enlazar</h3>
      <p class="mb-2 text-sm text-gray-600 dark:text-gray-300">
        Sus horas todavía no se comparan.
        <template v-if="puedeEditar">Elige a qué fila del presupuesto va cada {{ que }} (te proponemos la más parecida: revísala) y pulsa «Guardar enlaces». Se hace una sola vez.</template>
        <template v-else>Los enlaza quien maneja el presupuesto de la obra.</template>
      </p>
      <el-table :data="datos.sin_enlazar" border size="small" class="max-w-4xl">
        <el-table-column :label="hh ? 'Cargo en el tareo' : 'Equipo'" prop="clave" min-width="200" />
        <el-table-column :label="hh ? 'Trabajadores' : 'Unidades'" prop="cuantos" width="105" align="center" />
        <el-table-column label="Horas" width="100" align="right"><template #default="{ row }">{{ numeroS10(row.horas) }}</template></el-table-column>
        <el-table-column v-if="puedeEditar" label="Fila del presupuesto" min-width="300">
          <template #default="{ row }">
            <el-select v-model="elegidas[row.clave]" filterable clearable size="small" placeholder="Elige" class="w-full" :data-enlazar="row.clave">
              <el-option v-for="p in datos.filas" :key="p.id" :value="p.id" :label="`${p.item} ${p.descripcion}`" />
            </el-select>
          </template>
        </el-table-column>
      </el-table>
      <el-button v-if="puedeEditar" type="primary" size="small" class="mt-2" data-boton="guardar-enlaces" @click="guardar">Guardar enlaces</el-button>
    </section>

    <el-empty v-if="!datos.filas.length" :description="`Este presupuesto no tiene filas con unidad ${tipo.toUpperCase()}`" />
    <template v-else>
      <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
          <div class="text-xs text-gray-500">{{ t.texto }}</div>
          <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total-horas="t.clave">{{ t.valor }}</div>
          <div v-if="t.abajo" class="text-xs text-gray-500">{{ t.abajo }}</div>
        </div>
      </div>
      <p class="mb-2 text-xs text-gray-500">
        Abre la flecha de una fila para ver sus horas mes a mes.
        <template v-if="hh">Solo cuentan los días trabajados; los días libres, permisos y descansos pagados se dicen aparte.</template>
      </p>
      <el-table :data="datos.filas" border size="small" row-key="id" data-tabla-horas>
        <el-table-column type="expand">
          <template #default="{ row }">
            <div class="px-4 py-2">
              <el-table v-if="row.meses.length" :data="row.meses" border size="small" class="max-w-3xl" data-horas-meses>
                <el-table-column label="Mes" min-width="130"><template #default="{ row: m }">{{ mes(m.mes) }}</template></el-table-column>
                <el-table-column :label="hh ? 'Trabajadores' : 'Unidades'" prop="cuantos" width="110" align="center" />
                <el-table-column v-if="row.por_mes" label="Presupuestado al mes" width="150" align="right"><template #default>{{ numeroS10(row.por_mes) }}</template></el-table-column>
                <el-table-column label="Real" width="110" align="right"><template #default="{ row: m }"><b :class="{ 'text-red-600': row.por_mes && Number(m.horas) > Number(row.por_mes) }">{{ numeroS10(m.horas) }}</b></template></el-table-column>
                <el-table-column v-if="hh" label="Pagadas sin trabajar" width="150" align="right"><template #default="{ row: m }">{{ Number(m.otras) ? numeroS10(m.otras) : '' }}</template></el-table-column>
              </el-table>
              <span v-else class="text-gray-500">Todavía no tiene horas reales.</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Ítem" prop="item" width="80" />
        <el-table-column label="Partida" min-width="260">
          <template #default="{ row }">
            <span :data-fila-horas="row.item">{{ row.descripcion }}</span>
            <el-tag v-if="!row.valoriza" size="small" type="info" class="ml-1">No se valoriza</el-tag>
            <el-tag v-if="row.pasa" size="small" type="danger" class="ml-1" data-pasa-horas>Pasa lo presupuestado</el-tag>
            <div v-if="row.enlazados.length" class="mt-1 flex flex-wrap gap-1">
              <el-tag v-for="c in row.enlazados" :key="c" size="small" type="success" :closable="puedeEditar" :title="puedeEditar ? 'Con la × se suelta, para elegir otra fila' : ''" :data-enlazado="c" @close="soltar(c)">{{ c }}</el-tag>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Horas presupuestadas" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestadas) }}</template></el-table-column>
        <el-table-column label="Reales" width="105" align="right"><template #default="{ row }"><b :data-reales="row.item">{{ numeroS10(row.reales) }}</b></template></el-table-column>
        <el-table-column label="Saldo" width="110" align="right"><template #default="{ row }"><span :class="{ 'font-semibold text-red-600': row.pasa }">{{ numeroS10(row.saldo) }}</span></template></el-table-column>
        <el-table-column label="Usado" width="85" align="right"><template #default="{ row }">{{ row.avance === null ? '' : `${row.avance} %` }}</template></el-table-column>
        <el-table-column :label="`Presupuesto ${simboloMoneda(moneda)}`" width="125" align="right"><template #default="{ row }">{{ numeroS10(row.monto) }}</template></el-table-column>
        <el-table-column :label="`Reales × precio ${simboloMoneda(moneda)}`" width="125" align="right"><template #default="{ row }">{{ numeroS10(row.monto_real) }}</template></el-table-column>
      </el-table>
    </template>
  </div>
</template>
