<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { listarCotizaciones } from '@/api/cotizaciones'
import { fechaCorta } from '@/utils/requerimiento'

/**
 * Listas de materiales para cotizar (Logística): borradores, enviadas y
 * anuladas, con el avance de los precios de los proveedores.
 */
const router = useRouter()
const filas = ref([])
const conteo = ref({})
const total = ref(0)
const pagina = ref(1)
const porPagina = 20
const estado = ref('')
const buscar = ref('')
const cargando = ref(true)

const ESTADOS = [
  { valor: '', texto: 'Todas' },
  { valor: 'borrador', texto: 'Borrador' },
  { valor: 'enviada', texto: 'Enviada' },
  { valor: 'anulada', texto: 'Anulada' },
]
const TIPO_ESTADO = { borrador: 'info', enviada: 'success', anulada: 'danger' }
const cuenta = (v) => (v ? conteo.value[v] || 0 : Object.values(conteo.value).reduce((a, b) => a + Number(b), 0))

async function cargar() {
  cargando.value = true
  try {
    const r = await listarCotizaciones({ page: pagina.value, por_pagina: porPagina, estado: estado.value || undefined, buscar: buscar.value.trim() || undefined })
    filas.value = r.data
    total.value = r.total
    conteo.value = r.conteo || {}
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch(estado, () => {
  pagina.value = 1
  cargar()
})

const abrir = (fila) => router.push({ name: 'empleado-cotizacion', params: { id: fila.id } })
const vacio = computed(() => !cargando.value && !filas.value.length)

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Cotizaciones</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Listas de materiales que envías a los proveedores para que pongan sus precios.
        </p>
      </div>
      <el-button type="primary" :icon="Plus" @click="router.push({ name: 'empleado-cotizacion-nueva' })">Nueva lista para cotizar</el-button>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="estado" size="small">
        <el-radio-button v-for="e in ESTADOS" :key="e.valor" :value="e.valor">{{ e.texto }} ({{ cuenta(e.valor) }})</el-radio-button>
      </el-radio-group>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Número, material, proveedor o RUC" class="!w-80" @input="buscarLuego" @clear="buscarLuego" />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" row-key="id" class="tabla-excel cursor-pointer" size="small" empty-text=" " @row-click="abrir">
        <el-table-column label="Número" width="110">
          <template #default="{ row }"><span class="font-mono font-medium">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="Fecha" width="100">
          <template #default="{ row }">{{ fechaCorta(row.fecha) }}</template>
        </el-table-column>
        <el-table-column label="Moneda" width="80" align="center">
          <template #default="{ row }">{{ row.moneda?.codigo }}</template>
        </el-table-column>
        <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
        <el-table-column label="Proveedores" prop="proveedores_count" width="100" align="center" />
        <el-table-column label="Precios recibidos" min-width="230">
          <template #default="{ row }">
            <span v-if="!row.avance.cotizados" class="text-gray-400">—</span>
            <span v-else class="text-xs flex flex-wrap gap-1">
              <el-tag size="small" type="info">{{ row.avance.cotizados }} cotizados</el-tag>
              <el-tag v-if="row.avance.por_aprobar" size="small" type="warning">{{ row.avance.por_aprobar }} por aprobar</el-tag>
              <el-tag v-if="row.avance.aprobados" size="small" type="success">{{ row.avance.aprobados }} aprobados</el-tag>
              <el-tag v-if="row.avance.no_aceptados" size="small" type="danger">{{ row.avance.no_aceptados }} no aceptados</el-tag>
            </span>
          </template>
        </el-table-column>
        <el-table-column label="Estado" width="100">
          <template #default="{ row }"><el-tag size="small" :type="TIPO_ESTADO[row.estado]">{{ ESTADOS.find((e) => e.valor === row.estado)?.texto }}</el-tag></template>
        </el-table-column>
        <el-table-column label="Creado por" min-width="160">
          <template #default="{ row }">{{ row.creador?.nombre_completo }}</template>
        </el-table-column>
      </el-table>
      <div v-if="vacio" class="p-8 text-center text-sm text-gray-500">
        {{ buscar || estado ? 'No hay listas con ese filtro.' : 'Aún no hay listas. Crea la primera con «Nueva lista para cotizar».' }}
      </div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
</style>
