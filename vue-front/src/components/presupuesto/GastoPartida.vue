<script setup>
import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { verGastoPartida } from '@/api/controlGasto'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import ComprasGasto from './ComprasGasto.vue'

/** Una partida del control del gasto: cada insumo, su complemento, lo pedido y sus órdenes. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyectoId: { type: Number, default: null }, partida: { type: Object, default: null } })
const visible = defineModel({ type: Boolean, default: false })
const datos = ref(null)
const cargando = ref(false)

watch(visible, async (v) => {
  if (!v) return
  datos.value = null
  cargando.value = true
  try {
    datos.value = await verGastoPartida(props.quien, props.proyectoId, props.partida.id)
  } catch {
    ElMessage.error('No se pudo cargar la partida.')
  } finally {
    cargando.value = false
  }
})
const dinero = (v) => `${simboloMoneda(datos.value.moneda)} ${numeroS10(v)}`
</script>

<template>
  <el-dialog v-model="visible" :title="partida ? `${partida.item} ${partida.descripcion}` : ''" width="min(1200px, 97vw)" top="4vh" data-gasto-partida>
    <div v-loading="cargando" class="min-h-24">
      <template v-if="datos">
        <el-table :data="datos.insumos" border size="small" row-key="insumo" empty-text="Sin insumos materiales" data-tabla-gasto-insumos>
          <el-table-column type="expand">
            <template #default="{ row }">
              <div class="space-y-2 px-4 py-2">
                <div v-if="row.complemento.length" data-complemento-gasto>
                  <b>Cómo se previó comprar</b><template v-if="Number(row.complemento_costo)"> ({{ dinero(row.complemento_costo) }})</template>:
                  <span v-for="(c, i) in row.complemento" :key="i">{{ i ? '; ' : '' }}{{ numeroS10(c.cantidad, 4) }} {{ c.unidad_compra }} de {{ c.descripcion }}{{ Number(c.precio) ? ` a ${numeroS10(c.precio, 4)}` : '' }}</span>
                </div>
                <ComprasGasto v-if="row.compras.length" :compras="row.compras" :moneda="datos.moneda" />
                <div v-else class="text-gray-500">Todavía nadie lo pidió.</div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Insumo" min-width="170">
            <template #default="{ row }">{{ row.insumo }} <span class="text-gray-500">({{ row.unidad }})</span><div v-if="row.quitado" class="text-xs text-gray-500">Ya no está en el APU</div></template>
          </el-table-column>
          <el-table-column label="Previsto" width="95" align="right"><template #default="{ row }">{{ row.detalle ? 'Detalle' : numeroS10(row.necesita, 4) }}</template></el-table-column>
          <el-table-column label="Pedido" width="95" align="right"><template #default="{ row }"><span :class="{ 'text-red-600 font-semibold': row.pasa_cantidad }">{{ numeroS10(row.pedido, 4) }}</span></template></el-table-column>
          <el-table-column label="Precio APU" width="95" align="right"><template #default="{ row }">{{ numeroS10(row.precio_apu, 4) }}</template></el-table-column>
          <el-table-column label="Precio de compra" width="105" align="right">
            <template #default="{ row }"><span :class="{ 'text-red-600 font-semibold': row.precio_apu !== null && Number(row.precio_compra) > Number(row.precio_apu) }">{{ numeroS10(row.precio_compra, 4) }}</span></template>
          </el-table-column>
          <el-table-column label="Presupuestado" width="115" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
          <el-table-column label="Gastado" width="105" align="right"><template #default="{ row }"><span :data-gastado="row.insumo">{{ numeroS10(row.gastado) }}</span></template></el-table-column>
          <el-table-column label="En trámite" width="105" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
          <el-table-column label="Saldo" width="105" align="right">
            <template #default="{ row }"><b :class="{ 'text-red-600': row.pasa_costo }">{{ numeroS10(row.saldo) }}</b><div v-if="row.sin_cambio" class="text-xs text-red-600">falta tipo de cambio</div></template>
          </el-table-column>
        </el-table>
        <template v-if="datos.fuera.length">
          <h4 class="mb-1 mt-4 font-semibold">Pedido para esta partida, fuera de presupuesto</h4>
          <ComprasGasto :compras="datos.fuera" :moneda="datos.moneda" />
        </template>
        <p class="mt-2 text-xs text-gray-500">Los precios de compra están sin IGV y por cada unidad del APU, para compararlos con el precio del APU.</p>
      </template>
    </div>
  </el-dialog>
</template>
