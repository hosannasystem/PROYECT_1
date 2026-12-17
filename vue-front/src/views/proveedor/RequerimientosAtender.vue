<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Search, Document } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { listarRequerimientosProveedor, pdfRequerimientoProveedor } from '@/api/requerimientosProveedor'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'

/**
 * «Requerimientos pendientes por atender» (hoja del usuario, parte del
 * proveedor): los requerimientos que Logística le envió, con sus productos.
 * Primero los que aún tienen productos sin OK.
 */
const router = useRouter()
const filas = ref([])
const total = ref(0)
const resumen = ref({ pendientes: 0, atendidos: 0 })
const pagina = ref(1)
const porPagina = 20
const estado = ref('pendientes')
const buscar = ref('')
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarRequerimientosProveedor({
      page: pagina.value,
      por_pagina: porPagina,
      estado: estado.value || undefined,
      buscar: buscar.value.trim() || undefined,
    })
    filas.value = r.data
    total.value = r.total
    resumen.value = r.resumen
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
let espera = null
watch(buscar, () => {
  clearTimeout(espera)
  espera = setTimeout(() => {
    pagina.value = 1
    cargar()
  }, 350)
})
watch(estado, () => {
  pagina.value = 1
  cargar()
})

const abrir = (f) => router.push({ name: 'proveedor-requerimiento-atender', params: { id: f.id } })
const faltan = (f) => f.sin_respuesta + f.observados

async function pdf(f) {
  try {
    await abrirPdf(() => pdfRequerimientoProveedor(f.id), `requerimiento-${f.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}
onMounted(cargar)
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Requerimientos pendientes por atender</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Requerimientos que te envió Logística (solo ves los productos que te tocan). Ábrelos para darles <b>OK</b> o escribir un <b>comentario</b> si no puedes atender alguno.
      </p>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-radio-group v-model="estado" size="small">
        <el-radio-button value="pendientes">Pendientes ({{ resumen.pendientes }})</el-radio-button>
        <el-radio-button value="atendidos">Atendidos ({{ resumen.atendidos }})</el-radio-button>
        <el-radio-button value="">Todos</el-radio-button>
      </el-radio-group>
      <el-input v-model="buscar" :prefix-icon="Search" clearable size="small" placeholder="N° de requerimiento" class="!w-56" data-buscar />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel cursor-pointer" empty-text=" " @row-click="abrir">
        <el-table-column label="ITEM" type="index" width="60" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
        <el-table-column label="N° DE REQUERIMIENTO" width="150">
          <template #default="{ row }"><span class="font-mono font-medium">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="FECHA" width="105"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
        <el-table-column label="RECIBIDO" width="180"><template #default="{ row }">{{ fechaHora(row.recibido_en).texto }}</template></el-table-column>
        <el-table-column label="ÁREA" prop="area_nombre" min-width="120" />
        <el-table-column label="PROYECTO" min-width="100">
          <template #default="{ row }">{{ row.proyecto ? row.proyecto.codigo : 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="PRODUCTOS" prop="productos" width="118" align="center" />
        <el-table-column label="MI RESPUESTA" min-width="190">
          <template #default="{ row }">
            <span class="flex flex-wrap gap-1" :data-respuesta="row.numero">
              <el-tag v-if="!faltan(row)" size="small" type="success">Atendido</el-tag>
              <template v-else>
                <el-tag v-if="row.sin_respuesta" size="small" type="warning">{{ row.sin_respuesta }} por atender</el-tag>
                <el-tag v-if="row.observados" size="small" type="danger">{{ row.observados }} con comentario</el-tag>
                <el-tag v-if="row.atendidos" size="small" type="success">{{ row.atendidos }} con OK</el-tag>
              </template>
            </span>
          </template>
        </el-table-column>
        <el-table-column label="PDF" width="70" align="center">
          <template #default="{ row }">
            <el-tooltip content="Descargar PDF" placement="left">
              <el-button :icon="Document" circle size="small" @click.stop="pdf(row)" />
            </el-tooltip>
          </template>
        </el-table-column>
        <el-table-column width="100" align="center" fixed="right">
          <template #default="{ row }">
            <el-button size="small" :type="faltan(row) ? 'primary' : 'default'" :data-abrir="row.numero" @click.stop="abrir(row)">
              {{ faltan(row) ? 'Atender' : 'Ver' }}
            </el-button>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
        {{ buscar ? 'No hay requerimientos con ese número.' : estado === 'pendientes' ? 'No tienes requerimientos pendientes por atender.' : 'Todavía no te han enviado requerimientos.' }}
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
