<script setup>
import { ref, reactive, watch, onMounted, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { View, Search, Document, Promotion, ChatDotRound, ChatLineSquare } from '@element-plus/icons-vue'
import VerRequerimiento from '@/components/VerRequerimiento.vue'
import { opcionesRequerimientos, listarRequerimientos, verRequerimiento, pdfRequerimiento, comentarRequerimiento } from '@/api/requerimientos'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora, ESTADO_TIPO, ESTADO_TEXTO, ESTADO_CLASE, estadoVer, PESTANA_SEGUIMIENTO, avance } from '@/utils/requerimiento'

/**
 * Todos los requerimientos de la empresa con su seguimiento, filtros y
 * pestañas (Corporativos / De proyecto y por seguimiento). Logística
 * (puede_gestionar) presiona OK para enviarlos a proveedores; el gerente y
 * el administrador corporativo (puede_comentar) dejan comentarios, que el
 * logístico ve («Ver estado de requerimientos» de las hojas del usuario).
 */
const router = useRouter()
const ENVIABLES = ['aprobado', 'enviado', 'observado', 'parcial']
const irAEnviar = (id) => router.push({ name: 'empleado-enviar-requerimiento', params: { id } })
const props = defineProps({ actor: { type: String, required: true }, estadoInicial: { type: String, default: '' } })
// Avisa a la pantalla las opciones cargadas (el almacenero muestra sus almacenes).
const emit = defineEmits(['opciones'])

const op = ref({ tipos: [], proyectos: [], areas: [], puede_gestionar: false, puede_comentar: false })
const filtros = reactive({ estado: props.estadoInicial, ambito: '', proyecto_id: null, area_id: null, tipo_requerimiento_id: null, fechas: null, buscar: '' })
const filas = ref([])
const conteo = ref({})
const total = ref(0)
const pagina = ref(1)
const porPagina = ref(20)
const cargando = ref(false)
const abierto = ref(null)
const viendo = ref(false)
const PESTANAS = ['', 'pendiente', 'aprobado', 'enviado', 'observado', 'parcial', 'atendido', 'rechazado', 'anulado']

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
// Los corporativos no tienen proyecto: se quita ese filtro.
watch(
  () => filtros.ambito,
  (a) => {
    if (a === 'corporativo') filtros.proyecto_id = null
  }
)
const totalTodos = () => Object.values(conteo.value).reduce((a, b) => a + b, 0)

const nuevoComentario = ref('')
const comentando = ref(false)
const cajaComentario = ref(null)

/** comentar: abre con el cuadro del comentario listo para escribir. */
async function ver(id, comentar = false) {
  try {
    abierto.value = (await verRequerimiento(props.actor, id)).data
    nuevoComentario.value = ''
    viendo.value = true
    if (comentar && abierto.value.puede_comentar) {
      await nextTick()
      setTimeout(() => {
        cajaComentario.value?.$el?.scrollIntoView({ block: 'center' })
        cajaComentario.value?.focus()
      }, 250)
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el requerimiento.')
  }
}

async function guardarComentario() {
  if (!nuevoComentario.value.trim()) {
    ElMessage.warning('Escribe el comentario.')
    return
  }
  comentando.value = true
  try {
    const r = await comentarRequerimiento(props.actor, abierto.value.id, nuevoComentario.value)
    abierto.value.comentarios = r.comentarios
    nuevoComentario.value = ''
    ElMessage.success(r.message)
    cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage.error(errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo guardar el comentario.')
  } finally {
    comentando.value = false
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
    emit('opciones', op.value)
  } catch {
    /* la lista avisa si falla */
  }
  cargar()
})
defineExpose({ cargar })
</script>

<template>
  <div>
    <!-- El almacenero solo ve corporativos si tiene el almacén de sede central. -->
    <el-radio-group v-if="actor !== 'almacen' || op.almacenes?.some((a) => a.tipo === 'sede_central')" v-model="filtros.ambito" class="mb-2" data-ambito>
      <el-radio-button value="">Todos</el-radio-button>
      <el-radio-button value="corporativo">Corporativos</el-radio-button>
      <el-radio-button value="proyecto">De proyecto</el-radio-button>
    </el-radio-group>
    <el-tabs v-model="filtros.estado" class="mb-1">
      <el-tab-pane v-for="e in PESTANAS" :key="e" :name="e">
        <template #label>
          {{ e ? PESTANA_SEGUIMIENTO[e] : 'Todos' }}
          <span class="ml-1 text-xs text-gray-400">({{ e ? conteo[e] || 0 : totalTodos() }})</span>
        </template>
      </el-tab-pane>
    </el-tabs>

    <div class="mb-3 flex flex-wrap gap-2">
      <el-input v-model="filtros.buscar" :prefix-icon="Search" clearable placeholder="Número, solicitante o descripción" class="!w-72" />
      <el-select v-if="filtros.ambito !== 'corporativo'" v-model="filtros.proyecto_id" clearable filterable placeholder="Proyecto" class="!w-48">
        <el-option v-for="p in op.proyectos" :key="p.id" :label="`${p.codigo} — ${p.nombre}`" :value="p.id" />
      </el-select>
      <el-select v-model="filtros.area_id" clearable filterable placeholder="Área" class="!w-52">
        <el-option v-for="a in op.areas" :key="a.id" :label="a.nombre" :value="a.id" />
      </el-select>
      <el-select v-model="filtros.tipo_requerimiento_id" clearable placeholder="Tipo" class="!w-40">
        <el-option v-for="t in op.tipos" :key="t.id" :label="t.nombre" :value="t.id" />
      </el-select>
      <div class="w-64"><el-date-picker v-model="filtros.fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" start-placeholder="Desde" end-placeholder="Hasta" range-separator="a" style="width: 100%" /></div>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="filas" v-loading="cargando" border class="tabla-excel" empty-text="No hay requerimientos con estos filtros." @row-dblclick="(r) => ver(r.id)">
        <el-table-column label="Número" width="140">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="Fecha" width="108"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
        <el-table-column label="Solicitante" prop="solicitante_nombre" min-width="110" />
        <el-table-column label="Área" prop="area_nombre" min-width="110" />
        <el-table-column v-if="filtros.ambito !== 'corporativo'" label="Proyecto" width="122">
          <template #default="{ row }">{{ row.proyecto ? row.proyecto.codigo : 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="Ítems" prop="items_count" width="68" align="center" />
        <el-table-column label="Seguimiento" width="215">
          <template #default="{ row }">
            <el-tag :type="ESTADO_TIPO[estadoVer(row)]" size="small" :class="['seguimiento', ESTADO_CLASE[estadoVer(row)]]">{{ row.seguimiento_texto || ESTADO_TEXTO[row.estado] }}</el-tag>
            <span v-if="row.estado === 'pendiente'" class="text-xs text-gray-500 ml-1">nivel {{ row.nivel_actual }}</span>
            <div v-if="avance(row)" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5" :data-avance="row.numero">{{ avance(row) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Comentarios" min-width="190">
          <template #default="{ row }">
            <div v-if="row.comentario_proveedor" class="text-xs text-red-600 dark:text-red-400" :data-com-proveedor="row.numero">
              <b>PROVEEDOR:</b> {{ row.comentario_proveedor }}
            </div>
            <div v-if="row.ultimo_comentario" class="text-xs text-amber-700 dark:text-amber-400 cursor-pointer" :data-com-gerencia="row.numero" @click="ver(row.id)">
              <el-icon class="align-middle"><ChatDotRound /></el-icon> {{ row.ultimo_comentario }}
              <span v-if="row.comentarios_count > 1" class="text-gray-400">(+{{ row.comentarios_count - 1 }} más)</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column v-if="op.puede_gestionar" label="Enviar" width="75" align="center" fixed="right">
          <template #default="{ row }">
            <el-button v-if="ENVIABLES.includes(row.estado)" type="primary" size="small" :data-enviar="row.id" @click="irAEnviar(row.id)">OK</el-button>
            <el-button v-else-if="row.estado === 'atendido' && row.enviado_en" size="small" link type="primary" @click="irAEnviar(row.id)">Ver</el-button>
          </template>
        </el-table-column>
        <el-table-column :width="op.puede_comentar ? 92 : 60" align="center" fixed="right">
          <template #default="{ row }">
            <el-tooltip v-if="op.puede_comentar && row.estado !== 'anulado'" content="Comentar" placement="left">
              <el-button :icon="ChatLineSquare" circle size="small" type="warning" plain :data-comentar="row.numero" @click="ver(row.id, true)" />
            </el-tooltip>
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

      <!-- Comentarios del gerente, del administrador corporativo y del almacenero -->
      <div v-if="abierto && (abierto.comentarios?.length || abierto.puede_comentar)" class="mt-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 ring-1 ring-amber-200 dark:ring-amber-800 p-3" data-comentarios>
        <div class="mb-1 flex items-center gap-1 text-sm font-semibold text-amber-800 dark:text-amber-300"><el-icon><ChatDotRound /></el-icon> Comentarios</div>
        <div v-for="c in abierto.comentarios" :key="c.id" class="text-sm" data-comentario>
          <b>{{ c.cargo }}:</b> {{ c.texto }} <span class="text-xs text-gray-400">({{ c.nombre }}, {{ fechaHora(c.created_at).texto }})</span>
        </div>
        <div v-if="!abierto.comentarios?.length" class="text-sm text-gray-500">Aún no hay comentarios.</div>
        <div v-if="abierto.puede_comentar && abierto.estado !== 'anulado'" class="mt-2 flex items-start gap-2">
          <el-input ref="cajaComentario" v-model="nuevoComentario" type="textarea" :rows="2" maxlength="500" show-word-limit
            :placeholder="actor === 'almacen' ? 'Ej.: FALTA LLEGAR EL CEMENTO' : 'Ej.: CAMBIAR DE PROVEEDOR POR LA DEMORA'" class="comentario-mayus" data-nuevo-comentario />
          <el-button type="warning" :loading="comentando" data-guardar-comentario @click="guardarComentario">Comentar</el-button>
        </div>
      </div>

      <template #footer>
        <el-button :icon="Document" @click="pdf">PDF</el-button>
        <template v-if="abierto?.puede_gestionar">
          <el-button v-if="ENVIABLES.includes(abierto.estado)" type="primary" :icon="Promotion" @click="irAEnviar(abierto.id)">Enviar a proveedor</el-button>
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
.comentario-mayus :deep(textarea) {
  text-transform: uppercase;
}
</style>
