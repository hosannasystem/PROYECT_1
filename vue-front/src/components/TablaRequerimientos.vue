<script setup>
import { ref, reactive, watch, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Search, Document, VideoPlay, CircleCheck } from '@element-plus/icons-vue'
import VerRequerimiento from '@/components/VerRequerimiento.vue'
import { opcionesRequerimientos, listarRequerimientos, verRequerimiento, pasarEnProceso, marcarAtendido, pdfRequerimiento } from '@/api/requerimientos'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, ESTADO_TIPO, ESTADO_TEXTO } from '@/utils/requerimiento'

/**
 * Todos los requerimientos de la empresa, con filtros y pestañas por
 * estado. Logística (puede_gestionar) los pasa a «En proceso» y
 * «Atendido»; el gerente y Administración solo ven y descargan el PDF.
 */
const props = defineProps({ actor: { type: String, required: true }, estadoInicial: { type: String, default: '' } })

const op = ref({ tipos: [], proyectos: [], areas: [], puede_gestionar: false })
const filtros = reactive({ estado: props.estadoInicial, ambito: '', proyecto_id: null, area_id: null, tipo_requerimiento_id: null, fechas: null, buscar: '' })
const filas = ref([])
const conteo = ref({})
const total = ref(0)
const pagina = ref(1)
const porPagina = ref(20)
const cargando = ref(false)
const abierto = ref(null)
const viendo = ref(false)
const cambiando = ref(false)
const PESTANAS = ['', 'pendiente', 'aprobado', 'en_proceso', 'atendido', 'rechazado', 'anulado']

async function cargar() {
  cargando.value = true
  try {
    const r = await listarRequerimientos(props.actor, {
      page: pagina.value,
      por_pagina: porPagina.value,
      estado: filtros.estado || undefined,
      ambito: filtros.ambito || undefined,
      proyecto_id: filtros.proyecto_id || undefined,
      area_id: filtros.area_id || undefined,
      tipo_requerimiento_id: filtros.tipo_requerimiento_id || undefined,
      desde: filtros.fechas?.[0],
      hasta: filtros.fechas?.[1],
      buscar: filtros.buscar.trim() || undefined,
    })
    filas.value = r.data
    total.value = r.total
    conteo.value = r.conteo || {}
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
let espera = null
watch(
  () => ({ ...filtros, porPagina: porPagina.value }),
  () => {
    clearTimeout(espera)
    espera = setTimeout(() => {
      pagina.value = 1
      cargar()
    }, 300)
  },
  { deep: true }
)
const totalTodos = () => Object.values(conteo.value).reduce((a, b) => a + b, 0)

async function ver(id) {
  try {
    abierto.value = (await verRequerimiento(props.actor, id)).data
    viendo.value = true
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el requerimiento.')
  }
}

async function cambiar(accion) {
  const textos = {
    proceso: ['Pasar a «En proceso»', `¿Empiezas a atender el requerimiento ${abierto.value.numero}? Quedará «En proceso».`, pasarEnProceso],
    atendido: ['Marcar atendido', `¿El requerimiento ${abierto.value.numero} ya está atendido? Quedará «Atendido».`, marcarAtendido],
  }
  const [titulo, mensaje, llamar] = textos[accion]
  try {
    await ElMessageBox.confirm(mensaje, titulo, { confirmButtonText: 'Sí', cancelButtonText: 'Volver', type: 'info' })
  } catch {
    return
  }
  cambiando.value = true
  try {
    abierto.value = (await llamar(abierto.value.id)).data
    ElMessage.success(`Requerimiento ${abierto.value.numero}: ${ESTADO_TEXTO[abierto.value.estado]}.`)
    cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar el estado.')
    cargar()
  } finally {
    cambiando.value = false
  }
}

async function pdf() {
  try {
    await abrirPdf(() => pdfRequerimiento(props.actor, abierto.value.id), `requerimiento-${abierto.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}

onMounted(async () => {
  try {
    op.value = await opcionesRequerimientos(props.actor)
  } catch {
    /* la lista avisa si falla */
  }
  cargar()
})
defineExpose({ cargar })
</script>

<template>
  <div>
    <el-tabs v-model="filtros.estado" class="mb-1">
      <el-tab-pane v-for="e in PESTANAS" :key="e" :name="e">
        <template #label>
          {{ e ? ESTADO_TEXTO[e] : 'Todos' }}
          <span class="ml-1 text-xs text-gray-400">({{ e ? conteo[e] || 0 : totalTodos() }})</span>
        </template>
      </el-tab-pane>
    </el-tabs>

    <div class="mb-3 flex flex-wrap gap-2">
      <el-input v-model="filtros.buscar" :prefix-icon="Search" clearable placeholder="Número, solicitante o descripción" class="!w-72" />
      <el-select v-model="filtros.ambito" clearable placeholder="Corporativo y proyecto" class="!w-48">
        <el-option label="Solo corporativos" value="corporativo" />
        <el-option label="Solo de proyecto" value="proyecto" />
      </el-select>
      <el-select v-model="filtros.proyecto_id" clearable filterable placeholder="Proyecto" class="!w-48">
        <el-option v-for="p in op.proyectos" :key="p.id" :label="`${p.codigo} — ${p.nombre}`" :value="p.id" />
      </el-select>
      <el-select v-model="filtros.area_id" clearable filterable placeholder="Área" class="!w-52">
        <el-option v-for="a in op.areas" :key="a.id" :label="a.nombre" :value="a.id" />
      </el-select>
      <el-select v-model="filtros.tipo_requerimiento_id" clearable placeholder="Tipo" class="!w-40">
        <el-option v-for="t in op.tipos" :key="t.id" :label="t.nombre" :value="t.id" />
      </el-select>
      <div class="w-64"><el-date-picker v-model="filtros.fechas" type="daterange" value-format="YYYY-MM-DD" format="DD/MM/YYYY" start-placeholder="Desde" end-placeholder="Hasta" range-separator="a" style="width: 100%" /></div>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="filas" v-loading="cargando" border class="tabla-excel" empty-text="No hay requerimientos con estos filtros." @row-dblclick="(r) => ver(r.id)">
        <el-table-column label="Número" width="150">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="Fecha" width="105"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
        <el-table-column label="Solicitante" prop="solicitante_nombre" min-width="160" />
        <el-table-column label="Área" prop="area_nombre" min-width="140" />
        <el-table-column label="Proyecto" width="120">
          <template #default="{ row }">{{ row.proyecto ? row.proyecto.codigo : 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="Tipo" width="120"><template #default="{ row }">{{ row.tipo_requerimiento?.nombre }}</template></el-table-column>
        <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
        <el-table-column label="Estado" width="200">
          <template #default="{ row }">
            <el-tag :type="ESTADO_TIPO[row.estado]" size="small">{{ ESTADO_TEXTO[row.estado] }}</el-tag>
            <span v-if="row.estado === 'pendiente'" class="text-xs text-gray-500 ml-1">nivel {{ row.nivel_actual }}</span>
          </template>
        </el-table-column>
        <el-table-column width="60" align="center">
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
        <template v-if="abierto?.puede_gestionar">
          <el-button v-if="abierto.estado === 'aprobado'" type="primary" :icon="VideoPlay" :loading="cambiando" @click="cambiar('proceso')">Pasar a «En proceso»</el-button>
          <el-button v-if="['aprobado', 'en_proceso'].includes(abierto.estado)" type="success" :icon="CircleCheck" :loading="cambiando" @click="cambiar('atendido')">Marcar atendido</el-button>
        </template>
        <el-button @click="viendo = false">Cerrar</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
</style>
