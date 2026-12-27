<script setup>
import { ref, computed } from 'vue'
import { Check, Clock } from '@element-plus/icons-vue'
import { numeroS10, claseNivel, camposCambiados, COLUMNAS_FACTOR } from '@/utils/presupuesto'

/**
 * El presupuesto con la base fijada, como la hoja «Editar presupuesto base»:
 * a la izquierda el base (no cambia) y a la derecha el editado, con motivo,
 * documento y si se valoriza. En ámbar, lo que cambió; en gris, lo que no se
 * valoriza (no suma). En TYM, con cantidad, horas y meses en vez de metrado y
 * sin APUs.
 */
const props = defineProps({
  filas: { type: Array, default: () => [] },
  simbolo: { type: String, default: 'S/' },
  puedeEditar: { type: Boolean, default: false },
  elegida: { type: Object, default: null },
  tym: { type: Boolean, default: false },
})
const factores = computed(() => (props.tym ? COLUMNAS_FACTOR.horas.map((x) => [...x, 75]) : [['metrado', 'Metrado', 90]]))
const emit = defineEmits(['elegir', 'apu', 'historial'])

const soloCambios = ref(false)
const cambiadas = computed(() => new Map(props.filas.map((f) => [f.id, camposCambiados(f, ['descripcion', 'unidad', ...factores.value.map(([c]) => c), 'precio', 'parcial'])])))
const visibles = computed(() => (soloCambios.value ? props.filas.filter((f) => f.motivo) : props.filas))
const cambio = (f, c) => cambiadas.value.get(f.id)?.has(c)
const claseFila = ({ row }) => [row.es_titulo ? 'fila-titulo' : '', !row.valoriza ? 'fila-no-valoriza' : '', props.elegida?.id === row.id ? 'fila-marcada' : ''].join(' ')
const claseCelda = ({ row, column }) => (column.property && cambio(row, column.property) ? 'celda-cambio' : '')
const claseTitulo = ({ column }) => (column.className === 'lado-base' ? 'titulo-base' : column.className === 'lado-editado' ? 'titulo-editado' : '')
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-4 mb-2 text-xs text-gray-500">
      <el-checkbox v-model="soloCambios" size="small" data-solo-cambios>Ver solo las partidas con cambios</el-checkbox>
      <span><i class="muestra celda-cambio" /> Cambió</span>
      <span><i class="muestra bg-gray-300 dark:bg-gray-600" /> No se valoriza (no suma)</span>
    </div>
    <el-table :data="visibles" border size="small" height="62vh" row-key="id" :row-class-name="claseFila" :cell-class-name="claseCelda" :header-cell-class-name="claseTitulo" empty-text="Todavía no hay cambios" data-tabla-modificatoria @row-click="(f) => puedeEditar && emit('elegir', f)">
      <el-table-column label="Item" width="100" fixed>
        <template #default="{ row }"><span :class="claseNivel(row.nivel)" :data-item="row.item">{{ row.item }}</span></template>
      </el-table-column>
      <el-table-column label="Presupuesto base" align="center" class-name="lado-base">
        <el-table-column label="Descripción" width="250" class-name="lado-base">
          <template #default="{ row }">
            <span v-if="row.base" :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']">{{ row.base.descripcion }}</span>
            <el-tag v-else size="small" type="success" data-nueva>Partida nueva</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="U.M." :width="tym ? 90 : 60" class-name="lado-base"><template #default="{ row }">{{ row.base?.unidad }}</template></el-table-column>
        <el-table-column v-for="[campo, texto, ancho] in factores" :key="campo" :label="texto" :width="ancho" align="right" class-name="lado-base"><template #default="{ row }">{{ numeroS10(row.base?.[campo], 4) }}</template></el-table-column>
        <el-table-column :label="`Precio ${simbolo}`" width="95" align="right" class-name="lado-base"><template #default="{ row }">{{ numeroS10(row.base?.precio, 4) }}</template></el-table-column>
        <el-table-column :label="`Parcial ${simbolo}`" width="110" align="right" class-name="lado-base">
          <template #default="{ row }"><span :data-parcial-base="row.item">{{ numeroS10(row.base?.parcial) }}</span></template>
        </el-table-column>
      </el-table-column>
      <el-table-column label="Editado" align="center" class-name="lado-editado">
        <el-table-column label="Descripción" prop="descripcion" width="250" class-name="lado-editado">
          <template #default="{ row }"><span :class="[row.valoriza ? claseNivel(row.nivel) : '', row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span> <el-tag v-if="tym && !row.es_titulo && !row.se_compra" size="small" type="info" data-no-se-compra>No se compra</el-tag></template>
        </el-table-column>
        <el-table-column label="U.M." prop="unidad" :width="tym ? 90 : 60" class-name="lado-editado" />
        <el-table-column v-for="[campo, texto, ancho] in factores" :key="campo" :label="texto" :prop="campo" :width="ancho" align="right" class-name="lado-editado"><template #default="{ row }">{{ numeroS10(row[campo], 4) }}</template></el-table-column>
        <el-table-column :label="`Precio ${simbolo}`" prop="precio" width="100" align="right" class-name="lado-editado">
          <template #default="{ row }">
            <template v-if="tym">{{ numeroS10(row.precio, 4) }}</template>
            <button v-else-if="!row.es_titulo && (puedeEditar || row.tiene_apu)" type="button" class="precio-apu" title="Ver su APU" :data-ver-apu="row.item" @click.stop="emit('apu', row)">{{ numeroS10(row.precio, 4) || 'APU' }}</button>
          </template>
        </el-table-column>
        <el-table-column :label="`Parcial ${simbolo}`" prop="parcial" width="110" align="right" class-name="lado-editado">
          <template #default="{ row }"><span :class="row.valoriza ? '' : 'line-through'" :data-parcial="row.item">{{ numeroS10(row.parcial) }}</span></template>
        </el-table-column>
        <el-table-column label="Motivo" width="180" class-name="lado-editado"><template #default="{ row }"><span :data-motivo="row.item">{{ row.motivo }}</span></template></el-table-column>
        <el-table-column label="Doc. referencia" width="115" class-name="lado-editado"><template #default="{ row }">{{ row.documento }}</template></el-table-column>
        <el-table-column label="Valoriza" prop="valoriza" width="75" align="center" class-name="lado-editado">
          <template #default="{ row }"><b :class="row.valoriza ? 'text-green-700 dark:text-green-400' : 'text-red-600'" :data-valoriza="row.item">{{ row.es_titulo ? '' : row.valoriza ? 'Sí' : 'No' }}</b></template>
        </el-table-column>
      </el-table-column>
      <el-table-column v-if="!tym" label="APU" width="50" align="center"><template #default="{ row }"><el-icon v-if="row.tiene_apu" class="text-green-600"><Check /></el-icon></template></el-table-column>
      <el-table-column label="Centro de costo" width="105"><template #default="{ row }"><span class="font-semibold">{{ row.centro_costo }}</span></template></el-table-column>
      <el-table-column label="Historial" width="75" align="center">
        <template #default="{ row }"><el-button v-if="row.motivo" :icon="Clock" size="small" text title="Ver sus cambios" aria-label="Ver sus cambios" :data-historial="row.item" @click.stop="emit('historial', row)" /></template>
      </el-table-column>
    </el-table>
  </div>
</template>

<style scoped>
.precio-apu {
  color: var(--el-color-primary);
  text-decoration: underline;
  text-underline-offset: 2px;
  cursor: pointer;
}
.muestra {
  display: inline-block;
  width: 0.8rem;
  height: 0.8rem;
  vertical-align: -1px;
  border-radius: 2px;
}
.muestra.celda-cambio {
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
:deep(.fila-no-valoriza td.lado-editado) {
  background: rgb(229 231 235);
  color: rgb(107 114 128);
}
:global(.dark) :deep(.fila-no-valoriza td.lado-editado) {
  background: rgb(55 65 81);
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
