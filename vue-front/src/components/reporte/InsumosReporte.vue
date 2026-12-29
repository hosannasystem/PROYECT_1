<script setup>
import { computed } from 'vue'
import { numeroS10 } from '@/utils/presupuesto'
import { conVale, insumoEscrito, tresDecimales } from '@/utils/reporteDiario'

/** Insumos de una partida: lo que da el APU, lo entregado con vales, lo consumido y lo que queda en campo. */
const props = defineProps({
  partida: { type: Object, required: true },
  escrito: { type: Object, required: true }, // lo de esta partida en DiaReporte: aquí se escribe .insumos
  edita: { type: Boolean, default: false },
})
const emit = defineEmits(['cambio'])

const suyo = computed(() => new Map(props.partida.insumos_partida.map((x) => [x.clave, x])))
/** El insumo maestro (el que se compra por sus detalles) solo se llena si se entregó o se usó con su propio nombre; el que no está en el APU, igual. */
const delApu = computed(() => props.partida.insumos_partida.filter((x) => x.obligatorio || conVale(x) || Number(x.otros_dias)))
const filas = computed(() => {
  const base = props.edita
    ? delApu.value.map((x) => ({ ...x, hoy: insumoEscrito(props.escrito.insumos[x.clave]) }))
    : props.partida.insumos.map((x) => ({ ...suyo.value.get(x.clave), ...x, hoy: Number(x.cantidad) }))
  const todas = base.map((x) => {
    const entregado = Number(x.entregado || 0)
    const total = tresDecimales(Number(x.otros_dias || 0) + (x.hoy || 0))
    return { ...x, entregado, total, saldo: tresDecimales(entregado - total) }
  })
  return agrupar(todas)
})
/** Cada maestro encima de sus detalles; si no se llena, sale solo con su cantidad del APU. */
function agrupar(todas) {
  const maestros = props.partida.insumos_partida.filter((x) => x.reemplazado && todas.some((f) => f.detalle_de === x.descripcion))
  const suyos = (m) => todas.filter((f) => f.detalle_de === m.descripcion)
  const deMaestro = (f) => maestros.find((m) => m.clave === f.clave || m.descripcion === f.detalle_de)
  const van = new Set()
  return todas.flatMap((f) => {
    const m = deMaestro(f)
    if (!m) return [f]
    if (van.has(m.clave)) return []
    van.add(m.clave)
    return [{ ...(todas.find((x) => x.clave === m.clave) || { ...m, soloCantidad: true }), maestro: true }, ...suyos(m)]
  })
}
/** Los últimos vales; el resto, al pasar el mouse. */
const VALES = 3
const textoVale = (v, row) => (row.vales.length > 1 ? `${v.numero}: ${numeroS10(v.cantidad, 4)}` : v.numero)
</script>

<template>
  <el-table :data="filas" row-key="clave" border size="small" data-tabla-insumos>
    <el-table-column label="Insumo" min-width="180">
      <template #default="{ row }">
        <b v-if="row.maestro" :data-maestro="row.descripcion">{{ row.descripcion }}</b>
        <span v-else :class="{ 'pl-4': row.detalle_de }">{{ row.descripcion }}</span>
        <span v-if="row.maestro" class="ml-1 text-xs text-gray-500">insumo maestro<template v-if="row.soloCantidad">: se llena en sus detalles</template></span>
        <span v-else-if="row.detalle_de" class="ml-1 text-xs text-gray-500">para {{ row.detalle_de }}</span>
        <span v-else-if="!row.en_apu" class="ml-1 text-xs text-gray-500">fuera del APU</span>
        <div v-if="row.saldo < 0" class="text-xs text-amber-600 dark:text-amber-400" :data-de-mas="row.descripcion">Se consumió {{ numeroS10(-row.saldo, 4) }} más de lo entregado con vales.<template v-if="edita && row.hoy > 0"> Corrígelo para poder enviar.</template></div>
        <div v-if="edita && !row.soloCantidad && !conVale(row)" class="text-xs text-gray-500" :data-sin-vale="row.descripcion">Sin vale entregado</div>
      </template>
    </el-table-column>
    <el-table-column label="Und." prop="unidad" width="75" />
    <el-table-column :label="`APU total (${numeroS10(partida.metrado, 4)} ${partida.unidad})`" width="100" align="right"><template #default="{ row }"><span :data-apu-total="row.descripcion">{{ row.apu_partida ? numeroS10(row.apu_partida, 4) : '-' }}</span></template></el-table-column>
    <el-table-column label="Consumido hoy" width="105" align="right">
      <template #default="{ row }">
        <template v-if="row.soloCantidad" />
        <el-input v-else-if="edita" v-model="escrito.insumos[row.clave]" size="small" inputmode="decimal" maxlength="13" :disabled="!conVale(row)" :title="conVale(row) ? '' : 'Sin vale entregado para esta partida'" class="derecha" :class="{ 'con-error': Number.isNaN(row.hoy) }" :data-insumo="row.descripcion" @input="emit('cambio')" />
        <b v-else>{{ numeroS10(row.hoy, 4) }}</b>
      </template>
    </el-table-column>
    <el-table-column label="Entregado con vales" width="105" align="right"><template #default="{ row }">{{ row.soloCantidad ? '' : numeroS10(row.entregado, 4) }}</template></el-table-column>
    <el-table-column label="N.° de vale" width="115">
      <template #default="{ row }">
        <div v-if="!row.soloCantidad && row.vales?.length" class="text-xs" :data-vales="row.descripcion">
          <div v-for="v in row.vales.slice(-VALES)" :key="v.numero">{{ textoVale(v, row) }}</div>
          <el-tooltip v-if="row.vales.length > VALES" placement="top">
            <template #content><div v-for="v in row.vales" :key="v.numero">{{ textoVale(v, row) }}</div></template>
            <span class="text-gray-500 underline decoration-dotted">y {{ row.vales.length - VALES }} más</span>
          </el-tooltip>
        </div>
      </template>
    </el-table-column>
    <el-table-column label="Consumido total" width="100" align="right"><template #default="{ row }">{{ row.soloCantidad ? '' : numeroS10(row.total, 4) }}</template></el-table-column>
    <el-table-column label="Saldo en campo" width="90" align="right">
      <template #default="{ row }"><b v-if="!row.soloCantidad" :class="{ 'text-amber-600 dark:text-amber-400': row.saldo < 0 }" :data-saldo="row.descripcion">{{ numeroS10(row.saldo, 4) }}</b></template>
    </el-table-column>
    <template #empty>No se escribieron insumos.</template>
  </el-table>
</template>

<style scoped>
.derecha :deep(input) { text-align: right; }
.con-error :deep(.el-input__wrapper) { box-shadow: 0 0 0 1px var(--el-color-danger) inset; }
</style>
