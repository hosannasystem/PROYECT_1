<script setup>
import { computed } from 'vue'
import { Delete } from '@element-plus/icons-vue'
import { numeroS10 } from '@/utils/presupuesto'
import { insumoApu, insumoEscrito, tresDecimales } from '@/utils/reporteDiario'

/** Insumos de una partida: lo que da el APU, lo entregado con vales, lo consumido y lo que queda en campo. */
const props = defineProps({
  partida: { type: Object, required: true },
  escrito: { type: Object, required: true }, // lo de esta partida en DiaReporte: aquí se escriben .insumos y .otrosInsumos
  edita: { type: Boolean, default: false },
  otros: { type: Array, default: () => [] },
})
const emit = defineEmits(['cambio'])

const suyo = computed(() => new Map(props.partida.insumos_partida.map((x) => [x.clave, x])))
/** Al llenar, el que se compra por sus detalles solo sale si se entregó o se usó con su propio nombre. */
const delApu = computed(() => props.partida.insumos_partida.filter((x) => !x.reemplazado || Number(x.entregado) || Number(x.otros_dias) || x.clave in props.escrito.insumos))
const filas = computed(() => {
  const base = props.edita
    ? [...delApu.value.map((x) => ({ ...x, apu: insumoApu(x, props.escrito.metrado), hoy: insumoEscrito(props.escrito.insumos[x.clave]) })),
        ...props.escrito.otrosInsumos.map((x) => ({ ...x, agregado: true, apu: null, hoy: insumoEscrito(props.escrito.insumos[x.clave]) }))]
    : props.partida.insumos.map((x) => ({ ...suyo.value.get(x.clave), ...x, apu: x.apu === null ? null : Number(x.apu), hoy: Number(x.cantidad) }))
  const todas = base.map((x) => {
    const entregado = Number(x.entregado || 0)
    const total = tresDecimales(Number(x.otros_dias || 0) + (x.hoy || 0))
    return { ...x, entregado, total, saldo: tresDecimales(entregado - total) }
  })
  return props.edita ? [...todas, { agregar: true, clave: '+' }] : todas
})
const porAgregar = computed(() => props.otros.filter((o) => !filas.value.some((f) => f.clave === o.clave)))
function agregar(clave) {
  props.escrito.otrosInsumos.push(props.otros.find((o) => o.clave === clave))
}
function quitar(clave) {
  props.escrito.otrosInsumos = props.escrito.otrosInsumos.filter((x) => x.clave !== clave)
  delete props.escrito.insumos[clave]
  emit('cambio')
}
</script>

<template>
  <el-table :data="filas" row-key="clave" border size="small" data-tabla-insumos>
    <el-table-column label="Insumo" min-width="180">
      <template #default="{ row }">
        <el-select v-if="row.agregar" :model-value="null" filterable size="small" placeholder="Agregar otro insumo" data-agregar-insumo @change="agregar">
          <el-option v-for="o in porAgregar" :key="o.clave" :value="o.clave" :label="`${o.descripcion} (${o.unidad})`" />
        </el-select>
        <template v-else>
          {{ row.descripcion }}
          <span v-if="row.detalle_de" class="text-xs text-gray-500">para {{ row.detalle_de }}</span>
          <span v-else-if="!row.en_apu" class="text-xs text-gray-500">fuera del APU</span>
          <el-button v-if="row.agregado" link type="danger" size="small" :icon="Delete" class="ml-1" aria-label="Quitar" @click="quitar(row.clave)" />
          <div v-if="row.saldo < 0" class="text-xs text-amber-600 dark:text-amber-400" :data-de-mas="row.descripcion">Se consumió {{ numeroS10(-row.saldo, 4) }} más de lo entregado con vales.</div>
        </template>
      </template>
    </el-table-column>
    <el-table-column label="Und." prop="unidad" width="75" />
    <el-table-column :label="`APU total (${numeroS10(partida.metrado, 4)} ${partida.unidad})`" width="100" align="right"><template #default="{ row }"><span v-if="!row.agregar" :data-apu-total="row.descripcion">{{ row.apu_partida ? numeroS10(row.apu_partida, 4) : '-' }}</span></template></el-table-column>
    <el-table-column label="APU de hoy" width="85" align="right"><template #default="{ row }">{{ row.agregar ? '' : row.apu === null ? '-' : numeroS10(row.apu, 4) }}</template></el-table-column>
    <el-table-column label="Consumido hoy" width="105" align="right">
      <template #default="{ row }">
        <template v-if="row.agregar" />
        <el-input v-else-if="edita" v-model="escrito.insumos[row.clave]" size="small" inputmode="decimal" maxlength="13" class="derecha" :class="{ 'con-error': Number.isNaN(row.hoy) }" :data-insumo="row.descripcion" @input="emit('cambio')" />
        <b v-else>{{ numeroS10(row.hoy, 4) }}</b>
      </template>
    </el-table-column>
    <el-table-column label="Entregado con vales" width="105" align="right"><template #default="{ row }">{{ row.agregar ? '' : numeroS10(row.entregado, 4) }}</template></el-table-column>
    <el-table-column label="Consumido total" width="100" align="right"><template #default="{ row }">{{ row.agregar ? '' : numeroS10(row.total, 4) }}</template></el-table-column>
    <el-table-column label="Saldo en campo" width="90" align="right">
      <template #default="{ row }"><b v-if="!row.agregar" :class="{ 'text-amber-600 dark:text-amber-400': row.saldo < 0 }" :data-saldo="row.descripcion">{{ numeroS10(row.saldo, 4) }}</b></template>
    </el-table-column>
    <template #empty>No se escribieron insumos.</template>
  </el-table>
</template>

<style scoped>
.derecha :deep(input) { text-align: right; }
.con-error :deep(.el-input__wrapper) { box-shadow: 0 0 0 1px var(--el-color-danger) inset; }
</style>
