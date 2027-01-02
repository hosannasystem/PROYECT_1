<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, View, CircleClose, Document } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import VerRequerimiento from '@/components/VerRequerimiento.vue'
import { listarMisRequerimientos, verMiRequerimiento, anularRequerimiento } from '@/api/misRequerimientos'
import { fechaCorta, ESTADO_TIPO, ESTADO_TEXTO, ESTADO_CLASE, estadoVer, avance } from '@/utils/requerimiento'
import { pdfRequerimiento } from '@/api/requerimientos'
import { abrirPdf } from '@/utils/abrirPdf'

/**
 * Requerimientos que hizo el empleado (desde cualquiera de sus lugares),
 * con su estado. Se abren con el formato de la empresa; mientras estén
 * pendientes de aprobación se pueden anular. También los del gerente (ruta /staff).
 */
const esGerente = useAuthStore().actor === 'staff'
const nuevo = esGerente ? 'staff-nuevo-requerimiento' : 'empleado-nuevo-requerimiento'
const router = useRouter()
const route = useRoute()
const filas = ref([])
const total = ref(0)
const pagina = ref(1)
const porPagina = ref(20)
const estado = ref('')
const cargando = ref(false)
const abierto = ref(null) // requerimiento mostrado
const viendo = ref(false)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarMisRequerimientos({ page: pagina.value, por_pagina: porPagina.value, estado: estado.value || undefined })
    filas.value = r.data
    total.value = r.total
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
watch([estado, porPagina], () => {
  pagina.value = 1
  cargar()
})

async function ver(id) {
  try {
    abierto.value = (await verMiRequerimiento(id)).data
    viendo.value = true
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el requerimiento.')
  }
}

async function anular() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Anular el requerimiento ${abierto.value.numero}? Escribe el motivo.`, 'Anular requerimiento', {
      confirmButtonText: 'Anular',
      cancelButtonText: 'Volver',
      inputPattern: /\S/,
      inputErrorMessage: 'Escribe el motivo.',
      type: 'warning',
    }))
  } catch {
    return
  }
  try {
    abierto.value = (await anularRequerimiento(abierto.value.id, motivo)).data
    ElMessage.success('Requerimiento anulado.')
    cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.motivo?.[0] || e?.response?.data?.message || 'No se pudo anular.')
  }
}

async function pdf() {
  try {
    await abrirPdf(() => pdfRequerimiento(esGerente ? 'staff' : 'mis', abierto.value.id), `requerimiento-${abierto.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}

onMounted(async () => {
  await cargar()
  if (route.query.ver) ver(Number(route.query.ver))
})
</script>

<template>
  <component :is="esGerente ? StaffLayout : EmpleadoLayout">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Mis requerimientos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Los requerimientos que hiciste y en qué estado están. Ábrelos con el ojo.</p>
      </div>
      <el-button type="primary" :icon="Plus" @click="router.push({ name: nuevo })">Nuevo requerimiento</el-button>
    </div>

    <div class="mb-3 flex flex-wrap gap-2">
      <el-select v-model="estado" placeholder="Todos los estados" clearable class="w-60">
        <el-option v-for="(texto, valor) in ESTADO_TEXTO" :key="valor" :label="texto" :value="valor" />
      </el-select>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="filas" v-loading="cargando" border class="tabla-excel" empty-text="Todavía no hiciste requerimientos." @row-dblclick="(r) => ver(r.id)">
        <el-table-column label="Número" width="150">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="Fecha" width="105"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
        <el-table-column label="Tipo" width="130"><template #default="{ row }">{{ row.tipo_requerimiento?.nombre }}</template></el-table-column>
        <el-table-column label="Área" prop="area_nombre" min-width="150" />
        <el-table-column label="Proyecto" min-width="160">
          <template #default="{ row }">{{ row.proyecto ? row.proyecto.codigo : 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
        <el-table-column label="Estado" width="190">
          <template #default="{ row }">
            <el-tag :type="ESTADO_TIPO[estadoVer(row)]" :class="ESTADO_CLASE[estadoVer(row)]" size="small" :data-estado="row.numero">{{ ESTADO_TEXTO[estadoVer(row)] }}</el-tag>
            <span v-if="row.estado === 'pendiente'" class="text-xs text-gray-500 ml-1">nivel {{ row.nivel_actual }}</span>
            <div v-if="avance(row)" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5" :data-avance="row.numero">{{ avance(row) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="" width="60" align="center">
          <template #default="{ row }">
            <el-tooltip content="Ver" placement="left"><el-button :icon="View" circle size="small" @click="ver(row.id)" /></el-tooltip>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div class="mt-3 flex items-center gap-3">
      <span class="text-sm text-gray-500">Total {{ total }}</span>
      <el-pagination v-model:current-page="pagina" v-model:page-size="porPagina" :page-sizes="[20, 50, 100]" :total="total" layout="sizes, prev, pager, next" background @current-change="cargar" />
    </div>

    <el-dialog v-model="viendo" width="1000px" top="4vh" :title="abierto ? `Requerimiento ${abierto.numero}` : ''">
      <VerRequerimiento v-if="abierto" :req="abierto" />
      <template #footer>
        <el-button :icon="Document" @click="pdf">PDF</el-button>
        <el-button v-if="abierto?.estado === 'pendiente'" type="danger" plain :icon="CircleClose" @click="anular">Anular</el-button>
        <el-button @click="viendo = false">Cerrar</el-button>
      </template>
    </el-dialog>
  </component>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
</style>
