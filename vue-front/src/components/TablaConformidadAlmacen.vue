<script setup>
import { ref, onMounted, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { listarConformidadAlmacen } from '@/api/conformidadAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { cantidad } from '@/utils/envioAlmacen'

/**
 * «Conformidad de almacén» de solo lectura (hojas «Parte de administrador»
 * y «Parte de gerente»): por producto, cómo llegó al almacén y cómo va su
 * reingreso. La usan el gerente (actor staff) y Administración (empleado).
 */
const props = defineProps({ actor: { type: String, required: true } })

const ver = ref('todos')
const buscar = ref('')
const almacenId = ref(null)
const filas = ref([])
const resumen = ref({ todos: 0, observados: 0, en_ruta: 0, conformes: 0 })
const almacenes = ref([])
const total = ref(0)
const pagina = ref(1)
const porPagina = 30
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarConformidadAlmacen(props.actor, {
      ver: ver.value, buscar: buscar.value.trim() || undefined, almacen_id: almacenId.value || undefined, page: pagina.value, por_pagina: porPagina,
    })
    filas.value = r.data
    resumen.value = r.resumen
    almacenes.value = r.almacenes
    total.value = r.total
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const desdeInicio = () => { pagina.value = 1; cargar() }
const buscarLuego = useDebounceFn(desdeInicio, 400)
watch([ver, almacenId], desdeInicio)
onMounted(cargar)

const CONFORMIDAD_TIPO = { CONFORME: 'success', OBSERVADO: 'danger', 'FALTANTE CERRADO': 'info' }
const REINGRESO_TIPO = { en_ruta: 'primary', borrador: 'warning', pendiente: 'danger', recibido: 'success' }
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="ver" size="small" data-pestanas>
        <el-radio-button value="todos" data-tab="todos">Todos ({{ resumen.todos }})</el-radio-button>
        <el-radio-button value="observados" data-tab="observados">Observados ({{ resumen.observados }})</el-radio-button>
        <el-radio-button value="en_ruta" data-tab="en_ruta">En ruta ({{ resumen.en_ruta }})</el-radio-button>
        <el-radio-button value="conformes" data-tab="conformes">Conformes ({{ resumen.conformes }})</el-radio-button>
      </el-radio-group>
      <el-select v-model="almacenId" clearable placeholder="Todos los almacenes" class="!w-56" size="small" data-filtro-almacen>
        <el-option v-for="a in almacenes" :key="a.id" :label="a.nombre" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Requerimiento, área, orden, proveedor o producto" class="!w-80" size="small" data-buscar @input="buscarLuego" @clear="desdeInicio" />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-conformidad-almacen>
        <el-table-column label="ÍTEM" type="index" width="50" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="125">
          <template #default="{ row }"><span class="font-mono">{{ row.requerimiento_numero }}</span></template>
        </el-table-column>
        <el-table-column label="ÁREA" width="130">
          <template #default="{ row }">
            <div>{{ row.area }}</div>
            <div v-if="row.proyecto" class="text-xs text-gray-500">{{ row.proyecto }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PRODUCTO" min-width="170">
          <template #default="{ row }">
            <div>{{ row.descripcion }}</div>
            <div class="text-xs text-gray-500">
              {{ cantidad(row.cantidad) }} {{ row.unidad }}<template v-if="row.conformidad"> · recibido {{ cantidad(row.recibido) }}</template>
            </div>
            <div class="text-xs text-gray-500">{{ row.orden_numero || 'Orden por generar' }} · {{ row.proveedor }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ALMACÉN" width="130">
          <template #default="{ row }">
            <div>{{ row.almacen }}</div>
            <div class="text-xs text-gray-500 font-mono">Guía {{ row.guia }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ESTADO DE MATERIAL EN ALMACÉN" width="130" align="center">
          <template #default="{ row }">
            <el-tag v-if="row.conformidad" size="small" :type="CONFORMIDAD_TIPO[row.conformidad]" :data-conformidad="row.descripcion">{{ row.conformidad }}</el-tag>
            <el-tag v-else size="small" type="warning" :data-conformidad="row.descripcion">EN RUTA</el-tag>
            <div v-if="row.estado_material" class="text-xs text-gray-500 mt-0.5">{{ row.estado_material.toUpperCase() }}</div>
          </template>
        </el-table-column>
        <el-table-column label="DETALLE" width="145">
          <template #default="{ row }">
            <b v-if="row.detalle" :class="row.detalle === 'FALTANTE' ? 'text-red-500' : 'text-green-600'" :data-detalle="row.descripcion">{{ row.detalle }}</b>
            <span v-if="row.faltante" class="text-xs text-gray-500"> (faltan {{ cantidad(row.faltante) }})</span>
            <div v-if="row.cierre_motivo" class="text-xs text-gray-500">Se aceptó {{ cantidad(row.cierre_cantidad) }}: {{ row.cierre_motivo }}</div>
            <div v-if="row.comentario" class="text-xs"><span class="bg-yellow-100 dark:bg-yellow-900/40 rounded px-1">{{ row.comentario }}</span></div>
          </template>
        </el-table-column>
        <el-table-column label="FECHA DE REINGRESO" width="120" label-class-name="cab-morada">
          <template #default="{ row }">
            <div v-if="row.fecha_reingreso">{{ fechaCorta(row.fecha_reingreso) }}</div>
            <div v-if="row.fecha_compromiso" class="text-xs text-gray-500">Compromiso: {{ fechaCorta(row.fecha_compromiso) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ESTADO DE REINGRESO" width="170" label-class-name="cab-morada">
          <template #default="{ row }">
            <el-tag v-if="row.reingreso_texto" size="small" :type="REINGRESO_TIPO[row.reingreso_estado]" :data-reingreso="row.descripcion">{{ row.reingreso_texto }}</el-tag>
            <div v-if="row.reingresos" class="text-xs text-gray-500 mt-0.5">{{ row.reingresos }} reingreso(s) recibido(s)</div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
        {{ buscar || almacenId ? 'Nada con ese filtro.' : 'Todavía no hay material enviado a almacén.' }}
      </div>
    </section>
    <div v-if="total > porPagina" class="flex justify-end mt-3">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" background small @current-change="cargar" />
    </div>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0ea5e9 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th.cab-morada) {
  background-color: #9c27b0 !important;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
