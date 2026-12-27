<script setup>
import { ref, computed } from 'vue'
import { Clock } from '@element-plus/icons-vue'
import { numeroS10, claseNivel, camposCambiados, COLUMNAS_FACTOR } from '@/utils/presupuesto'

/** Los gastos generales ya fijados: a la izquierda el base (no cambia) y a la derecha el editado, con motivo y documento. En ámbar, lo que cambió. */
const props = defineProps({
  filas: { type: Array, required: true },
  simbolo: { type: String, default: 'S/' },
  puedeEditar: { type: Boolean, default: false },
  elegida: { type: Object, default: null },
  tym: { type: Boolean, default: false }, // días y meses en vez de incidencia y duración
})
const emit = defineEmits(['elegir', 'historial'])

const soloCambios = ref(false)
const CAMPOS = ['descripcion', 'unidad', 'incidencia', 'cantidad', 'duracion', 'precio', 'parcial']
const NUMEROS = computed(() => [...(props.tym ? COLUMNAS_FACTOR.dias.map((x) => [...x, 75]) : [['incidencia', 'Incid.', 70], ['cantidad', 'Cantidad', 85], ['duracion', 'Duración', 85]]), ['precio', 'Precio', 100]])
const cambiadas = computed(() => new Map(props.filas.map((f) => [f.id, camposCambiados(f, CAMPOS)])))
const visibles = computed(() => (soloCambios.value ? props.filas.filter((f) => f.motivo) : props.filas))
const claseFila = ({ row }) => [row.es_titulo ? 'fila-titulo' : '', props.elegida?.id === row.id ? 'fila-marcada' : ''].join(' ')
const claseCelda = ({ row, column }) => (column.property && cambiadas.value.get(row.id)?.has(column.property) ? 'celda-cambio' : '')
const claseTitulo = ({ column }) => (column.className === 'lado-base' ? 'titulo-base' : column.className === 'lado-editado' ? 'titulo-editado' : '')
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-4 mb-2 text-xs text-gray-500">
      <el-checkbox v-model="soloCambios" size="small" data-solo-cambios-gastos>Ver solo los gastos con cambios</el-checkbox>
      <span><i class="muestra" /> Cambió</span>
    </div>
    <el-table :data="visibles" border size="small" max-height="62vh" row-key="id" :row-class-name="claseFila" :cell-class-name="claseCelda" :header-cell-class-name="claseTitulo" empty-text="Todavía no hay cambios" data-gastos-modificatoria @row-click="(f) => puedeEditar && emit('elegir', f)">
      <el-table-column label="Item" width="80" fixed>
        <template #default="{ row }"><span :class="claseNivel(row.nivel)" :data-gasto="row.item">{{ row.item }}</span></template>
      </el-table-column>
      <el-table-column label="Gastos generales base" align="center" class-name="lado-base">
        <el-table-column label="Descripción" width="230" class-name="lado-base">
          <template #default="{ row }">
            <span v-if="row.base" :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']">{{ row.base.descripcion }}</span>
            <el-tag v-else size="small" type="success" data-gasto-nuevo>Gasto nuevo</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Und." :width="tym ? 100 : 60" class-name="lado-base"><template #default="{ row }">{{ row.base?.unidad }}</template></el-table-column>
        <el-table-column v-for="[campo, texto, ancho] in NUMEROS" :key="campo" :label="texto" :width="ancho" align="right" class-name="lado-base"><template #default="{ row }">{{ numeroS10(row.base?.[campo], 4) }}</template></el-table-column>
        <el-table-column :label="`Parcial ${simbolo}`" width="105" align="right" class-name="lado-base"><template #default="{ row }"><span :data-parcial-gasto-base="row.item">{{ numeroS10(row.base?.parcial) }}</span></template></el-table-column>
      </el-table-column>
      <el-table-column label="Editado" align="center" class-name="lado-editado">
        <el-table-column label="Descripción" prop="descripcion" width="230" class-name="lado-editado">
          <template #default="{ row }"><span :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span> <el-tag v-if="row.se_compra === false" size="small" type="info" data-no-se-compra>No se compra</el-tag></template>
        </el-table-column>
        <el-table-column label="Und." prop="unidad" :width="tym ? 100 : 60" class-name="lado-editado" />
        <el-table-column v-for="[campo, texto, ancho] in NUMEROS" :key="campo" :label="texto" :prop="campo" :width="ancho" align="right" class-name="lado-editado"><template #default="{ row }">{{ numeroS10(row[campo], 4) }}</template></el-table-column>
        <el-table-column :label="`Parcial ${simbolo}`" prop="parcial" width="105" align="right" class-name="lado-editado"><template #default="{ row }"><span :data-parcial-gasto="row.item">{{ numeroS10(row.parcial) }}</span></template></el-table-column>
        <el-table-column label="Motivo" width="180" class-name="lado-editado"><template #default="{ row }"><span :data-motivo-gasto="row.item">{{ row.motivo }}</span></template></el-table-column>
        <el-table-column label="Doc. referencia" width="115" class-name="lado-editado"><template #default="{ row }">{{ row.documento }}</template></el-table-column>
      </el-table-column>
      <el-table-column label="Historial" width="75" align="center">
        <template #default="{ row }"><el-button v-if="row.motivo" :icon="Clock" size="small" text title="Ver sus cambios" aria-label="Ver sus cambios" :data-historial-gasto="row.item" @click.stop="emit('historial', row)" /></template>
      </el-table-column>
    </el-table>
  </div>
</template>

<style scoped>
.muestra {
  display: inline-block;
  width: 0.8rem;
  height: 0.8rem;
  vertical-align: -1px;
  border-radius: 2px;
  background: rgb(253 230 138);
}
:deep(.titulo-base) {
  background: #002060 !important;
  color: #fff !important;
}
:deep(.titulo-editado) {
  background: #0070c0 !important;
  color: #fff !important;
}
:deep(.fila-titulo td) {
  background: rgb(249 250 251);
}
:global(.dark) :deep(.fila-titulo td) {
  background: rgb(31 41 55);
}
:deep(td.celda-cambio) {
  background: rgb(253 230 138 / 0.6) !important;
}
:global(.dark) :deep(td.celda-cambio) {
  background: rgb(120 53 15 / 0.6) !important;
}
:deep(.fila-marcada td:first-child) {
  background: rgb(251 191 36) !important;
}
:deep(.el-table__row) {
  cursor: pointer;
}
</style>
