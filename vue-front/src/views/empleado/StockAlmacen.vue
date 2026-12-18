<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { misAlmacenesRecepcion, stockAlmacen } from '@/api/recepcionAlmacen'
import { cantidad } from '@/utils/envioAlmacen'

/**
 * «Ver el stock de materiales» (responsable del almacén): lo que entró a
 * sus almacenes. Por ahora solo entradas (ingresos y reingresos); las
 * salidas con vale e inventarios llegarán después.
 */
const route = useRoute()
const router = useRouter()
const almacenes = ref([])
const almacenId = ref(null)
const buscar = ref('')
const filas = ref([])
const cargando = ref(true)

async function cargarStock() {
  if (!almacenId.value) return
  cargando.value = true
  try {
    filas.value = (await stockAlmacen({ almacen_id: almacenId.value, buscar: buscar.value.trim() || undefined })).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(cargarStock, 400)
watch(almacenId, (v) => {
  router.replace({ query: { almacen: v || undefined } })
  cargarStock()
})

onMounted(async () => {
  try {
    almacenes.value = (await misAlmacenesRecepcion()).data
    const pedido = Number(route.query.almacen)
    almacenId.value = almacenes.value.some((a) => a.id === pedido) ? pedido : almacenes.value[0]?.id || null
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    if (!almacenId.value) cargando.value = false
  }
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Lo que hay en tu almacén según los ingresos registrados. Solo para ver.</p>
    </div>

    <el-alert v-if="!cargando && !almacenes.length" type="info" show-icon :closable="false" data-sin-almacenes
      title="No eres responsable de ningún almacén. El gerente te asigna como responsable en «Almacenes»." />

    <template v-else>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-model="almacenId" class="!w-72" data-almacen>
          <el-option v-for="a in almacenes" :key="a.id" :label="`${a.nombre} (${a.codigo})`" :value="a.id" />
        </el-select>
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Código o descripción" class="!w-72" data-buscar @input="buscarLuego" @clear="cargarStock" />
      </div>
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-stock>
          <el-table-column label="ÍTEM" type="index" width="55" align="center" />
          <el-table-column label="CÓDIGO" width="110">
            <template #default="{ row }"><span class="font-mono">{{ row.codigo || '—' }}</span></template>
          </el-table-column>
          <el-table-column label="DESCRIPCIÓN" min-width="260" prop="descripcion" />
          <el-table-column label="U.M." width="80" align="center" prop="unidad" />
          <el-table-column label="STOCK" width="110" align="right">
            <template #default="{ row }"><b>{{ cantidad(row.stock) }}</b></template>
          </el-table-column>
        </el-table>
        <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
          {{ buscar ? 'Nada con esa búsqueda.' : 'Este almacén todavía no tiene stock: registra ingresos en «Ingreso a almacén».' }}
        </div>
      </section>
    </template>
  </EmpleadoLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
}
</style>
