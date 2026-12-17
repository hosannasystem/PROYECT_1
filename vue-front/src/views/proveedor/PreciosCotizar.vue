<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { listarPreciosCotizar } from '@/api/preciosCotizar'
import { fechaHora } from '@/utils/requerimiento'

/** «Precios a cotizar»: las listas que Logística le envió al proveedor. */
const router = useRouter()
const filas = ref([])
const total = ref(0)
const pagina = ref(1)
const porPagina = 20
const estado = ref('')
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarPreciosCotizar({ page: pagina.value, por_pagina: porPagina, estado: estado.value || undefined })
    filas.value = r.data
    total.value = r.total
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
watch(estado, () => {
  pagina.value = 1
  cargar()
})
const abrir = (f) => router.push({ name: 'proveedor-precio-cotizar', params: { id: f.id } })
onMounted(cargar)
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Precios a cotizar</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Listas de materiales que te envió Logística. Ábrelas para poner tus precios.</p>
    </div>

    <el-radio-group v-model="estado" size="small" class="mb-3">
      <el-radio-button value="">Todas</el-radio-button>
      <el-radio-button value="enviada">Vigentes</el-radio-button>
      <el-radio-button value="anulada">Anuladas</el-radio-button>
    </el-radio-group>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel cursor-pointer" size="small" empty-text=" " @row-click="abrir">
        <el-table-column label="Lista" width="110">
          <template #default="{ row }"><span class="font-mono font-medium">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="Recibida" width="100">
          <template #default="{ row }">{{ fechaHora(row.recibida_en).fecha }}</template>
        </el-table-column>
        <el-table-column label="Moneda" width="80" align="center">
          <template #default="{ row }">{{ row.moneda?.codigo }}</template>
        </el-table-column>
        <el-table-column label="Ítems" prop="items" width="70" align="center" />
        <el-table-column label="Mis precios" min-width="260">
          <template #default="{ row }">
            <span v-if="!row.avance.cotizados" class="text-amber-600 text-xs font-medium">Falta poner precios</span>
            <span v-else class="flex flex-wrap gap-1">
              <el-tag size="small" :type="row.avance.cotizados < row.items ? 'warning' : 'info'">{{ row.avance.cotizados }} de {{ row.items }} con precio</el-tag>
              <el-tag v-if="row.avance.aprobados" size="small" type="success">{{ row.avance.aprobados }} aprobados</el-tag>
              <el-tag v-if="row.avance.no_aceptados" size="small" type="danger">{{ row.avance.no_aceptados }} no aceptados</el-tag>
            </span>
          </template>
        </el-table-column>
        <el-table-column label="Estado" width="100">
          <template #default="{ row }">
            <el-tag size="small" :type="row.estado === 'anulada' ? 'danger' : 'success'">{{ row.estado === 'anulada' ? 'Anulada' : 'Vigente' }}</el-tag>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500">
        {{ estado ? 'No hay listas con ese filtro.' : 'Todavía no te han enviado listas para cotizar.' }}
      </div>
    </section>
    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>
  </ProveedorLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
</style>
