<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, Download, View } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import VerOrden from '@/components/ordenes/VerOrden.vue'
import { listarOrdenesProveedor, verOrdenProveedor, pdfOrden } from '@/api/ordenes'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * «Mis órdenes» del proveedor: las órdenes de compra y de servicio que le
 * envió Logística. Las que aún no abre salen como «Nueva». Puede verlas y
 * descargarlas en PDF.
 */
const vista = ref('todas')
const buscar = ref('')
const filas = ref([])
const resumen = ref({ nuevas: 0, todas: 0 })
const total = ref(0)
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarOrdenesProveedor({ vista: vista.value, buscar: buscar.value.trim() || undefined, page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    resumen.value = r.resumen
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
watch(vista, () => {
  pagina.value = 1
  cargar()
})

const viendo = ref(false)
const abierta = ref(null)
const cargandoOrden = ref(false)

async function abrir(fila) {
  viendo.value = true
  abierta.value = null
  cargandoOrden.value = true
  try {
    abierta.value = (await verOrdenProveedor(fila.id)).data
    if (fila.nueva) cargar() // ya la vio: deja de ser nueva
  } catch (e) {
    viendo.value = false
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir la orden.')
  } finally {
    cargandoOrden.value = false
  }
}

async function descargar(fila) {
  try {
    await abrirPdf(() => pdfOrden('proveedor', fila.id), `orden-${fila.tipo_orden_abreviatura || fila.tipo_orden?.abreviatura || ''}-${fila.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar la orden.')
  }
}

const vacio = computed(() => !cargando.value && !filas.value.length)
onMounted(cargar)
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Mis órdenes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Órdenes de compra y de servicio que te envió Logística. Ábrelas para ver el detalle o descárgalas en PDF.
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="vista" size="small" data-vista>
        <el-radio-button value="todas" data-tab="todas">Todas ({{ resumen.todas }})</el-radio-button>
        <el-radio-button value="nuevas" data-tab="nuevas">Nuevas ({{ resumen.nuevas }})</el-radio-button>
      </el-radio-group>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="N.º de orden (00001-2026)" class="!w-64" data-buscar @input="buscarLuego" @clear="buscarLuego" />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-ordenes-proveedor>
        <el-table-column label="ÍTEM" type="index" width="55" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
        <el-table-column label="N.º DE ORDEN" width="150">
          <template #default="{ row }">
            <div class="font-mono whitespace-nowrap">{{ row.tipo_orden_abreviatura }} {{ row.numero }}</div>
            <el-tag v-if="row.nueva" size="small" type="danger" effect="dark" class="mt-0.5" :data-nueva="row.numero">Nueva</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="TIPO DE ORDEN" width="110">
          <template #default="{ row }">{{ row.tipo_orden }}</template>
        </el-table-column>
        <el-table-column label="FECHA" width="100">
          <template #default="{ row }">{{ fechaCorta(row.fecha) }}</template>
        </el-table-column>
        <el-table-column label="N.º DE REQUERIMIENTO" width="140">
          <template #default="{ row }"><span class="font-mono">{{ row.requerimiento_numero }}</span></template>
        </el-table-column>
        <el-table-column label="PROYECTO" min-width="160">
          <template #default="{ row }">{{ row.proyecto || 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="TOTAL" width="120" align="right">
          <template #default="{ row }">{{ row.moneda }} {{ dinero(row.total) }}</template>
        </el-table-column>
        <el-table-column label="RECIBIDA" width="110">
          <template #default="{ row }">
            <template v-if="row.enviada_en">
              <div>{{ fechaHora(row.enviada_en).fecha }}</div>
              <div class="text-xs text-gray-500">{{ fechaHora(row.enviada_en).hora }}</div>
            </template>
          </template>
        </el-table-column>
        <el-table-column label="ORDEN" width="150" align="center">
          <template #default="{ row }">
            <el-button size="small" type="primary" plain :icon="View" :data-ver="row.numero" @click="abrir(row)">Ver</el-button>
            <el-button size="small" :icon="Download" :data-pdf="row.numero" @click="descargar(row)">PDF</el-button>
            <div v-if="row.estado === 'anulada'" class="text-xs text-red-500 mt-0.5 leading-tight text-left">ANULADA: {{ row.motivo_anulacion }}</div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="vacio" class="p-8 text-center text-sm text-gray-500" data-vacio>
        {{ buscar ? 'Nada con esa búsqueda.' : vista === 'nuevas' ? 'No tienes órdenes nuevas.' : 'Aún no tienes órdenes.' }}
      </div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>

    <el-dialog v-model="viendo" width="1000px" top="4vh" :title="abierta ? `${abierta.titulo} ${abierta.numero}` : 'Orden'" data-dialogo-orden>
      <div v-loading="cargandoOrden" class="min-h-40">
        <el-alert v-if="abierta?.estado === 'anulada'" type="error" :closable="false" show-icon class="mb-3" :title="`Esta orden fue anulada: ${abierta.motivo_anulacion}`" />
        <VerOrden v-if="abierta" :orden="abierta" />
      </div>
      <template #footer>
        <el-button @click="viendo = false">Cerrar</el-button>
        <el-button v-if="abierta" type="primary" :icon="Download" data-pdf-dialogo @click="descargar(abierta)">Descargar PDF</el-button>
      </template>
    </el-dialog>
  </ProveedorLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
